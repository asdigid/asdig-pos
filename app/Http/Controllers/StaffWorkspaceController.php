<?php

namespace App\Http\Controllers;

use App\Inventory\CategoryHierarchy;
use App\Models\InventoryRecord;
use App\Models\PosRecord;
use App\Operations\StoreSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StaffWorkspaceController extends Controller
{
    public function register(Request $request): View
    {
        if (! $request->user()->hasModulePermission('register', 'view')) {
            return view('register.workspace-access');
        }

        return $this->registerView($request, StoreSettings::get('store-config'));
    }

    public function previewRegister(Request $request): View
    {
        $options = $request->validate([
            'mode' => 'required|in:retail,cafe',
            'layout' => 'required|in:1,2',
            'register_catalog_display' => 'sometimes|in:inline,popup,hidden',
            'register_product_view' => 'sometimes|in:choice,grid,list',
            'register_categories' => 'sometimes|in:choice,show,hide',
            'register_category_position' => 'sometimes|in:above,left',
        ]);
        $mode = $options['mode'];
        $store = array_replace(StoreSettings::get('store-config'), \Illuminate\Support\Arr::except($options, ['mode', 'layout']), [
            'register_mode' => $mode,
            "register_{$mode}_layout" => $options['layout'],
        ]);

        return $this->registerView($request, $store, preview: true);
    }

    private function registerView(Request $request, array $store, bool $preview = false): View
    {
        $employee = $this->employee($request);
        $assigned = $employee ? PosRecord::where('related_id', $employee->id) : PosRecord::query()->whereRaw('1 = 0');

        $hierarchy = CategoryHierarchy::load();
        $categoryPaths = $hierarchy->paths();
        $categories = InventoryRecord::where('kind', 'categories')->select(['id', 'name'])
            ->withExists([
                'categoryProducts as has_retail' => fn ($items) => $items->whereIn('kind', ['items', 'item-kits'])
                    ->where(fn ($mode) => $mode->whereNull('details->register_mode')->orWhere('details->register_mode', 'retail')),
                'categoryProducts as has_cafe' => fn ($items) => $items->whereIn('kind', ['items', 'item-kits'])
                    ->where(fn ($mode) => $mode->whereNull('details->register_mode')->orWhere('details->register_mode', 'cafe')),
            ])->orderBy('name')->get()->keyBy('id');

        foreach (['has_retail', 'has_cafe'] as $flag) {
            foreach ($categories->filter(fn ($category) => $category->{$flag}) as $category) {
                foreach ($hierarchy->lineage($category->id) as $id) {
                    if (isset($categories[$id])) {
                        $categories[$id]->{$flag} = true;
                    }
                }
            }
        }

        $categories = $categories->sortBy(fn ($category) => $categoryPaths->get($category->id, $category->name), SORT_NATURAL | SORT_FLAG_CASE);

        return view('dashboard', [
            'title' => 'Register',
            'store' => $store,
            'preview' => $preview,
            'activeOutlet' => StoreSettings::registerLocation($store, $request->cookie(StoreSettings::REGISTER_OUTLET_COOKIE)),
            'assignedOutletId' => $request->cookie(StoreSettings::REGISTER_OUTLET_COOKIE),
            'registerOutlets' => $request->user()->can('administer-pos')
                ? PosRecord::where('kind', 'locations')->where('status', 'active')->orderBy('title')->get(['id', 'title', 'details'])
                : collect(),
            'categories' => $categories,
            'categoryPaths' => $categoryPaths,
            'stockSuppliers' => $request->user()->can('manage-register-stock')
                ? PosRecord::where('kind', 'suppliers')->where('status', 'active')->orderBy('title')->get(['id', 'title'])
                : collect(),
            'employee' => $employee,
            'messages' => (clone $assigned)->where('kind', 'messages')->where('status', 'sent')
                ->withExists(['postings as has_read' => fn ($query) => $query->where('action', 'read')])->latest('id')->limit(10)->get(),
            'requests' => (clone $assigned)->where('kind', 'permission-requests')->latest('id')->limit(10)->get(),
            'assignments' => (clone $assigned)->whereIn('kind', ['appointments', 'work-orders'])
                ->whereIn('status', ['open', 'in-progress', 'scheduled'])->orderBy('occurred_on')->limit(10)->get(),
        ]);
    }

    public function markRead(Request $request, int $record): RedirectResponse
    {
        $employee = $this->employee($request);
        abort_unless($employee, 404);

        DB::transaction(function () use ($record, $employee): void {
            $message = PosRecord::where('kind', 'messages')->where('related_id', $employee->id)
                ->where('status', 'sent')->lockForUpdate()->findOrFail($record);
            if (! $message->postings()->where('action', 'read')->exists()) {
                $message->postings()->create(['action' => 'read']);
            }
        });

        return to_route('login');
    }

    public function requestAccess(Request $request): RedirectResponse
    {
        $employee = $this->employee($request);
        abort_unless($employee && ! $request->user()->is_admin, 403);
        $data = $request->validate(['reason' => 'required|string|max:2000']);

        $saved = DB::transaction(function () use ($employee, $data): bool {
            PosRecord::whereKey($employee->id)->lockForUpdate()->firstOrFail();
            if (PosRecord::where('kind', 'permission-requests')->where('related_id', $employee->id)->where('status', 'pending')->exists()) {
                return false;
            }
            PosRecord::create([
                'kind' => 'permission-requests',
                'title' => 'Administrator access',
                'reference' => (string) Str::ulid(),
                'related_id' => $employee->id,
                'occurred_on' => now(config('inventory.timezone'))->toDateString(),
                'status' => 'pending',
                'details' => ['permission' => 'admin', 'reason' => $data['reason']],
            ]);

            return true;
        });

        return to_route('login')->with('staff_status', $saved ? 'Access request submitted.' : 'You already have a pending request.');
    }

    private function employee(Request $request): ?PosRecord
    {
        return PosRecord::where('kind', 'employees')->where('user_id', $request->user()->id)->where('status', 'active')->first();
    }
}
