<?php

namespace App\Http\Controllers;

use App\Inventory\CatalogPricing;
use App\Models\Customer;
use App\Models\InventoryRecord;
use App\Operations\CustomerAccount;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public function index(Request $request): View|Response
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:150',
            'status' => 'nullable|in:active,archived',
        ]);

        $search = $filters['q'] ?? '';
        $status = $filters['status'] ?? 'active';
        $customers = Customer::query()
            ->when($status === 'archived', fn (Builder $query) => $query->onlyTrashed())
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $matches) => $matches
                ->whereLike('name', "%$search%")
                ->orWhereLike('email', "%$search%")
                ->orWhereLike('phone', "%$search%")
                ->orWhereLike('company', "%$search%")))
            ->orderBy('name')->orderBy('id')
            ->simplePaginate(20)->withQueryString();

        $view = $this->page('index', 'Customers', compact('customers', 'search', 'status'));

        return $request->header('X-Admin-Fragment') === 'customers-table'
            ? response($view->fragment('customers-table'))->header('Cache-Control', 'private, no-store')
            : $view;
    }

    public function create(): View
    {
        return $this->page('form', 'Add customer', ['customer' => new Customer]);
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = $this->saveAdminProfile($request, new Customer);

        return to_route('admin.customers.customers.show', $customer)->with('customer_status', 'Customer added.');
    }

    public function storeFromRegister(Request $request): \Illuminate\Http\JsonResponse
    {
        $customer = Customer::create($this->validateProfile($request));

        return response()->json($customer->only(['id', 'name']), 201);
    }

    public function show(Customer $customer): View
    {
        $history = DB::table('customer_account_entries as entry')
            ->leftJoin('pos_records as record', 'record.id', '=', 'entry.pos_record_id')
            ->leftJoin('users as actor', 'actor.id', '=', 'entry.user_id')
            ->where('entry.customer_id', $customer->id)
            ->select('entry.*', 'record.reference', 'record.kind', 'actor.name as actor')
            ->orderByDesc('entry.id')->simplePaginate(20);

        return $this->page('show', 'Customer profile', ['customer' => $customer, 'history' => $history, 'priceTier' => CatalogPricing::customerTier($customer)]);
    }

    public function adjustCredit(Request $request, Customer $customer, CustomerAccount $accounts): RedirectResponse
    {
        $data = $request->validate([
            'amount' => 'required|integer|min:1|max:999999999',
            'direction' => 'required|in:add,remove',
            'reason' => 'required|string|max:500',
            'token' => 'required|uuid',
        ]);
        $amount = (int) $data['amount'] * ($data['direction'] === 'remove' ? -1 : 1);
        $accounts->adjustCredit($customer, $amount, $data['reason'], $data['token'], $request->user()->id);

        return to_route('admin.customers.customers.show', $customer)->with('customer_status', 'Store credit updated.');
    }

    public function edit(Customer $customer): View
    {
        return $this->page('form', 'Edit customer', compact('customer'));
    }

    public function update(Request $request, Customer $customer): RedirectResponse|JsonResponse
    {
        $customer = $this->saveAdminProfile($request, $customer);

        if ($request->expectsJson()) {
            return response()->json($customer->only(['id']));
        }

        return to_route('admin.customers.customers.show', $customer)->with('customer_status', 'Customer updated.');
    }

    public function archive(Customer $customer): RedirectResponse
    {
        $customer->delete();

        return to_route('admin.customers.customers')->with('customer_status', 'Customer archived.');
    }

    public function restore(Customer $customer): RedirectResponse
    {
        if ($customer->trashed()) {
            $customer->restore();
        }

        return to_route('admin.customers.customers.show', $customer)->with('customer_status', 'Customer is active.');
    }

    public function file(Customer $customer, string $file): StreamedResponse
    {
        $upload = $file === 'image'
            ? ($customer->profile['image'] ?? null)
            : ($customer->profile['files'][(int) $file] ?? null);
        $disk = Storage::disk('local');
        abort_unless($upload && $disk->exists($upload['path']), 404);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        return $file === 'image'
            ? $disk->response($upload['path'], headers: $headers)
            : $disk->download($upload['path'], $upload['name'], $headers);
    }

    private function saveAdminProfile(Request $request, Customer $customer): Customer
    {
        $data = $request->validate([
            'name' => 'required_without:first_name|nullable|string|max:150',
            'first_name' => 'required_without:name|nullable|string|max:150',
            'last_name' => 'nullable|string|max:150',
            'email' => 'nullable|email|max:254',
            'phone' => 'nullable|string|max:40',
            'company' => 'nullable|string|max:150',
            'address' => 'nullable|string|max:1000',
            'notes' => 'nullable|string|max:2000',
            'additional_phones' => 'nullable|array|max:5',
            'additional_phones.*' => 'nullable|string|max:40',
            'address_line_2' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'province' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'account_number' => 'nullable|string|max:80',
            'terms' => 'nullable|in:due-on-receipt,net-7,net-14,net-30,net-60,net-90',
            'comments' => 'nullable|string|max:2000',
            'sale_message' => 'nullable|string|max:500',
            'price_tier_id' => ['nullable', 'integer', Rule::exists('inventory_records', 'id')->where('kind', 'price-tiers')],
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'files' => 'nullable|array|max:5',
            'files.*' => 'required|file|mimes:pdf,jpg,jpeg,png,webp,txt,docx,xlsx|max:8192',
        ]);
        $name = isset($data['first_name'])
            ? trim($data['first_name'].' '.($data['last_name'] ?? ''))
            : $data['name'];
        if (mb_strlen($name) > 150) {
            throw ValidationException::withMessages(['first_name' => 'The full name may not exceed 150 characters.']);
        }
        if (isset($data['additional_phones'])) {
            $data['additional_phones'] = array_values(array_filter($data['additional_phones'], fn ($phone) => $phone !== null));
        }

        $columns = array_intersect_key($data, array_flip(['email', 'phone', 'company', 'address', 'notes']));
        $profile = array_diff_key($data, $columns, array_flip(['name', 'image', 'files']));
        $written = [];
        $replacedImage = null;
        try {
            $image = isset($data['image']) ? $this->storeProfileFile($data['image'], $written) : null;
            $files = [];
            foreach ($data['files'] ?? [] as $file) {
                $files[] = $this->storeProfileFile($file, $written);
            }
            $customer = DB::transaction(function () use ($customer, $name, $columns, $profile, $image, $files, &$replacedImage) {
                $current = $customer->exists ? Customer::lockForUpdate()->findOrFail($customer->id) : $customer;
                $details = array_replace($current->profile ?? [], $profile);
                if ($image) {
                    $replacedImage = $details['image']['path'] ?? null;
                    $details['image'] = $image;
                }
                $details['files'] = [...($details['files'] ?? []), ...$files];
                if (count($details['files']) > 5) {
                    throw ValidationException::withMessages(['files' => 'A customer can have up to five attachments.']);
                }
                $current->fill([...$columns, 'name' => $name, 'profile' => $details])->save();

                return $current;
            });
        } catch (\Throwable $error) {
            if ($written) {
                Storage::disk('local')->delete($written);
            }
            throw $error;
        }
        if ($replacedImage) {
            Storage::disk('local')->delete($replacedImage);
        }

        return $customer;
    }

    private function storeProfileFile(UploadedFile $file, array &$written): array
    {
        $path = $file->store('customer-files', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['files' => 'A customer file could not be saved. Try again.']);
        }
        $written[] = $path;

        return ['path' => $path, 'name' => $file->getClientOriginalName()];
    }

    private function validateProfile(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:150',
            'email' => 'nullable|email|max:254',
            'phone' => 'nullable|string|max:40',
            'company' => 'nullable|string|max:150',
            'address' => 'nullable|string|max:1000',
            'notes' => 'nullable|string|max:2000',
        ]);
    }

    private function page(string $page, string $title, array $data): View
    {
        return view("admin.customers.$page", [
            ...$data,
            'priceTiers' => $page === 'form'
                ? InventoryRecord::where('kind', 'price-tiers')->orderBy('name')->get(['id', 'name', 'details'])
                : collect(),
            'title' => $title,
            'sectionTitle' => 'Customers',
            'description' => match ($page) {
                'form' => 'Enter the customer’s contact details and any notes for your team.',
                'show' => 'View contact details and notes for this customer.',
                default => config('pos.admin_descriptions')['customers.customers'],
            },
        ]);
    }
}
