<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InventoryRecord;
use App\Models\PosRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    use RefreshDatabase;

    private const DATE = '2026-11-28';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite()->actingAs(User::factory()->create(['is_admin' => true]));
    }

    public function test_receiving_sales_gift_cards_receipts_and_reversals_share_stock(): void
    {
        $item = InventoryRecord::create(['kind' => 'items', 'name' => 'Coffee', 'code' => 'COFFEE', 'price' => 15000, 'details' => ['stock' => 0]]);
        $supplier = $this->add('suppliers', 'suppliers', ['title' => 'Coffee supplier']);
        $receipt = $this->add('receiving', 'receiving', [
            'title' => 'Morning restock', 'occurred_on' => self::DATE, 'related_id' => $supplier->id,
            'lines' => [['item' => $item->id, 'quantity' => 3, 'cost' => 9000]],
        ]);
        $this->assertSame(27000, $receipt->amount);
        $this->assertSame(3, $item->refresh()->details['stock']);

        $gift = $this->add('gift-cards', 'gift-cards', ['title' => 'Birthday gift', 'occurred_on' => self::DATE, 'amount' => 50000]);
        $data = [
            'title' => 'Counter sale', 'occurred_on' => self::DATE, 'payment_method' => 'gift-card', 'gift_code' => $gift->reference,
            'lines' => [['item' => $item->id, 'quantity' => 2]], 'submission_token' => (string) Str::uuid(),
        ];
        $sale = $this->add('sales', 'sales', $data);
        $this->post(route('admin.sales.store'), $data)->assertRedirect(route('admin.sales.show', $sale));
        $this->assertSame(1, $item->refresh()->details['stock']);
        $this->assertSame(20000, $gift->refresh()->balance);
        $this->get(route('admin.sales.receipt', $sale))->assertOk()->assertSeeText('Rp 30.000');
        $this->get(route('admin.sales.show', $sale))->assertOk()->assertSee('Gift Card');
        $this->get(route('admin.reports', ['from' => self::DATE, 'to' => self::DATE]))->assertOk()->assertSee('30.000');
        $this->get(route('admin.reports', ['export' => 'csv']))->assertDownload('asdig-pos-report.csv');

        $this->patch(route('admin.receiving.status', $receipt), ['status' => 'voided', 'reason' => 'Wrong receipt'])
            ->assertSessionHasErrors('lines');
        $this->assertSame('posted', $receipt->refresh()->status);
        $this->patch(route('admin.sales.status', $sale), ['status' => 'voided', 'reason' => 'Cancelled at counter'])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, $item->refresh()->details['stock']);
        $this->assertSame(50000, $gift->refresh()->balance);

        $this->patch(route('admin.receiving.status', $receipt), ['status' => 'voided', 'reason' => 'Supplier correction'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $item->refresh()->details['stock']);
        $this->post(route('admin.sales.store'), [...$data, 'submission_token' => (string) Str::uuid()])
            ->assertSessionHasErrors('lines');
        $this->assertDatabaseCount('pos_lines', 2);
    }

    public function test_invoices_and_subscription_renewals_record_activity_once(): void
    {
        $customer = Customer::create(['name' => 'Ayu']);
        $invoice = $this->add('invoices.customers', 'customer-invoices', [
            'title' => 'November invoice', 'customer_id' => $customer->id, 'occurred_on' => self::DATE, 'amount' => 40000,
        ]);
        $payment = ['amount' => 15000, 'payment_token' => (string) Str::uuid()];
        $this->post(route('admin.invoices.customers.pay', $invoice), $payment)->assertSessionHasNoErrors();
        $this->post(route('admin.invoices.customers.pay', $invoice), $payment)->assertSessionHasNoErrors();
        $this->assertSame(25000, $invoice->refresh()->balance);
        $this->patch(route('admin.invoices.customers.status', $invoice), ['status' => 'voided', 'reason' => 'Duplicate'])
            ->assertSessionHasErrors('status');
        $this->post(route('admin.invoices.customers.pay', $invoice), ['amount' => 25000, 'payment_token' => (string) Str::uuid()])
            ->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->get(route('admin.invoices.customers.show', $invoice))->assertOk()->assertSee('Paid');

        $subscription = $this->add('customers.subscriptions', 'subscriptions', [
            'title' => 'Weekly coffee', 'customer_id' => $customer->id, 'occurred_on' => self::DATE, 'amount' => 30000, 'cycle' => 'weekly',
        ]);
        $this->post(route('admin.customers.subscriptions.renew', $subscription), ['renewal_date' => self::DATE])
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-12-05', $subscription->refresh()->occurred_on);
        $this->post(route('admin.customers.subscriptions.renew', $subscription), ['renewal_date' => self::DATE])
            ->assertSessionHasErrors('renewal_date');
    }

    public function test_kit_void_reverses_original_components_and_stale_stock_edits_are_rejected(): void
    {
        $item = InventoryRecord::create(['kind' => 'items', 'name' => 'Cup', 'code' => 'CUP', 'price' => 5000, 'details' => ['stock' => 6]]);
        $kit = InventoryRecord::create(['kind' => 'item-kits', 'name' => 'Pair', 'code' => 'PAIR', 'price' => 9000, 'details' => []]);
        $kit->targets()->attach($item->id, ['role' => 'components', 'quantity' => 2]);
        $sale = $this->add('sales', 'sales', [
            'title' => 'Pair sale', 'occurred_on' => self::DATE, 'payment_method' => 'cash',
            'lines' => [['item' => $kit->id, 'quantity' => 1]],
        ]);
        $this->assertSame(4, $item->refresh()->details['stock']);
        $this->put(route('admin.inventory.items.update', $item), [
            'name' => 'Cup', 'code' => 'CUP', 'price' => 5000, 'stock' => 6, 'stock_at_open' => 6,
        ])->assertSessionHasErrors('stock');
        $kit->targets()->updateExistingPivot($item->id, ['quantity' => 5]);
        $this->patch(route('admin.sales.status', $sale), ['status' => 'voided', 'reason' => 'Sale correction'])
            ->assertSessionHasNoErrors();
        $this->assertSame(6, $item->refresh()->details['stock']);
    }

    public function test_staff_messages_permissions_and_suspension_are_enforced(): void
    {
        $admin = auth()->user();
        $employee = $this->add('employees', 'employees', [
            'title' => 'Rina', 'email' => 'rina@example.com', 'role' => 'staff', 'position' => 'Cashier',
            'password' => 'demonstration-password', 'password_confirmation' => 'demonstration-password',
        ]);
        $message = $this->add('messages', 'messages', ['title' => 'Shift update', 'related_id' => $employee->id, 'body' => 'Start at nine.']);
        $staff = $employee->user;
        $this->actingAs($staff)->get('/')->assertOk()->assertSee('Start at nine.');
        $this->post(route('staff.messages.read', $message))->assertRedirect('/');
        $this->get('/')->assertOk()->assertDontSee('Mark as read');
        $this->post(route('staff.access.request'), ['reason' => 'I manage the store on Sundays.'])->assertRedirect('/');
        $permission = PosRecord::where('kind', 'permission-requests')->sole();
        $approval = route('admin.permission-requests.status', $permission);
        $this->patch($approval, ['status' => 'approved', 'reason' => 'Unsanctioned'])->assertForbidden();

        $this->actingAs($admin)->get(route('admin.permission-requests.show', $permission))->assertOk()->assertSee('Approve and grant admin access');
        $this->patch($approval, ['status' => 'approved', 'reason' => 'Store manager verified'])->assertSessionHasNoErrors();
        $this->assertTrue($staff->refresh()->is_admin);
        $this->patch(route('admin.employees.status', $employee), ['status' => 'suspended'])->assertSessionHasNoErrors();
        $this->actingAs($staff->refresh())->get('/admin/')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_remaining_workflows_have_forms_saved_state_and_settings(): void
    {
        $customer = Customer::create(['name' => 'Ayu']);
        $location = $this->add('locations', 'locations', ['title' => 'Jakarta', 'address' => 'Main street']);
        $supplier = $this->add('suppliers', 'suppliers', ['title' => 'Vendor']);
        $cases = [
            ['deliveries', 'deliveries', ['occurred_on' => self::DATE, 'customer_id' => $customer->id, 'address' => 'Delivery address'], 'dispatched'],
            ['work-orders', 'work-orders', ['occurred_on' => self::DATE, 'instructions' => 'Check equipment.'], 'in-progress'],
            ['expenses', 'expenses', ['occurred_on' => self::DATE, 'amount' => 25000, 'category' => 'Maintenance'], 'voided'],
            ['appointments', 'appointments', ['occurred_on' => self::DATE, 'customer_id' => $customer->id, 'starts_at' => '09:00', 'duration' => 30], 'completed'],
            ['invoices.suppliers', 'supplier-invoices', ['occurred_on' => self::DATE, 'related_id' => $supplier->id, 'amount' => 50000], 'voided'],
            ['support', 'support', ['priority' => 'normal', 'issue' => 'Check the label printer.'], 'resolved'],
        ];

        foreach ($cases as [$route, $kind, $fields, $state]) {
            $this->get(route("admin.$route.create"))->assertOk();
            $record = $this->add($route, $kind, ['title' => 'Test '.$kind, ...$fields]);
            $this->get(route("admin.$route.show", $record))->assertOk()->assertSee($record->title);
            $this->patch(route("admin.$route.status", $record), ['status' => $state, 'reason' => 'Test workflow'])
                ->assertSessionHasNoErrors();
            $this->assertSame($state, $record->refresh()->status);
        }

        $this->put(route('admin.store-config.update'), [
            'store_name' => 'Kopi ASDIG', 'default_location' => $location->id, 'default_payment' => 'cash', 'low_stock_at' => 10, 'admin_theme' => 'plum', 'register_theme' => 'amber',
            'admin_appearance' => 'dark', 'register_appearance' => 'light',
        ])->assertSessionHasNoErrors();
        $this->get(route('admin.store-config'))->assertOk()->assertSee('Kopi ASDIG')->assertSee('data-pos-theme="plum"', false)->assertSee('data-pos-appearance="dark"', false);
        $this->get(route('register.index'))->assertOk()->assertSee('data-pos-theme="amber"', false)->assertSee('data-pos-appearance="light"', false);
        $this->put(route('admin.receipt-template.update'), [
            'heading' => 'Thank you', 'width' => '58', 'show_customer' => 0, 'show_payment' => 1,
        ])->assertSessionHasNoErrors();
        $this->get(route('admin.receipt-template'))->assertOk()->assertSee('Thank you')->assertSee('58 mm');
        $this->put(route('admin.receipt-template.update'), [
            'heading' => 'Thank you', 'width' => '210', 'show_customer' => 0, 'show_payment' => 1,
        ])->assertSessionHasNoErrors();
        $this->get(route('admin.receipt-template'))->assertOk()->assertSee('data-paper-width="210"', false);
    }

    private function add(string $route, string $kind, array $fields): PosRecord
    {
        $this->post(route("admin.$route.store"), ['submission_token' => (string) Str::uuid(), ...$fields])
            ->assertRedirect()->assertSessionHasNoErrors();

        return PosRecord::where('kind', $kind)->latest('id')->firstOrFail();
    }
}
