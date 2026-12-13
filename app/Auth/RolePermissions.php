<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RolePermissions
{
    public const ACTIONS = ['add' => 'Add', 'view' => 'View', 'edit' => 'Edit', 'delete' => 'Delete'];

    public static function modules(): array
    {
        $modules = [
            'register' => ['Sales Register', ['add', 'view', 'edit', 'delete']],
            'register-customers' => ['Register Customers', ['add', 'view']],
            'register-returns' => ['Register Returns', ['add', 'view']],
            'register-shifts' => ['Cashier Shifts', ['add', 'view', 'edit']],
            'register-stock' => ['Register Stock Transactions', ['add', 'view']],
            'stock-counts' => ['Stock Counts', ['add', 'view']],
            'stock-transfers' => ['Stock Transfers', ['add', 'view', 'edit']],
            'reports' => ['Reports', ['view']],
            'sales-approvals' => ['Sales Approvals', ['view', 'edit']],
            'supplier-invoice-approvals' => ['Supplier Invoice Approvals', ['view', 'edit']],
            'customers.customers' => ['Customer List', ['add', 'view', 'edit', 'delete']],
            'inventory.price-check' => ['Price Check', ['view']],
        ];

        foreach (config('inventory.resources') as $kind => $resource) {
            $modules["inventory.$kind"] = [config("pos.admin_menu.inventory.children.$kind"), array_keys(self::ACTIONS)];
        }

        foreach (config('operations.modules') as $kind => $module) {
            if (in_array($kind, ['employees', 'roles', 'locations', 'messages'], true)) {
                continue;
            }
            $name = $module['route'] ?? $kind;
            $actions = $kind === 'permission-requests' ? ['view', 'edit'] : ['add', 'view', 'edit'];
            if (collect($module['transitions'])->flatten()->intersect(['voided', 'archived', 'cancelled'])->isNotEmpty()) {
                $actions[] = 'delete';
            }
            if (in_array($kind, ['sales', 'receiving', 'expenses', 'messages'], true)) {
                $actions = array_values(array_diff($actions, ['edit']));
            }
            $modules[$name] = [str($module['singular'])->title()->toString(), $actions];
        }

        return $modules;
    }

    public static function groups(): array
    {
        $groups = [];
        foreach (self::modules() as $key => $module) {
            $group = match (true) {
                str_starts_with($key, 'register'), in_array($key, ['sales', 'sales-approvals'], true) => 'Sales and register',
                str_starts_with($key, 'inventory.') => 'Inventory',
                in_array($key, ['stock-counts', 'stock-transfers', 'suppliers', 'receiving', 'purchase-orders'], true) => 'Purchasing and stock',
                str_starts_with($key, 'customers.'), in_array($key, ['gift-cards', 'appointments'], true) => 'Customers',
                str_starts_with($key, 'invoices.'), in_array($key, ['expenses', 'supplier-invoice-approvals'], true) => 'Finance',
                $key === 'reports' => 'Reports',
                default => 'Operations',
            };
            $groups[$group][$key] = $module;
        }

        return $groups;
    }

    public static function actionLabel(string $module, string $action): string
    {
        return match ("$module.$action") {
            'register.add' => 'Complete sales and create held orders or quotations',
            'register.edit' => 'Edit held orders',
            'register.delete' => 'Discard held orders',
            'stock-transfers.add' => 'Dispatch transfers',
            'stock-transfers.edit' => 'Receive transfers',
            'stock-counts.add' => 'Record counts and adjust stock',
            'reports.view' => 'View reports and export CSV',
            'sales.delete' => 'Void sales',
            default => self::ACTIONS[$action],
        };
    }

    public static function moduleActions(): array
    {
        return [
            'register' => [
                'complete-sale' => ['Complete sale', 'add'],
                'hold-order' => ['Hold new order', 'add'],
                'edit-held-order' => ['Edit held order', 'edit'],
                'discard-held-order' => ['Discard held order', 'delete'],
                'quotation' => ['Create quotation', 'add'],
                'discount' => ['Apply manual discounts', 'add'],
                'history' => ['View transaction history', 'view'],
                'receipt' => ['View receipts', 'view'],
                'print-receipt' => ['Print receipt', 'view'],
                'reprint-receipt' => ['Reprint receipt', 'view'],
                'email-receipt' => ['Email receipts', 'view'],
            ],
            'register-shifts' => [
                'open-shift' => ['Open shift', 'add'],
                'close-shift' => ['Close shift', 'edit'],
                'cash-in' => ['Record cash in', 'edit'],
                'cash-out' => ['Record cash out', 'edit'],
            ],
            'register-stock' => [
                'receive-stock' => ['Receive supplier stock', 'add'],
                'supplier-return' => ['Return to supplier', 'add'],
                'unverified-return' => ['Accept return without a receipt', 'add'],
            ],
            'permission-requests' => ['reject-request' => ['Reject permission requests', 'edit']],
            'reports' => [
                'export' => ['Export CSV', 'view'],
            ],
            'invoices.customers' => ['record-payment' => ['Record payment', 'edit']],
            'invoices.suppliers' => ['record-payment' => ['Record payment', 'edit']],
            'customers.customers' => ['adjust-credit' => ['Adjust store credit', 'edit']],
            'customers.subscriptions' => ['renew' => ['Record renewal', 'edit']],
        ];
    }

    private static function addLegacyActions(array $matrix, bool $owner = false): array
    {
        foreach (self::moduleActions() as $module => $options) {
            foreach ($options as $action => [, $required]) {
                if (($owner || $action !== 'adjust-credit') && in_array($required, $matrix[$module] ?? [], true)) {
                    $matrix[$module][] = $action;
                }
            }
        }

        return $matrix;
    }

    private static function readMatrix(array $matrix): array
    {
        if (! isset($matrix['_schema'])) {
            return self::addLegacyActions($matrix);
        }
        unset($matrix['_schema']);

        return $matrix;
    }

    public static function defaults(string $role, bool $stock = false): array
    {
        $matrix = [
            'register' => in_array($role, ['supervisor', 'manager'], true) ? ['add', 'view', 'edit'] : ['add', 'view'],
            'register-customers' => ['add', 'view'],
            'register-returns' => ['add', 'view'],
            'register-shifts' => ['add', 'view', 'edit'],
        ];
        if ($role === 'manager' || $stock) {
            $matrix += [
                'register-stock' => ['add', 'view'], 'stock-counts' => ['add', 'view'],
                'stock-transfers' => ['add', 'view', 'edit'],
            ];
        }

        return self::addLegacyActions($matrix);
    }

    public static function preset(string $role): array
    {
        if ($role === 'admin') {
            return self::addLegacyActions(array_map(fn (array $module) => $module[1], self::modules()), owner: true);
        }

        $stored = DB::table('pos_settings')->where('key', "role-permissions-$role")->value('value');

        return $stored === null ? self::defaults($role) : self::readMatrix(json_decode($stored, true, flags: JSON_THROW_ON_ERROR));
    }

    public static function forUser(User $user): array
    {
        if ($user->custom_role_id) {
            $role = $user->customRole;
            if ($role?->status !== 'active') {
                return [];
            }

            return self::customMatrix($role->details);
        }

        return self::preset($user->accessRole());
    }

    public static function customMatrix(array $details): array
    {
        return isset($details['permissions'])
            ? self::readMatrix($details['permissions'])
            : self::defaults('staff', ! empty($details['manage_register_stock']));
    }

    public static function validate(?array $input): array
    {
        $matrix = ['_schema' => 2];
        $modules = self::modules();
        $special = self::moduleActions();
        foreach ($input ?? [] as $module => $actions) {
            $available = [...($modules[$module][1] ?? []), ...array_keys($special[$module] ?? [])];
            if (! isset($modules[$module]) || ! is_array($actions) || ! array_is_list($actions)
                || array_filter($actions, fn ($action) => ! is_string($action) || ! in_array($action, $available, true))) {
                throw ValidationException::withMessages(['permissions' => 'Choose only the available actions for each module.']);
            }
            if ($actions !== [] && ! in_array('view', $actions, true)) {
                throw ValidationException::withMessages(['permissions' => "Enable View for {$modules[$module][0]} before granting other actions."]);
            }
            foreach ($special[$module] ?? [] as $action => [$label, $required]) {
                if (in_array($action, $actions, true) && ! in_array($required, $actions, true)) {
                    throw ValidationException::withMessages(['permissions' => "Enable ".self::ACTIONS[$required]." for {$modules[$module][0]} to grant $label."]);
                }
            }
            $matrix[$module] = array_values(array_unique($actions));
        }

        return $matrix;
    }

    public static function transitionAction(mixed $status, string $module): string
    {
        if ($module === 'permission-requests') {
            return $status === 'denied' ? 'reject-request' : 'approve-request';
        }

        return in_array($status, ['voided', 'archived', 'cancelled'], true) ? 'delete' : 'edit';
    }

    public static function adminRoute(User $user, string $name): bool
    {
        if ($user->is_admin) {
            return true;
        }
        $name = str_starts_with($name, 'admin.') ? substr($name, 6) : $name;
        if (in_array($name, ['store-config.register', 'store-config.payments', 'store-config.taxes'], true)) {
            return $user->hasModulePermission('store-config', 'view');
        }
        if (in_array($name, ['store-config.payments.update', 'store-config.taxes.update', 'receipt-template.delivery.update'], true)) {
            return $user->hasModulePermission('store-config', 'edit');
        }
        if (in_array($name, ['reports.activity', 'reports.profit', 'reports.directory', 'reports.inventory', 'reports.payments', 'reports.restock'], true)) {
            return $user->hasModulePermission('reports', 'view');
        }
        if ($name === 'purchase-orders.receive') {
            return $user->hasModulePermission('purchase-orders', 'view') && $user->hasModulePermission('receiving', 'add');
        }
        if ($name === 'reports.restock.update') {
            return $user->hasModulePermission('reports', 'view') && $user->hasModulePermission('stock-counts', 'add');
        }
        if (in_array($name, ['invoices.suppliers.batch-pay', 'invoices.suppliers.bank-entry', 'invoices.suppliers.bank-template', 'invoices.suppliers.bank-import', 'invoices.suppliers.reconcile'], true)) {
            return $user->hasModulePermission('invoices.suppliers', 'record-payment');
        }
        if (in_array($name, ['supplier-invoice-approvals', 'supplier-invoice-approvals.decide'], true)) {
            return \App\Operations\SupplierInvoiceApproval::canReview($user, $name === 'supplier-invoice-approvals' ? 'view' : 'edit');
        }
        if (in_array($name, ['sales-approvals', 'sales-approvals.decide'], true)) {
            return \App\Operations\SalesApproval::canReview($user)
                && ($name !== 'sales-approvals.decide' || $user->hasModulePermission('sales-approvals', 'edit')
                    || (! $user->custom_role_id && in_array($user->accessRole(), ['supervisor', 'manager'], true)));
        }
        if (in_array($name, ['sales-quotations', 'sales-quotations.show', 'sales-quotations.expiry'], true)) {
            return $user->hasModulePermission('sales', 'view')
                && ($name !== 'sales-quotations.expiry' || $user->hasModulePermission('sales', 'add'));
        }
        if (in_array($name, ['register', 'register.show'], true)) {
            return $user->hasModulePermission('sales', 'view') && $user->hasModulePermission('register', 'history');
        }
        if (in_array($name, ['register-returns', 'register-returns.show', 'register-returns.receipt', 'register-shifts'], true)) {
            return $user->hasModulePermission('sales', 'view') && $user->hasModulePermission(str($name)->before('.')->toString(), 'view');
        }
        if ($name === 'customers.customers.credit') {
            return $user->hasModulePermission('customers.customers', 'adjust-credit');
        }
        if ($name === 'inventory.label-designs.print') {
            return $user->hasModulePermission('inventory.label-designs', 'view');
        }
        if (isset(self::modules()[$name])) {
            return $user->hasModulePermission($name, 'view');
        }
        $module = str($name)->beforeLast('.')->toString();
        $action = match (str($name)->afterLast('.')->toString()) {
            'create', 'store', 'import', 'import-template', 'import-store' => 'add',
            'edit', 'update', 'restore', 'pay', 'renew', 'receive', 'bulk-update', 'bulk-update-store', 'bulk-export', 'match', 'match-update' => 'edit',
            'archive', 'destroy' => 'delete',
            'show', 'file', 'receipt', 'aging', 'batch-show', 'reconciliation' => 'view',
            default => null,
        };

        return $action !== null && $user->hasModulePermission($module, $action);
    }
}
