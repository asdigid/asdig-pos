<?php

namespace App\Http\Controllers;

use App\Operations\CustomerAccount;
use App\Auth\RolePermissions;
use App\Models\Customer;
use App\Models\InventoryRecord;
use App\Models\PosRecord;
use App\Models\User;
use App\Operations\InvoicePayment;
use App\Operations\PurchaseOrder;
use App\Operations\RegisterTill;
use App\Operations\SaleReceiptNumber;
use App\Operations\StockLedger;
use App\Operations\StoreSettings;
use App\Operations\SupplierInvoiceApproval;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OperationsController extends Controller
{
    public function index(Request $request): View|Response
    {
        [$kind, $module] = $this->module($request);
        $rules = ['q' => 'nullable|string|max:150', 'status' => 'nullable|string|max:24'];
        if ($kind === 'sales') {
            $rules['from'] = 'nullable|date_format:Y-m-d';
            $rules['to'] = 'nullable|date_format:Y-m-d';
            $rules['location'] = ['nullable', Rule::anyOf(['in:unassigned', 'integer|min:1'])];
        }
        $filters = $request->validate($rules);
        $search = $filters['q'] ?? '';
        $status = $filters['status'] ?? '';
        $locationFilter = $filters['location'] ?? '';
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        if ($from && $to && $from > $to) {
            throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }
        $states = array_unique([$module['initial'], ...array_keys($module['transitions']), ...array_merge(...array_values($module['transitions']))]);
        if ($this->isInvoice($kind)) {
            $states[] = 'paid';
        }
        $records = PosRecord::where('kind', $kind)->with(['customer', 'related', 'location'])
            ->when($kind === 'sales', fn ($query) => $query->with(['lines', 'postedReturns']))
            ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $this->matchListSearch($matches, $kind, $search)))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($locationFilter !== '', fn ($query) => $locationFilter === 'unassigned'
                ? $query->whereNull('location_id') : $query->where('location_id', $locationFilter))
            ->when($from, fn ($query) => $query->where('occurred_on', '>=', $from))
            ->when($to, fn ($query) => $query->where('occurred_on', '<=', $to))
            ->orderByDesc('id')->simplePaginate(20)->withQueryString();

        $locations = $kind === 'sales' ? PosRecord::where('kind', 'locations')->orderBy('title')->get(['id', 'title']) : collect();
        $view = $this->page($kind, $module, 'index', [
            ...compact('records', 'search', 'status', 'states', 'locationFilter', 'locations', 'from', 'to'),
            'invoiceApprovals' => $kind === 'supplier-invoices' ? SupplierInvoiceApproval::inspect($records) : [],
            'isEditable' => fn (PosRecord $record) => $request->user()->hasModulePermission($module['route'] ?? $kind, 'edit') && $this->editable($record, $module),
        ]);

        return $request->header('X-Admin-Fragment') === 'sales-table'
            ? response($view->fragment('sales-table'))->header('Cache-Control', 'private, no-store')
            : $view;
    }

    private function matchListSearch(Builder $matches, string $kind, string $search): void
    {
        $pattern = "%$search%";
        $matches->whereLike('title', $pattern)->orWhereLike('reference', $pattern);
        if ($kind !== 'sales') {
            return;
        }

        $matches->orWhereIn('reference', SaleReceiptNumber::lookupReferences($search))
            ->orWhereLike('status', $pattern)
            ->orWhereLike('occurred_on', $pattern)
            ->orWhereHas('customer', fn (Builder $customer) => $customer->whereLike('name', $pattern))
            ->orWhereHas('location', fn (Builder $location) => $location->whereLike('title', $pattern));

        if (Str::contains('walk-in', Str::lower($search))) {
            $matches->orWhereNull('customer_id');
        }
        if (Str::contains('no location', Str::lower($search))) {
            $matches->orWhereNull('location_id');
        }
        if (($receiptId = PosRecord::receiptId($search)) !== null) {
            $matches->orWhereKey($receiptId);
        }
        if (preg_match('/^(?:Rp\s*)?([0-9]+|[0-9]{1,3}(?:\.[0-9]{3})+)$/iD', $search, $amount)) {
            $digits = str_replace('.', '', $amount[1]);
            if (strlen($digits) <= 18) {
                $matches->orWhere('amount', (int) $digits);
            }
        }
    }

    public function create(Request $request): View|RedirectResponse
    {
        [$kind, $module] = $this->module($request);

        return $kind === 'sales' ? to_route('register.index') : $this->form($kind, $module, new PosRecord(['details' => []]));
    }

    public function edit(Request $request): View
    {
        [$kind, $module] = $this->module($request);
        $record = $this->record($request);
        abort_unless($this->editable($record, $module), 404);

        return $this->form($kind, $module, $record);
    }

    public function show(Request $request): View|Response
    {
        [$kind, $module] = $this->module($request);
        $record = $this->record($request)->load(['customer', 'related', 'location', 'user', 'lines', 'postings']);
        if ($kind === 'sales') {
            $record->load('postedReturns');
        }

        $matchReview = $kind === 'supplier-invoices' ? SupplierInvoiceApproval::inspect([$record])[$record->id] : null;
        $matchOrder = $matchReview['order'] ?? null;
        $matchReceipts = $matchReview['receipts'] ?? collect();
        $matchResult = $matchReview['result'] ?? null;

        $inModal = $request->header('X-Admin-Fragment') === 'sale-detail';
        $view = $this->page($kind, $module, 'show', [
            'record' => $record,
            ...compact('matchOrder', 'matchReceipts', 'matchResult', 'matchReview'),
            'purchaseReceipts' => $kind === 'purchase-orders' ? PurchaseOrder::receipts($record->id)->latest('id')->get() : collect(),
            'purchaseReceived' => $kind === 'purchase-orders' ? PurchaseOrder::received($record->id) : [],
            'editable' => $request->user()->hasModulePermission($module['route'] ?? $kind, 'edit') && $this->editable($record, $module),
            'isInvoice' => $this->isInvoice($kind),
            'transitions' => array_filter($module['transitions'][$record->status] ?? [], fn (string $status) =>
                $request->user()->hasModulePermission($module['route'] ?? $kind, RolePermissions::transitionAction($status, $kind))),
            'paymentToken' => (string) Str::uuid(),
            'inModal' => $inModal,
        ]);

        return $inModal ? response($view->fragment('sale-detail'))->header('Cache-Control', 'private, no-store') : $view;
    }

    public function supplierFile(Request $request, int $record, string $file): StreamedResponse
    {
        $supplier = $this->record($request);
        $upload = $file === 'image'
            ? ($supplier->details['supplier_image'] ?? null)
            : ($supplier->details['supplier_files'][(int) $file] ?? null);
        $disk = Storage::disk('local');
        abort_unless($upload && $disk->exists($upload['path']), 404);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        return $file === 'image'
            ? $disk->response($upload['path'], headers: $headers)
            : $disk->download($upload['path'], $upload['name'], $headers);
    }

    private function storeSupplierFile(UploadedFile $file, array &$written): array
    {
        $path = $file->store('supplier-files', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['supplier_files' => 'A supplier file could not be saved. Try again.']);
        }
        $written[] = $path;

        return ['path' => $path, 'name' => $file->getClientOriginalName()];
    }

    public function save(Request $request, StockLedger $stock): RedirectResponse|JsonResponse
    {
        [$kind, $module] = $this->module($request);
        $record = $request->route('record') ? $this->record($request) : new PosRecord([
            'kind' => $kind, 'status' => $module['initial'], 'details' => [],
        ]);
        abort_unless(! $record->exists || $this->editable($record, $module), 404);
        $token = $request->input('submission_token');
        if (! $record->exists && is_string($token) && Str::isUuid($token)
            && ($previous = PosRecord::where('kind', $kind)->where('submission_token', $token)->first())) {
            return $this->redirect($module, $previous, 'Record already saved.');
        }

        $data = $this->validateRecord($request, $record, $module);
        $details = array_replace(array_fill_keys(array_keys($module['fields'] ?? []), null), array_intersect_key($data, $module['fields'] ?? []));
        if ($kind === 'locations' && isset($details['abbreviation'])) {
            $details['abbreviation'] = strtoupper($details['abbreviation']);
        }

        if ($kind === 'roles' && $request->boolean('permission_matrix')) {
            $details['permissions'] = RolePermissions::validate($data['permissions'] ?? []);
        }

        $written = [];
        $saved = false;
        $replacedImage = null;
        try {
            $image = isset($data['supplier_image']) ? $this->storeSupplierFile($data['supplier_image'], $written) : null;
            $files = [];
            foreach ($data['supplier_files'] ?? [] as $file) {
                $files[] = $this->storeSupplierFile($file, $written);
            }

            $record = DB::transaction(function () use ($record, $data, $details, $module, $kind, $stock, $request, $image, $files, &$replacedImage) {
                $current = $record->exists ? PosRecord::whereKey($record->id)->lockForUpdate()->firstOrFail() : clone $record;
                abort_unless(! $current->exists || $this->editable($current, $module), 409);

                if ($kind === 'suppliers') {
                    $currentImage = $current->details['supplier_image'] ?? null;
                    $replacedImage = $image ? ($currentImage['path'] ?? null) : null;
                    $details['supplier_image'] = $image ?? $currentImage;
                    $details['supplier_files'] = [...($current->details['supplier_files'] ?? []), ...$files];
                    if (count($details['supplier_files']) > 5) {
                        throw ValidationException::withMessages(['supplier_files' => 'A supplier can have up to five attachments.']);
                    }
                }

                if ($kind === 'customer-invoices' && ! empty($data['related_id'])) {
                    $sale = PosRecord::where('kind', 'sales')->lockForUpdate()->findOrFail($data['related_id']);
                    if ($sale->status !== 'completed' || ($sale->customer_id && $sale->customer_id !== (int) $data['customer_id'])) {
                        throw ValidationException::withMessages(['related_id' => 'Choose a completed sale for this customer.']);
                    }
                    if (PosRecord::where('kind', 'customer-invoices')->where('related_id', $sale->id)->where('status', '!=', 'voided')->exists()) {
                        throw ValidationException::withMessages(['related_id' => 'This sale already has an active customer invoice.']);
                    }
                }
                if ($kind === 'appointments') {
                    $this->checkAppointment($current, $data, $details);
                }
                if ($kind === 'employees') {
                    $employee = $current->user_id ? User::lockForUpdate()->findOrFail($current->user_id) : new User;
                    $role = $data['role'];
                    if ($employee->id === $request->user()->id && $role !== 'admin') {
                        throw ValidationException::withMessages(['role' => 'You cannot remove your own administrator access.']);
                    }

                    $employee->fill(['name' => $data['title'], 'email' => $data['email']]);
                    if (! empty($data['password'])) {
                        $employee->password = $data['password'];
                    }
                    $customRoleId = null;
                    if (str_starts_with($role, 'custom:')) {
                        $customRoleId = (int) substr($role, 7);
                        $customRole = PosRecord::where('kind', 'roles')->lockForUpdate()->find($customRoleId);
                        if (! $customRole || ($customRole->status !== 'active' && (int) $employee->custom_role_id !== $customRoleId)) {
                            throw ValidationException::withMessages(['role' => 'Choose an active custom role.']);
                        }
                    }
                    $employee->custom_role_id = $customRoleId;
                    $employee->is_admin = $role === 'admin';
                    $employee->is_manager = $role === 'manager';
                    $employee->is_supervisor = $role === 'supervisor';
                    $employee->save();
                    $current->user_id = $employee->id;
                }

                if ($kind === 'roles' && ! array_key_exists('permissions', $details) && isset($current->details['permissions'])) {
                    $details['permissions'] = $current->details['permissions'];
                }
                $new = ! $current->exists;
                $current->fill([
                    'title' => $data['title'],
                    'occurred_on' => $data['occurred_on'] ?? $current->occurred_on ?? now(config('inventory.timezone'))->toDateString(),
                    'customer_id' => $data['customer_id'] ?? null,
                    'location_id' => $data['location_id'] ?? null,
                    'related_id' => $data['related_id'] ?? null,
                    'details' => [...$details, 'notes' => $data['notes'] ?? null],
                ]);

                if ($new) {
                    $current->reference = $kind === 'gift-cards' ? strtoupper(Str::random(24)) : (string) Str::ulid();
                    $current->submission_token = $data['submission_token'];
                    $current->amount = $data['amount'] ?? 0;
                    $current->balance = ($kind === 'gift-cards' || $this->isInvoice($kind)) ? $current->amount : 0;
                }

                if (! $new && $kind === 'subscriptions') {
                    $current->amount = $data['amount'];
                }

                $current->save();
                if ($kind === 'purchase-orders') {
                    $products = InventoryRecord::whereIn('id', array_column($data['lines'], 'item'))->where('kind', 'items')
                        ->get(['id', 'name'])->keyBy('id');
                    $current->lines()->delete();
                    $total = 0;
                    foreach ($data['lines'] as $line) {
                        $product = $products->get($line['item']);
                        if (! $product) {
                            throw ValidationException::withMessages(['lines' => 'An ordered item is no longer available.']);
                        }
                        $current->lines()->create([
                            'inventory_record_id' => $product->id, 'name' => $product->name,
                            'quantity' => $line['quantity'], 'unit_price' => $line['cost'],
                        ]);
                        $total += (int) $line['quantity'] * (int) $line['cost'];
                    }
                    $current->update(['amount' => $total]);
                } elseif ($new && isset($module['lines'])) {
                    $stock->post($current, $data['lines'], $data['gift_code'] ?? null);
                }
                if ($new && $kind === 'gift-cards') {
                    $current->postings()->create(['action' => 'issued', 'value' => $current->amount]);
                }

                return $current;
            }, 5);
            $saved = true;
        } catch (UniqueConstraintViolationException $exception) {
            $previous = PosRecord::where('kind', $kind)->where('submission_token', $data['submission_token'] ?? null)->first();
            if (! $record->exists && $previous) {
                return $this->redirect($module, $previous, 'Record already saved.');
            }

            if ($kind === 'employees' && User::where('email', $data['email'])->where('id', '!=', $record->user_id ?? 0)->exists()) {
                throw ValidationException::withMessages(['email' => 'That email address is already in use.']);
            }
            throw $exception;
        } finally {
            if (! $saved && $written) {
                Storage::disk('local')->delete($written);
            }
        }

        if ($replacedImage) {
            Storage::disk('local')->delete($replacedImage);
        }

        if ($request->expectsJson() && $request->route('record')) {
            return response()->json($record->only(['id']));
        }

        return $this->redirect($module, $record, 'Record saved.');
    }

    public function transition(Request $request, StockLedger $stock, CustomerAccount $accounts, RegisterTill $till): RedirectResponse
    {
        [$kind, $module] = $this->module($request);
        $data = $request->validate([
            'status' => 'required|string|max:24',
            'reason' => [Rule::requiredIf(fn () => in_array($request->input('status'), ['voided', 'approved', 'denied'], true)), 'nullable', 'string', 'max:1000'],
        ]);
        $record = DB::transaction(function () use ($request, $module, $kind, $data, $stock, $accounts, $till) {
            $record = $this->record($request, lock: true);
            $purchaseOrder = null;
            if ($kind === 'receiving' && ($orderId = $record->details['purchase_order_id'] ?? null)) {
                $purchaseOrder = PosRecord::where('kind', 'purchase-orders')->lockForUpdate()->findOrFail($orderId);
            }
            $next = $data['status'];
            if (! in_array($next, $module['transitions'][$record->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'That status change is no longer available.']);
            }
            if ($kind === 'employees') {
                if ($record->user_id === $request->user()->id) {
                    throw ValidationException::withMessages(['status' => 'You cannot suspend your own account.']);
                }

                $user = User::lockForUpdate()->findOrFail($record->user_id);
                $user->is_enabled = $next === 'active';
                $user->save();
                if ($next === 'suspended') {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                }
            }

            if ($kind === 'permission-requests' && $next === 'approved') {
                $employee = PosRecord::where('kind', 'employees')->lockForUpdate()->findOrFail($record->related_id);
                $user = User::lockForUpdate()->findOrFail($employee->user_id);
                if ($employee->status !== 'active' || ! $user->is_enabled) {
                    throw ValidationException::withMessages(['status' => 'Restore the employee account before granting access.']);
                }
                $user->is_admin = true;
                $user->is_manager = false;
                $user->is_supervisor = false;
                $user->custom_role_id = null;
                $user->save();
            }

            if ($next === 'voided' && isset($module['lines'])) {
                $stock->void($record, $data['reason']);
                if ($kind === 'sales') {
                    $till->reverseSale($record);
                    $accounts->voidSale($record, $request->user()->id);
                }
            } else {
                if ($next === 'voided' && $this->isInvoice($kind)) {
                    if ($record->details['register_split_payment'] ?? false) {
                        throw ValidationException::withMessages(['status' => 'This invoice carries the outstanding balance of a completed register sale.']);
                    }
                    if ($record->balance !== $record->amount) {
                        throw ValidationException::withMessages(['status' => 'An invoice with recorded payments cannot be voided.']);
                    }
                    $record->balance = 0;
                }
                $record->postings()->create(['action' => $next, 'note' => $data['reason'] ?? null]);
            }
            $record->status = $next;
            $record->save();
            if ($purchaseOrder && $purchaseOrder->status !== 'cancelled') {
                PurchaseOrder::refreshStatus($purchaseOrder);
            }

            return $record;
        }, 5);

        return $this->redirect($module, $record, 'Status updated.');
    }

    public function payInvoice(Request $request): RedirectResponse
    {
        [$kind, $module] = $this->module($request);
        abort_unless($this->isInvoice($kind), 404);
        $data = $request->validate([
            'amount' => 'required|integer|min:1|max:999999999',
            'reference' => 'nullable|string|max:150',
            'payment_token' => 'required|uuid',
        ]);

        $record = DB::transaction(function () use ($request, $data) {
            $record = $this->record($request, lock: true);
            if ($record->postings()->where('submission_token', $data['payment_token'])->exists()) {
                return $record;
            }
            if ($record->status !== 'unpaid' || $data['amount'] > $record->balance) {
                throw ValidationException::withMessages(['amount' => 'Enter a payment no greater than the outstanding balance.']);
            }
            if ($record->kind === 'supplier-invoices') {
                $review = SupplierInvoiceApproval::inspect([$record], lock: true)[$record->id];
                if ($review['required'] && $review['decision'] !== 'approved') {
                    throw ValidationException::withMessages(['amount' => 'A supervisor must approve the invoice differences before payment.']);
                }
            }
            InvoicePayment::post($record, (int) $data['amount'], $data['reference'] ?? null, $data['payment_token']);

            return $record;
        }, 5);

        return $this->redirect($module, $record, 'Payment recorded.');
    }

    public function renew(Request $request): RedirectResponse
    {
        [$kind, $module] = $this->module($request);
        abort_unless($kind === 'subscriptions', 404);
        $data = $request->validate(['renewal_date' => 'required|date_format:Y-m-d']);

        $record = DB::transaction(function () use ($request, $data) {
            $record = $this->record($request, lock: true);
            if ($record->status !== 'active' || $record->occurred_on !== $data['renewal_date']) {
                throw ValidationException::withMessages(['renewal_date' => 'The subscription has changed. Reload it before renewing.']);
            }
            $date = Carbon::parse($record->occurred_on);
            $record->occurred_on = match ($record->details['cycle']) {
                'weekly' => $date->addWeek()->toDateString(),
                'monthly' => $date->addMonthNoOverflow()->toDateString(),
                'yearly' => $date->addYearNoOverflow()->toDateString(),
            };
            $record->save();
            $record->postings()->create(['action' => 'renewed', 'note' => $data['renewal_date']]);

            return $record;
        }, 5);

        return $this->redirect($module, $record, 'Renewal recorded.');
    }

    private function validateRecord(Request $request, PosRecord $record, array $module): array
    {
        $rules = ['title' => 'required|string|max:150', 'notes' => 'nullable|string|max:2000'];
        if (! $record->exists) {
            $rules['submission_token'] = 'required|uuid';
        }
        if (isset($module['date'])) {
            $rules['occurred_on'] = 'required|date_format:Y-m-d';
        }
        if (isset($module['customer'])) {
            $rules['customer_id'] = [$module['customer'], 'integer', Rule::exists('customers', 'id')
                ->where(fn ($query) => $query->whereNull('deleted_at')->orWhere('id', $record->customer_id))];
        }
        if (isset($module['related'])) {
            [, $relatedKind, $required] = $module['related'];
            $rules['related_id'] = [$required, 'integer', $this->availableRecord($relatedKind, $record->related_id)];
        }
        if ($module['location'] ?? false) {
            $rules['location_id'] = [$record->kind === 'purchase-orders' ? 'required' : 'nullable', 'integer', $this->availableRecord('locations', $record->location_id)];
        }
        if (isset($module['money'])) {
            $rules['amount'] = 'required|integer|min:1|max:999999999';
        }
        foreach ($module['fields'] ?? [] as $key => $field) {
            $rules[$key] = $field[2];
        }
        if ($record->kind === 'roles') {
            $rules['permissions'] = 'sometimes|array';
            $rules['manage_register_stock'] = 'sometimes|boolean';
        }
        if ($record->kind === 'suppliers') {
            $rules['supplier_image'] = 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096';
            $rules['supplier_files'] = 'nullable|array|max:5';
            $rules['supplier_files.*'] = 'required|file|mimes:pdf,jpg,jpeg,png,webp,txt,docx,xlsx|max:8192';
        }
        if ($record->kind === 'employees') {
            $rules['email'] = ['required', 'email', 'max:254', Rule::unique('users')->ignore($record->user_id)];
            $rules['role'] = ['required', 'string', 'regex:/\A(?:staff|supervisor|manager|admin|custom:[1-9][0-9]{0,17})\z/'];
            $rules['password'] = [$record->exists ? 'nullable' : 'required', 'confirmed', 'max:72', Password::min(12)];
        }
        if (isset($module['lines'])) {
            $kinds = $module['lines'] === 'sale' ? ['items', 'item-kits'] : ['items'];
            $rules['lines'] = 'required|array|min:1|max:50';
            $rules['lines.*'] = 'required|array:item,quantity,cost';
            $rules['lines.*.item'] = ['required', 'integer', 'distinct', Rule::exists('inventory_records', 'id')->whereIn('kind', $kinds)];
            $rules['lines.*.quantity'] = 'required|integer|min:1|max:999999';
            if (in_array($module['lines'], ['receipt', 'purchase'], true)) {
                $rules['lines.*.cost'] = 'required|integer|min:0|max:999999999';
            } else {
                $rules['gift_code'] = 'nullable|string|max:80';
            }
        }

        return $request->validate($rules);
    }

    private function checkAppointment(PosRecord $record, array $data, array $details): void
    {
        $minutes = fn (string $time): int => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
        $start = $minutes($details['starts_at']);
        $end = $start + (int) $details['duration'];
        if ($end > 1440) {
            throw ValidationException::withMessages(['duration' => 'Appointments must finish on the same day.']);
        }

        Customer::withTrashed()->whereKey($data['customer_id'])->lockForUpdate()->firstOrFail();
        if (! empty($data['related_id'])) {
            PosRecord::whereKey($data['related_id'])->lockForUpdate()->firstOrFail();
        }
        $appointments = PosRecord::where('kind', 'appointments')->where('status', 'scheduled')
            ->where('occurred_on', $data['occurred_on'])->where('id', '!=', $record->id ?? 0)
            ->where(function ($query) use ($data): void {
                $query->where('customer_id', $data['customer_id']);
                if (! empty($data['related_id'])) {
                    $query->orWhere('related_id', $data['related_id']);
                }
            })->get();

        foreach ($appointments as $appointment) {
            $existingStart = $minutes($appointment->details['starts_at']);
            if ($start < $existingStart + $appointment->details['duration'] && $end > $existingStart) {
                throw ValidationException::withMessages(['starts_at' => 'The customer or assigned employee already has an overlapping appointment.']);
            }
        }
    }

    private function form(string $kind, array $module, PosRecord $record): View
    {
        $settings = StoreSettings::get('store-config');
        $customers = isset($module['customer']) ? Customer::orderBy('name')->get(['id', 'name']) : collect();
        $locations = ($module['location'] ?? false) ? $this->choices('locations', $record->location_id) : collect();
        $related = isset($module['related']) ? $this->choices($module['related'][1], $record->related_id) : collect();
        $products = isset($module['lines']) ? InventoryRecord::whereIn('kind', $module['lines'] === 'sale' ? ['items', 'item-kits'] : ['items'])
            ->orderBy('name')->get(['id', 'name', 'code']) : collect();
        $customRoles = $kind === 'employees' ? $this->choices('roles', $record->user?->custom_role_id) : collect();
        $submissionToken = (string) Str::uuid();

        return $this->page($kind, $module, 'form', compact('record', 'settings', 'customers', 'locations', 'related', 'products', 'submissionToken', 'customRoles'));
    }

    private function availableRecord(string $kind, ?int $selected): Exists
    {
        return Rule::exists('pos_records', 'id')->where('kind', $kind)
            ->where(fn ($query) => $query->where('status', config("operations.modules.$kind.initial"))->orWhere('id', $selected));
    }

    private function choices(string $kind, ?int $selected)
    {
        $state = config("operations.modules.$kind.initial");

        return PosRecord::where('kind', $kind)->where(fn ($query) => $query->where('status', $state)->orWhere('id', $selected))
            ->orderBy('title')->get(['id', 'title', 'reference']);
    }

    private function editable(PosRecord $record, array $module): bool
    {
        if ($record->kind === 'purchase-orders') {
            return $record->status === 'draft';
        }

        return ! ($module['locked'] ?? false) && array_key_exists($record->status, $module['transitions']);
    }

    private function isInvoice(string $kind): bool
    {
        return in_array($kind, ['customer-invoices', 'supplier-invoices'], true);
    }

    private function record(Request $request, bool $lock = false): PosRecord
    {
        return PosRecord::where('kind', $request->route('operation'))->when($lock, fn ($query) => $query->lockForUpdate())
            ->findOrFail($request->route('record'));
    }

    private function module(Request $request): array
    {
        $kind = $request->route('operation');

        return [$kind, config("operations.modules.$kind")];
    }

    private function page(string $kind, array $module, string $view, array $data): View
    {
        $route = $module['route'] ?? $kind;
        $segments = explode('.', $route);
        $entry = config('pos.admin_menu')[$segments[0]];
        $title = is_array($entry) ? $entry['children'][$segments[1]] : $entry;

        return view("admin.operations.$view", [
            ...$data, 'title' => $title, 'sectionTitle' => is_array($entry) ? $entry['label'] : null,
            'description' => config('pos.admin_descriptions')[$route],
            'routeBase' => "admin.$route", 'kind' => $kind, 'module' => $module,
        ]);
    }

    private function redirect(array $module, PosRecord $record, string $message): RedirectResponse
    {
        return to_route('admin.'.($module['route'] ?? $record->kind).'.show', $record)->with('operation_status', $message);
    }
}
