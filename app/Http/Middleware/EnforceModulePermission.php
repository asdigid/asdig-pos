<?php

namespace App\Http\Middleware;

use App\Auth\RolePermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceModulePermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user->is_admin) {
            return $next($request);
        }

        $name = $request->route()->getName() ?? '';
        if (str_starts_with($name, 'register.')) {
            [$module, $action] = $this->registerPermission($request, substr($name, 9));
            abort_unless($user->hasModulePermission($module, $action), 403);
            $this->authorizeRegisterAction($request, substr($name, 9), $module);
            if (in_array($name, ['register.stock.source', 'register.stock.store'], true)
                && $request->input('type') === 'verified-return') {
                abort_unless($user->hasModulePermission('register-returns', $action), 403);
            }
            if (in_array($name, ['register.returns.store', 'register.stock.store'], true) && $request->filled('replacement')) {
                abort_unless($user->hasModulePermission('register', 'complete-sale'), 403);
            }
        } elseif (str_ends_with($name, '.status')) {
            $module = substr($name, 6, -7);
            $action = RolePermissions::transitionAction($request->input('status'), $module);
            abort_unless(isset(RolePermissions::modules()[$module]) && $user->hasModulePermission($module, $action), 403);
        } else {
            abort_unless(RolePermissions::adminRoute($user, $name), 403);
            if ($name === 'admin.reports' && $request->filled('export')) {
                abort_unless($user->hasModulePermission('reports', 'export'), 403);
            }
            if (in_array($name, ['admin.invoices.customers.pay', 'admin.invoices.suppliers.pay'], true)) {
                abort_unless($user->hasModulePermission(substr($name, 6, -4), 'record-payment'), 403);
            }
            if ($name === 'admin.customers.subscriptions.renew') {
                abort_unless($user->hasModulePermission('customers.subscriptions', 'renew'), 403);
            }
        }

        return $next($request);
    }

    private function authorizeRegisterAction(Request $request, string $name, string $module): void
    {
        $action = match ($name) {
            'checkout' => 'complete-sale',
            'hold' => $request->filled('hold_id') ? 'edit-held-order' : 'hold-order',
            'discard' => 'discard-held-order',
            'quote' => 'quotation',
            'history', 'transaction' => 'history',
            'receipt' => $request->boolean('print') && ! $request->expectsJson() ? null : 'receipt',
            'receipts.delivery', 'receipts.email' => 'email-receipt',
            'shift' => $request->isMethod('POST') ? match ($request->input('action')) {
                'open' => 'open-shift',
                'close' => 'close-shift',
                'cash-in' => 'cash-in',
                'cash-out' => 'cash-out',
                default => null,
            } : null,
            'stock.store' => match ($request->input('type')) {
                'receiving' => 'receive-stock',
                'supplier-return' => 'supplier-return',
                'customer-return' => 'unverified-return',
                default => null,
            },
            default => null,
        };
        if ($action !== null) {
            abort_unless($request->user()->hasModulePermission($module, $action), 403);
        }

        if (in_array($name, ['checkout', 'hold', 'quote', 'returns.store', 'stock.store'], true)
            && collect($request->input('lines', []))->merge(collect($request->input('replacement', [])))
                ->contains(fn ($line) => is_array($line) && (
                    (is_numeric($line['discount'] ?? null) && $line['discount'] > 0)
                    || (is_numeric($line['discount_amount'] ?? null) && $line['discount_amount'] > 0)
                ))) {
            abort_unless($request->user()->hasModulePermission('register', 'discount'), 403);
        }
    }

    private function registerPermission(Request $request, string $name): array
    {
        return match ($name) {
            'stock-counts' => ['stock-counts', 'view'],
            'stock-counts.store' => ['stock-counts', 'add'],
            'stock-transfers' => ['stock-transfers', 'view'],
            'stock-transfers.dispatch' => ['stock-transfers', 'add'],
            'stock-transfers.receive' => ['stock-transfers', 'edit'],
            'stock.source' => ['register-stock', 'view'],
            'stock.store' => ['register-stock', 'add'],
            'shift' => ['register-shifts', $request->isMethod('GET') ? 'view' : ($request->input('action') === 'open' ? 'add' : 'edit')],
            'returns.source', 'return.receipt' => ['register-returns', 'view'],
            'returns.store' => ['register-returns', 'add'],
            'customers' => ['register-customers', 'view'],
            'customers.store' => ['register-customers', 'add'],
            'hold' => ['register', $request->filled('hold_id') ? 'edit' : 'add'],
            'discard' => ['register', 'delete'],
            'checkout', 'quote' => ['register', 'add'],
            'payment-lock' => ['register', $request->isMethod('GET') ? 'view' : 'add'],
            'products' => ['register', 'view'],
            'history', 'quotation.cart', 'held', 'resume', 'kitchen', 'customer-slip', 'order-summary',
            'quotation', 'transaction', 'receipt', 'receipts.delivery', 'receipts.email' => ['register', 'view'],
            default => ['owner', 'view'],
        };
    }
}
