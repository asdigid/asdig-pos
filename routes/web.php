<?php

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\ProfitReportController;
use App\Http\Controllers\OutletStockCountController;
use App\Http\Controllers\OutletStockTransferController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\ReceiptDeliveryController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\RoleSetupController;
use App\Http\Controllers\StaffWorkspaceController;
use App\Http\Controllers\StoreOperationsController;
use App\Http\Middleware\EnforceModulePermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('receipts/shared/{record}', [ReceiptDeliveryController::class, 'shared'])
    ->whereNumber('record')->middleware('signed')->name('receipts.shared');

Route::get('/', [SessionController::class, 'index'])->name('login');

Route::middleware('guest')->group(function (): void {
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
});

Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth')->name('logout');

Route::prefix('register')->name('register.')->middleware(['auth', EnforceModulePermission::class])->controller(RegisterController::class)
    ->group(function (): void {
        Route::get('/', 'index')->withoutMiddleware(EnforceModulePermission::class)->name('index');
        Route::middleware('can:administer-pos')->group(function (): void {
            Route::get('layout-preview', [\App\Http\Controllers\StaffWorkspaceController::class, 'previewRegister'])->name('layout-preview');
            Route::post('outlet', 'assignOutlet')->name('outlet');
        });
        Route::group([], function (): void {
            Route::get('stock-counts', [OutletStockCountController::class, 'index'])->name('stock-counts');
            Route::post('stock-counts', [OutletStockCountController::class, 'store'])->name('stock-counts.store');
            Route::get('stock-transfers', [OutletStockTransferController::class, 'index'])->name('stock-transfers');
            Route::post('stock-transfers', [OutletStockTransferController::class, 'dispatch'])->name('stock-transfers.dispatch');
            Route::post('stock-transfers/{transfer}/receive', [OutletStockTransferController::class, 'receive'])
                ->whereNumber('transfer')->name('stock-transfers.receive');
            Route::get('stock/source', [\App\Http\Controllers\RegisterStockController::class, 'source'])->name('stock.source');
            Route::post('stock', [\App\Http\Controllers\RegisterStockController::class, 'store'])->name('stock.store');
        });
        Route::get('history', [\App\Http\Controllers\RegisterHistoryController::class, 'index'])->name('history');
        Route::get('quotation-cart/{record}', [\App\Http\Controllers\RegisterHistoryController::class, 'quotation'])->whereNumber('record')->name('quotation.cart');
        Route::get('shift', [\App\Http\Controllers\RegisterShiftController::class, 'index'])->name('shift');
        Route::post('shift', [\App\Http\Controllers\RegisterShiftController::class, 'store'])->name('shift.store');
        Route::get('returns/source', [\App\Http\Controllers\RegisterStockController::class, 'verifiedSource'])->name('returns.source');
        Route::post('returns', [\App\Http\Controllers\RegisterStockController::class, 'verifiedStore'])->name('returns.store');
        Route::get('products', 'products')->name('products');
        Route::get('customers', 'customers')->name('customers');
        Route::post('customers', [CustomerController::class, 'storeFromRegister'])->name('customers.store');
        Route::get('holds', 'held')->name('held');
        Route::post('holds', 'hold')->name('hold');
        Route::get('holds/{record}', 'resume')->whereNumber('record')->name('resume');
        Route::match(['get', 'post', 'delete'], 'holds/{record}/payment-lock', 'paymentLock')->whereNumber('record')->name('payment-lock');
        Route::get('holds/{record}/kitchen', 'kitchenTicket')->whereNumber('record')->name('kitchen');
        Route::get('holds/{record}/customer-slip', 'customerSlip')->whereNumber('record')->name('customer-slip');
        Route::get('holds/{record}/order-summary', 'currentOrderSummary')->whereNumber('record')->name('order-summary');
        Route::delete('holds/{record}', 'discard')->whereNumber('record')->name('discard');
        Route::post('checkout', 'checkout')->name('checkout');
        Route::post('quotations', 'quote')->name('quote');
        Route::get('quotations/{record}', 'quotation')->whereNumber('record')->name('quotation');
        Route::get('transactions/{record}', 'transaction')->whereNumber('record')->name('transaction');
        Route::get('return-receipts/{record}', 'returnReceipt')->whereNumber('record')->name('return.receipt');
        Route::get('receipts/{record}', 'receipt')->whereNumber('record')->name('receipt');
        Route::get('receipts/{record}/delivery', [ReceiptDeliveryController::class, 'options'])
            ->whereNumber('record')->name('receipts.delivery');
        Route::post('receipts/{record}/email', [ReceiptDeliveryController::class, 'email'])
            ->whereNumber('record')->middleware('throttle:10,1')->name('receipts.email');
    });

Route::prefix('staff')->name('staff.')->middleware('auth')->controller(StaffWorkspaceController::class)
    ->group(function (): void {
        Route::post('messages/{record}/read', 'markRead')->whereNumber('record')->name('messages.read');
        Route::post('access', 'requestAccess')->middleware('throttle:5,1')->name('access.request');
    });

Route::prefix('admin')->name('admin.')->middleware(['auth', EnforceModulePermission::class])
    ->group(function (): void {
        Route::get('/', [StoreOperationsController::class, 'overview'])->name('dashboard');
        Route::get('team/roles', [RoleSetupController::class, 'index'])->name('roles');
        Route::put('team/roles/permissions/{role}', [RoleSetupController::class, 'update'])
            ->whereIn('role', ['staff', 'supervisor', 'manager'])->name('roles.permissions');
        Route::prefix('settings/integrations')->controller(IntegrationController::class)
            ->middleware('can:administer-pos')->group(function (): void {
                Route::get('/', 'index')->name('integrations');
                Route::post('/', 'issue')->name('integrations.issue');
                Route::delete('/{key}', 'revoke')->whereUuid('key')->name('integrations.revoke');
            });
        Route::get('reports/profit', ProfitReportController::class)->name('reports.profit');
        Route::get('reports/payments', \App\Http\Controllers\PaymentsReportController::class)->name('reports.payments');
        Route::get('reports/directory', [StoreOperationsController::class, 'reportDirectory'])->name('reports.directory');
        Route::get('reports/restock', [\App\Http\Controllers\RestockReportController::class, 'index'])->name('reports.restock');
        Route::put('reports/restock', [\App\Http\Controllers\RestockReportController::class, 'save'])->name('reports.restock.update');
        Route::get('reports/inventory', [StoreOperationsController::class, 'inventoryReport'])->name('reports.inventory');
        Route::get('reports', [StoreOperationsController::class, 'overview'])->name('reports');
        $workspace = \App\Http\Controllers\AdminWorkflowController::class;
        Route::prefix('sales/approvals')->controller(\App\Http\Controllers\SalesApprovalController::class)->group(function (): void {
            Route::get('/', 'index')->name('sales-approvals');
            Route::post('/{record}', 'decide')->whereNumber('record')->name('sales-approvals.decide');
        });
        Route::prefix('sales/quotations')->controller(\App\Http\Controllers\SalesQuotationController::class)->group(function (): void {
            Route::get('/', 'index')->name('sales-quotations');
            Route::get('/{record}', 'show')->whereNumber('record')->name('sales-quotations.show');
            Route::put('/{record}/expiry', 'expiry')->whereNumber('record')->name('sales-quotations.expiry');
        });
        Route::get('sales/returns', [$workspace, 'index'])->defaults('workflow', 'register-returns')->name('register-returns');
        Route::get('sales/held-orders', [$workspace, 'index'])->defaults('workflow', 'register')->name('register');
        Route::get('sales/returns/{record}', [$workspace, 'showReturn'])->whereNumber('record')->name('register-returns.show');
        Route::get('sales/returns/{record}/receipt', [$workspace, 'returnReceipt'])->whereNumber('record')->name('register-returns.receipt');
        Route::get('sales/held-orders/{record}', [$workspace, 'showHeldOrder'])->whereNumber('record')->name('register.show');
        Route::get('finance/cashier-shifts', [$workspace, 'index'])->defaults('workflow', 'register-shifts')->name('register-shifts');
        Route::get('reports/activity', [$workspace, 'index'])->defaults('workflow', 'reports.activity')->name('reports.activity');
        Route::get('purchasing/stock-counts', [OutletStockCountController::class, 'index'])->name('stock-counts');
        Route::post('purchasing/stock-counts', [OutletStockCountController::class, 'store'])->name('stock-counts.store');
        Route::get('purchasing/stock-transfers', [OutletStockTransferController::class, 'index'])->name('stock-transfers');
        Route::post('purchasing/stock-transfers', [OutletStockTransferController::class, 'dispatch'])->name('stock-transfers.store');
        Route::post('purchasing/stock-transfers/{transfer}/receive', [OutletStockTransferController::class, 'receive'])
            ->whereNumber('transfer')->name('stock-transfers.receive');
        foreach (['register', 'payments', 'taxes'] as $section) {
            Route::get("settings/$section", [StoreOperationsController::class, 'settings'])
                ->defaults('setting', 'store-config')->defaults('section', $section)->name("store-config.$section");
        }
        Route::put('settings/payments', [StoreOperationsController::class, 'saveStorePreferences'])->defaults('section', 'payments')->name('store-config.payments.update');
        Route::put('settings/taxes', [StoreOperationsController::class, 'saveStorePreferences'])->defaults('section', 'taxes')->name('store-config.taxes.update');
        Route::put('settings/receipt/delivery', [StoreOperationsController::class, 'saveStorePreferences'])->defaults('section', 'delivery')->name('receipt-template.delivery.update');
        $nestedPaths = [
            'gift-cards' => 'customers/gift-cards',
            'appointments' => 'customers/appointments',
            'suppliers' => 'purchasing/suppliers',
            'receiving' => 'purchasing/receiving',
            'purchase-orders' => 'purchasing/purchase-orders',
            'invoices/customers' => 'finance/receivables',
            'invoices/suppliers' => 'finance/payables',
            'expenses' => 'finance/expenses',
            'deliveries' => 'operations/deliveries',
            'work-orders' => 'operations/work-orders',
            'employees' => 'team/employees',
            'messages' => 'team/messages',
            'permission-requests' => 'team/permission-requests',
            'store-config' => 'settings/store',
            'appearance' => 'settings/themes',
            'locations' => 'settings/locations',
            'receipt-template' => 'settings/receipt',
        ];

        $previousPaths = [
            'finance/customer-invoices' => $nestedPaths['invoices/customers'],
            'finance/supplier-invoices' => $nestedPaths['invoices/suppliers'],
            'settings/appearance' => $nestedPaths['appearance'],
        ];
        foreach ($nestedPaths + $previousPaths as $oldPath => $newPath) {
            Route::get("$oldPath/{suffix?}", function (Request $request, ?string $suffix = null) use ($newPath) {
                $path = "/admin/$newPath".($suffix === null ? '' : "/$suffix");
                $query = $request->getQueryString();

                return redirect($path.($query === null ? '' : "?$query"));
            })->where('suffix', 'create|logo|[0-9]+(?:/edit)?');
        }

        Route::get($nestedPaths['appearance'], [StoreOperationsController::class, 'appearance'])->name('appearance');
        Route::put($nestedPaths['appearance'], [StoreOperationsController::class, 'saveAppearance'])->name('appearance.update');
        Route::put($nestedPaths['receipt-template'].'/numbering', [StoreOperationsController::class, 'saveReceiptNumbering'])->name('receipt-template.numbering.update');
        Route::get($nestedPaths['store-config'].'/logo', [StoreOperationsController::class, 'storeLogo'])->name('store-config.logo');

        foreach (array_keys(config('operations.settings')) as $key) {
            $path = $nestedPaths[$key] ?? $key;
            Route::get($path, [StoreOperationsController::class, 'settings'])->defaults('setting', $key)->name($key);
            Route::put($path, [StoreOperationsController::class, 'saveSettings'])->defaults('setting', $key)->name("$key.update");
        }

        foreach (config('operations.modules') as $kind => $module) {
            $legacyPath = $module['path'] ?? $kind;
            $path = $nestedPaths[$legacyPath] ?? $legacyPath;
            $name = $module['route'] ?? $kind;

            Route::controller(OperationsController::class)->group(function () use ($path, $name, $kind, $module): void {
                if ($kind !== 'roles') {
                    Route::get($path, 'index')->defaults('operation', $kind)->name($name);
                }
                Route::get("$path/create", 'create')->defaults('operation', $kind)->name("$name.create");
                Route::post($path, 'save')->defaults('operation', $kind)->name("$name.store");
                Route::get("$path/{record}", 'show')->whereNumber('record')->defaults('operation', $kind)->name("$name.show");
                if (! ($module['locked'] ?? false)) {
                    Route::get("$path/{record}/edit", 'edit')->whereNumber('record')->defaults('operation', $kind)->name("$name.edit");
                    Route::put("$path/{record}", 'save')->whereNumber('record')->defaults('operation', $kind)->name("$name.update");
                }
                Route::patch("$path/{record}/status", 'transition')->whereNumber('record')->defaults('operation', $kind)->name("$name.status");

                if (in_array($kind, ['customer-invoices', 'supplier-invoices'], true)) {
                    Route::post("$path/{record}/payments", 'payInvoice')->whereNumber('record')->defaults('operation', $kind)->name("$name.pay");
                }
                if ($kind === 'suppliers') {
                    Route::get("$path/{record}/files/{file}", 'supplierFile')->whereNumber('record')
                        ->where('file', 'image|[0-4]')->defaults('operation', $kind)->name("$name.file");
                }
                if ($kind === 'subscriptions') {
                    Route::post("$path/{record}/renew", 'renew')->whereNumber('record')->defaults('operation', $kind)->name("$name.renew");
                }
            });
        }

        Route::prefix('finance/payables/reconciliation')->controller(\App\Http\Controllers\SupplierPaymentReconciliationController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('invoices.suppliers.reconciliation');
                Route::post('/entries', 'addEntry')->name('invoices.suppliers.bank-entry');
                Route::get('/template', 'template')->name('invoices.suppliers.bank-template');
                Route::post('/import', 'import')->name('invoices.suppliers.bank-import');
                Route::post('/{record}', 'update')->whereNumber('record')->name('invoices.suppliers.reconcile');
            });
        Route::post('finance/payables/payment-batches', [\App\Http\Controllers\SupplierPaymentBatchController::class, 'store'])
            ->name('invoices.suppliers.batch-pay');
        Route::get('finance/payables/payment-batches/{record}', [\App\Http\Controllers\SupplierPaymentBatchController::class, 'show'])
            ->whereNumber('record')->name('invoices.suppliers.batch-show');
        Route::get('finance/payables/aging', \App\Http\Controllers\PayablesAgingController::class)->name('invoices.suppliers.aging');
        Route::get('finance/supplier-invoice-approvals', [\App\Http\Controllers\SupplierInvoiceApprovalController::class, 'index'])
            ->name('supplier-invoice-approvals');
        Route::post('finance/supplier-invoice-approvals/{record}', [\App\Http\Controllers\SupplierInvoiceApprovalController::class, 'decide'])
            ->whereNumber('record')->name('supplier-invoice-approvals.decide');
        Route::get('finance/payables/{record}/match', [\App\Http\Controllers\SupplierInvoiceMatchController::class, 'edit'])
            ->whereNumber('record')->name('invoices.suppliers.match');
        Route::put('finance/payables/{record}/match', [\App\Http\Controllers\SupplierInvoiceMatchController::class, 'update'])
            ->whereNumber('record')->name('invoices.suppliers.match-update');
        Route::post('purchasing/purchase-orders/{record}/receive', [\App\Http\Controllers\PurchaseOrderReceivingController::class, 'store'])
            ->whereNumber('record')->name('purchase-orders.receive');
        Route::get('sales/{record}/receipt', [StoreOperationsController::class, 'receipt'])->whereNumber('record')->name('sales.receipt');
    });

Route::prefix('admin/inventory')->name('admin.inventory.')->middleware(['auth', EnforceModulePermission::class])
    ->group(function (): void {
        foreach (array_keys(config('inventory.resources')) as $resource) {
            Route::get($resource, [InventoryController::class, 'index'])
                ->defaults('inventory', $resource)->name($resource);
            Route::get("$resource/create", [InventoryController::class, 'create'])
                ->defaults('inventory', $resource)->name("$resource.create");
            Route::post($resource, [InventoryController::class, 'save'])
                ->defaults('inventory', $resource)->name("$resource.store");
            Route::get("$resource/import", [\App\Http\Controllers\InventoryImportController::class, 'index'])
                ->defaults('inventory', $resource)->name("$resource.import");
            Route::get("$resource/import/template", [\App\Http\Controllers\InventoryImportController::class, 'template'])
                ->defaults('inventory', $resource)->name("$resource.import-template");
            Route::post("$resource/import", [\App\Http\Controllers\InventoryImportController::class, 'store'])
                ->defaults('inventory', $resource)->name("$resource.import-store");
            Route::get("$resource/{record}/edit", [InventoryController::class, 'edit'])
                ->whereNumber('record')->defaults('inventory', $resource)->name("$resource.edit");
            Route::put("$resource/{record}", [InventoryController::class, 'save'])
                ->whereNumber('record')->defaults('inventory', $resource)->name("$resource.update");
            Route::delete("$resource/{record}", [InventoryController::class, 'destroy'])
                ->whereNumber('record')->defaults('inventory', $resource)->name("$resource.destroy");
        }

        Route::controller(\App\Http\Controllers\InventoryImportController::class)->group(function (): void {
            Route::get('items/bulk-update', 'index')->defaults('inventory', 'items')->defaults('bulk_update', true)->name('items.bulk-update');
            Route::post('items/bulk-update', 'store')->defaults('inventory', 'items')->defaults('bulk_update', true)->name('items.bulk-update-store');
            Route::get('items/export', 'export')->name('items.bulk-export');
        });

        Route::get('price-check', [InventoryController::class, 'priceCheck'])->name('price-check');
        Route::get('label-designs/{record}/print', [InventoryController::class, 'printLabels'])
            ->whereNumber('record')->defaults('inventory', 'label-designs')->name('label-designs.print');
    });

Route::prefix('admin/customers/customers')->name('admin.customers.')
    ->middleware(['auth', EnforceModulePermission::class])->controller(CustomerController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('customers');
        Route::get('/create', 'create')->name('customers.create');
        Route::post('/', 'store')->name('customers.store');
        Route::get('/{customer}', 'show')->whereNumber('customer')->withTrashed()->name('customers.show');
        Route::get('/{customer}/files/{file}', 'file')->whereNumber('customer')
            ->where('file', 'image|[0-4]')->withTrashed()->name('customers.file');
        Route::get('/{customer}/edit', 'edit')->whereNumber('customer')->name('customers.edit');
        Route::post('/{customer}/credit', 'adjustCredit')->whereNumber('customer')->name('customers.credit');
        Route::put('/{customer}', 'update')->whereNumber('customer')->name('customers.update');
        Route::delete('/{customer}', 'archive')->whereNumber('customer')->name('customers.archive');
        Route::patch('/{customer}/restore', 'restore')->whereNumber('customer')->withTrashed()->name('customers.restore');
    });
