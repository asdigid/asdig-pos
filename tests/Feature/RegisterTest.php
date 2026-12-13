<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InventoryRecord;
use App\Models\PosRecord;
use App\Models\User;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_delivery_requires_the_cashier_and_shared_links_expire(): void
    {
        $cashier = User::factory()->create();
        $this->withoutVite()->actingAs($cashier);
        $customer = Customer::create(['name' => 'Ayu', 'email' => 'ayu@example.com']);
        $sale = PosRecord::create([
            'kind' => 'sales', 'status' => 'completed', 'title' => 'Test sale', 'reference' => 'TEST-RECEIPT',
            'user_id' => $cashier->id, 'customer_id' => $customer->id, 'occurred_on' => today()->toDateString(),
            'amount' => 25000, 'details' => ['payment_method' => 'cash'],
        ]);
        $delivery = route('register.receipts.delivery', $sale);
        $email = route('register.receipts.email', $sale);
        $this->getJson($delivery)->assertJsonPath('email_url', null)->assertJsonPath('whatsapp', null);
        $this->postJson($email, ['email' => $customer->email])->assertForbidden();

        \Illuminate\Support\Facades\DB::table('pos_settings')->insert([
            'key' => 'store-config', 'value' => json_encode(['receipt_email' => true, 'receipt_whatsapp' => true, 'receipt_telegram' => true]),
        ]);
        $this->freezeSecond();
        $options = $this->getJson($delivery)->assertOk()->assertJsonPath('email', $customer->email)->json();
        $this->assertStringStartsWith('https://wa.me/', $options['whatsapp']);
        parse_str(parse_url($options['telegram'], PHP_URL_QUERY), $share);
        config(['mail.default' => 'log']);
        $this->postJson($email, ['email' => $customer->email])->assertUnprocessable()->assertJsonValidationErrors('email');
        config(['mail.default' => 'smtp']);
        \Illuminate\Support\Facades\Mail::shouldReceive('raw')->once()
            ->withArgs(fn (string $body) => str_contains($body, $share['url']));
        $this->postJson($email, ['email' => $customer->email])->assertOk()->assertJsonPath('sent', true);

        $this->actingAs(User::factory()->create())->getJson($delivery)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->get($share['url'])->assertOk()->assertSee('TEST-RECEIPT')->assertDontSee('Back to register');
        $this->get(route('receipts.shared', $sale))->assertForbidden();
        $this->travel(8)->days();
        $this->get($share['url'])->assertForbidden();
    }

    public function test_checkout_rejects_quantities_that_exceed_stock_across_cart_lines(): void
    {
        $this->actingAs(User::factory()->create());
        $item = $this->item();
        $this->postJson(route('register.checkout'), [
            'token' => (string) Str::uuid(), 'mode' => 'retail', 'payment' => 'cash',
            'cash_received' => 225000, 'expected_total' => 225000,
            'lines' => [
                ['item' => $item->id, 'quantity' => 5],
                ['item' => $item->id, 'quantity' => 4],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->assertSame(8, (int) $item->refresh()->details['stock']);
        $this->assertDatabaseMissing('pos_records', ['kind' => 'sales']);
    }

    public function test_bank_transfer_checkout_accepts_and_saves_an_optional_reference(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $item = $this->item();
        foreach (['transfer', 'cash-transfer'] as $method) {
            $sale = [
                'token' => (string) Str::uuid(), 'mode' => 'retail', 'payment' => $method,
                'cash_received' => $method === 'cash-transfer' ? 10000 : null,
                'expected_total' => 25000, 'external_confirmed' => true,
                'lines' => [['item' => $item->id, 'quantity' => 1]],
            ];
            $this->postJson(route('register.checkout'), [...$sale, 'token' => (string) Str::uuid()])->assertOk();
            $posted = $this->postJson(route('register.checkout'), [
                ...$sale, 'transfer_reference' => 'TRX-085412', 'transfer_bank' => 'BCA',
            ])->assertOk();
            $record = PosRecord::where('submission_token', $sale['token'])->sole();
            $this->assertSame('TRX-085412', $record->details['transfer_reference']);
            $this->assertSame('BCA', $record->details['transfer_bank']);
            $this->get($posted->json('receipt'))->assertOk()->assertSee('TRX-085412');
        }
    }

    public function test_card_checkouts_accept_and_record_an_optional_terminal_reference(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $item = $this->item();
        foreach (['card', 'cash-card'] as $method) {
            $sale = [
                'token' => (string) Str::uuid(), 'mode' => 'retail', 'payment' => $method,
                'cash_received' => $method === 'cash-card' ? 10000 : null,
                'expected_total' => 25000, 'external_confirmed' => true,
                'lines' => [['item' => $item->id, 'quantity' => 1]],
            ];
            $this->postJson(route('register.checkout'), [...$sale, 'token' => (string) Str::uuid()])->assertOk();
            $posted = $this->postJson(route('register.checkout'), [
                ...$sale, 'card_reference' => 'EDC-085412', 'card_provider' => 'BCA', 'card_network' => 'GPN',
            ])->assertOk();
            $record = PosRecord::where('submission_token', $sale['token'])->sole();
            $this->assertSame('EDC-085412', $record->details['card_reference']);
            $this->assertSame('BCA', $record->details['card_provider']);
            $this->assertSame('GPN', $record->details['card_network']);
            $this->get($posted->json('receipt'))->assertOk()->assertSee('EDC-085412');
        }
    }

    public function test_cashier_can_create_a_customer_from_the_register(): void
    {
        $url = route('register.customers.store');
        $this->postJson($url, ['name' => 'Ayu'])->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->postJson($url, ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');
        $customer = $this->postJson($url, [
            'name' => 'Ayu', 'phone' => '08123456789', 'email' => 'ayu@example.com', 'address' => 'Jl. Merdeka 12',
        ])
            ->assertCreated()->assertJsonPath('name', 'Ayu')->json();
        $this->assertDatabaseHas('customers', ['id' => $customer['id'], 'address' => 'Jl. Merdeka 12']);
        $this->getJson(route('register.customers', ['q' => '0812345']))->assertExactJson([$customer]);
    }

    public function test_cash_split_validates_external_payment_and_redeems_only_the_gift_card_balance(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $item = $this->item();
        $sale = [
            'token' => (string) Str::uuid(), 'mode' => 'retail', 'payment' => 'cash-qris',
            'cash_received' => 10000, 'expected_total' => 25000,
            'lines' => [['item' => $item->id, 'quantity' => 1]],
        ];
        $this->postJson(route('register.checkout'), [...$sale, 'external_confirmed' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('payment');
        $this->postJson(route('register.checkout'), [...$sale, 'external_confirmed' => true])->assertOk();
        $this->assertSame(15000, PosRecord::where('kind', 'sales')->sole()->details['second_payment_amount']);

        $card = PosRecord::create([
            'kind' => 'gift-cards', 'status' => 'active', 'title' => 'Test card', 'reference' => 'TEST-CARD',
            'occurred_on' => today()->toDateString(), 'amount' => 20000, 'balance' => 20000, 'details' => [],
        ]);
        $giftSale = [...$sale, 'token' => (string) Str::uuid(), 'payment' => 'cash-gift-card', 'gift_code' => $card->reference];
        $posted = $this->postJson(route('register.checkout'), $giftSale)->assertOk();
        $this->postJson(route('register.checkout'), $giftSale)->assertExactJson($posted->json());
        $this->assertSame(5000, $card->refresh()->balance);
        $this->assertSame(6, $item->refresh()->details['stock']);
        $this->get($posted->json('receipt'))->assertOk()->assertSee('Rp 15.000');
    }

    public function test_cash_and_invoice_checkout_records_only_the_unpaid_balance(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $item = $this->item();
        $customer = Customer::create(['name' => 'Ayu']);
        $sale = [
            'token' => (string) Str::uuid(), 'mode' => 'retail', 'payment' => 'cash-invoice',
            'cash_received' => 10000, 'expected_total' => 25000,
            'invoice_due_on' => now(config('inventory.timezone'))->addWeek()->toDateString(),
            'lines' => [['item' => $item->id, 'quantity' => 1]],
        ];
        $this->postJson(route('register.checkout'), $sale)->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $sale['customer_id'] = $customer->id;
        $this->postJson(route('register.checkout'), [...$sale, 'cash_received' => 25000])
            ->assertUnprocessable()->assertJsonValidationErrors('cash_received');
        $this->assertSame(8, $item->refresh()->details['stock']);
        $posted = $this->postJson(route('register.checkout'), $sale)->assertOk()->assertJsonPath('change', null);
        $this->postJson(route('register.checkout'), $sale)->assertExactJson($posted->json());
        $this->assertSame(7, $item->refresh()->details['stock']);
        $invoice = PosRecord::where('kind', 'customer-invoices')->sole();
        $this->assertSame(15000, $invoice->amount);
        $this->assertSame(15000, $invoice->balance);
        $this->assertSame($customer->id, $invoice->customer_id);
        $this->get($posted->json('receipt'))->assertOk()->assertSee('Rp 10.000')->assertSee('Rp 15.000');
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.invoices.customers.pay', $invoice), [
                'amount' => 15000, 'payment_token' => (string) Str::uuid(),
            ])->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->assertSame(0, $invoice->balance);
    }

    public function test_register_receives_stock_and_caps_linked_returns(): void
    {
        $item = $this->item();
        $supplier = PosRecord::create([
            'kind' => 'suppliers', 'status' => 'active', 'title' => 'Test supplier',
            'occurred_on' => today()->toDateString(), 'details' => [],
        ]);
        $receiving = [
            'type' => 'receiving', 'token' => (string) Str::uuid(), 'supplier' => $supplier->id,
            'lines' => [['id' => $item->id, 'quantity' => 2, 'cost' => 10000]],
        ];
        $this->actingAs(User::factory()->create())->postJson(route('register.stock.store'), $receiving)->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $receipt = $this->postJson(route('register.stock.store'), $receiving)->assertOk()->assertJsonPath('amount', 20000);
        $this->assertSame(10, $item->refresh()->details['stock']);

        $source = ['type' => 'supplier-return', 'reference' => $receipt->json('reference')];
        $line = $this->getJson(route('register.stock.source', $source))->assertOk()->assertJsonPath('0.remaining', 2)->json('0.id');
        $return = [...$source, 'token' => (string) Str::uuid(), 'notes' => 'Supplier accepted return',
            'lines' => [['id' => $line, 'quantity' => 2]]];
        $posted = $this->postJson(route('register.stock.store'), $return)->assertOk()->assertJsonPath('amount', 20000);
        $this->postJson(route('register.stock.store'), $return)->assertExactJson($posted->json());
        $this->postJson(route('register.stock.store'), [...$return, 'token' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->assertSame(8, $item->refresh()->details['stock']);
    }

    public function test_register_saves_a_printable_quotation_without_moving_stock(): void
    {
        $this->actingAs(User::factory()->create());
        $item = $this->item();
        $payload = [
            'token' => (string) Str::uuid(), 'mode' => 'retail', 'expected_total' => 25000,
            'lines' => [['item' => $item->id, 'quantity' => 1]],
        ];

        $quote = $this->postJson(route('register.quote'), $payload)->assertOk();
        $this->postJson(route('register.quote'), $payload)->assertExactJson($quote->json());
        $this->get($quote->json('url'))->assertOk()->assertSee('Rp 25.000');
        $this->assertSame(8, (int) $item->refresh()->details['stock']);
        $this->assertDatabaseCount('pos_records', 1);
        $this->assertDatabaseCount('pos_postings', 0);
    }

    public function test_verified_return_uses_original_sale_price_and_restocks(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $item = $this->item();
        $this->postJson(route('register.checkout'), [
            'token' => (string) Str::uuid(), 'mode' => 'retail', 'payment' => 'cash',
            'cash_received' => 40000, 'expected_total' => 40000,
            'lines' => [['item' => $item->id, 'quantity' => 2, 'discount' => 20]],
        ])->assertOk();
        $sale = PosRecord::where('kind', 'sales')->firstOrFail();
        $source = ['type' => 'verified-return', 'reference' => $sale->reference];
        $line = $this->getJson(route('register.stock.source', $source))->assertOk()
            ->assertJsonPath('0.price', 20000)->json('0.id');
        $receiptNumber = 'S-'.$sale->id;
        $this->withoutVite()->get(route('register.receipt', $sale))->assertOk()->assertSee($receiptNumber);
        $this->getJson(route('register.stock.source', [...$source, 'reference' => strtolower($receiptNumber)]))
            ->assertOk()->assertJsonPath('0.id', $line);
        $this->postJson(route('register.stock.store'), [
            ...$source, 'reference' => $receiptNumber, 'token' => (string) Str::uuid(), 'notes' => 'Returned to stock',
            'lines' => [['id' => $line, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('amount', 20000);
        $this->getJson(route('register.stock.source', $source))->assertOk()->assertJsonPath('0.remaining', 1);
        $this->getJson(route('register.history', ['kind' => 'transactions', 'q' => $receiptNumber]))
            ->assertOk()->assertJsonCount(2, 'rows')
            ->assertJsonPath('rows.0.original_reference', $receiptNumber)
            ->assertJsonPath('rows.1.reference', $receiptNumber);
        $this->getJson(route('register.history', ['kind' => 'sales']))
            ->assertOk()->assertJsonPath('rows.0.can_return', true)
            ->assertJsonPath('rows.0.return_status', 'partial');
        $this->assertSame(7, $item->refresh()->details['stock']);
    }

    public function test_register_follows_a_quotation_into_searchable_qris_sale(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $item = $this->item();
        $customer = Customer::create(['name' => 'Ayu Rahma']);
        $order = [
            'mode' => 'retail', 'expected_total' => 25000, 'customer_id' => $customer->id,
            'lines' => [['item' => $item->id, 'quantity' => 1]],
        ];
        $this->postJson(route('register.quote'), [...$order, 'token' => (string) Str::uuid()])->assertOk();
        $quote = PosRecord::where('kind', 'quotations')->sole();
        $this->getJson(route('register.quotation.cart', $quote))->assertOk()->assertJsonPath('lines.0.item', $item->id);
        $sale = [...$order, 'quotation_id' => $quote->id, 'payment' => 'qris', 'qris_reference' => 'QR-123', 'external_confirmed' => true];
        $receipt = $this->postJson(route('register.checkout'), [...$sale, 'token' => (string) Str::uuid()])->assertOk();
        $this->get($receipt->json('receipt'))->assertOk()->assertSee('QR-123');
        $this->assertSame('converted', $quote->refresh()->status);
        $this->postJson(route('register.checkout'), [...$sale, 'token' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('quotation_id');
        $transaction = $this->getJson(route('register.history', ['kind' => 'sales', 'q' => 'Ayu', 'date' => $quote->occurred_on]))
            ->assertOk()->assertJsonPath('rows.0.customer', 'Ayu Rahma')->json('rows.0.transaction');
        $this->get($transaction)->assertOk()->assertSee('Ayu Rahma')->assertSee('QR-123')
            ->assertSee('Open receipt')->assertSee('Print receipt')->assertDontSee('Complete sale');
        $fragment = $this->getJson($transaction)->assertOk()->json('html');
        $this->assertStringContainsString('Open receipt', $fragment);
        $this->assertStringContainsString('Print receipt', $fragment);
        $this->assertStringNotContainsString('<!doctype html>', $fragment);
        $this->actingAs(User::factory()->create())->get($transaction)->assertNotFound();
        $this->getJson($transaction)->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson(route('register.history', ['kind' => 'sales']))
            ->assertOk()->assertJsonCount(0, 'rows');
    }

    public function test_cashier_shift_reconciles_an_exchange_and_cash_movements(): void
    {
        $this->actingAs(User::factory()->create());
        $item = $this->item();
        $shift = fn (string $action, int $amount, ?string $note = null) => $this->postJson(route('register.shift.store'), [
            'action' => $action, 'amount' => $amount, 'note' => $note, 'token' => (string) Str::uuid(),
        ])->assertOk();
        $shift('open', 100000)->assertJsonPath('open.expected', 100000);
        $shift('cash-in', 10000, 'Float');
        $shift('cash-out', 5000, 'Deposit');
        $this->postJson(route('register.checkout'), [
            'token' => (string) Str::uuid(), 'mode' => 'retail', 'payment' => 'cash',
            'cash_received' => 30000, 'expected_total' => 25000,
            'lines' => [['item' => $item->id, 'quantity' => 1]],
        ])->assertOk();
        $sale = PosRecord::where('kind', 'sales')->sole();
        $source = ['reference' => $sale->reference];
        $line = $this->getJson(route('register.returns.source', $source))->assertOk()->json('0.id');
        $exchange = [
            ...$source, 'token' => (string) Str::uuid(), 'notes' => 'Exchange',
            'lines' => [['id' => $line, 'quantity' => 1]],
            'replacement' => [['item' => $item->id, 'quantity' => 2]],
            'replacement_total' => 50000, 'cash_difference' => 25000,
        ];
        $this->postJson(route('register.returns.store'), $exchange)->assertOk()->assertJsonPath('exchange_difference', 25000);
        $this->postJson(route('register.returns.store'), $exchange)->assertOk()->assertJsonPath('exchange_difference', 25000);
        $this->assertSame(6, $item->refresh()->details['stock']);
        $shift('close', 154000)->assertJsonPath('last_closed.expected', 155000)
            ->assertJsonPath('last_closed.difference', -1000);
    }

    public function test_verified_return_credits_invoice_before_refunding_cash(): void
    {
        $this->actingAs(User::factory()->create());
        $item = $this->item();
        $customer = Customer::create(['name' => 'Ayu']);
        $this->postJson(route('register.checkout'), [
            'token' => (string) Str::uuid(), 'mode' => 'retail', 'payment' => 'cash-invoice',
            'cash_received' => 10000, 'expected_total' => 25000, 'customer_id' => $customer->id,
            'invoice_due_on' => now(config('inventory.timezone'))->addDay()->toDateString(),
            'lines' => [['item' => $item->id, 'quantity' => 1]],
        ])->assertOk();
        $sale = PosRecord::where('kind', 'sales')->sole();
        $source = ['reference' => $sale->reference];
        $summary = [...$source, 'summary' => 1];
        $line = $this->getJson(route('register.returns.source', $summary))->assertOk()
            ->assertJsonPath('customer', 'Ayu')->assertJsonPath('amount', 25000)
            ->assertJsonPath('previously_returned', 0)->assertJsonPath('invoice_balance', 15000)
            ->assertJsonPath('items.0.remaining', 1)->assertJsonPath('items.0.price', 25000)->json('items.0.id');
        $postedReturn = $this->postJson(route('register.returns.store'), [
            ...$source, 'token' => (string) Str::uuid(), 'notes' => 'Returned',
            'lines' => [['id' => $line, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('invoice_credit', 15000)->assertJsonPath('refunds.cash', 10000);
        $returnReceipt = $postedReturn->json('return_receipt');
        $this->get($returnReceipt.'?print=1')->assertOk()->assertSee('data-print-on-load')
            ->assertSee('Return receipt')->assertSee($sale->reference)->assertSee('Cash refund')->assertSee('Invoice credit');
        $fragment = $this->getJson($returnReceipt)->assertOk()->json('html');
        $this->assertStringContainsString($postedReturn->json('reference'), $fragment);
        $this->assertStringNotContainsString('<!doctype html>', $fragment);
        $invoice = PosRecord::where('kind', 'customer-invoices')->sole();
        $this->getJson(route('register.returns.source', $summary))->assertOk()
            ->assertJsonPath('previously_returned', 1)->assertJsonCount(0, 'items');
        $returnUrl = $this->getJson(route('register.history', ['kind' => 'returns', 'q' => $sale->reference]))
            ->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.original_reference', $sale->reference)
            ->assertJsonPath('rows.0.refund_amount', 10000)->json('rows.0.transaction');
        $returned = PosRecord::where('kind', 'customer-return')->sole();
        $this->getJson(route('register.history', ['kind' => 'sales']))
            ->assertOk()->assertJsonPath('rows.0.can_return', false)
            ->assertJsonPath('rows.0.return_status', 'returned')
            ->assertJsonPath('rows.0.return_references.0', $returned->reference);
        $returnDetails = $this->getJson($returnUrl)->assertOk()->json('html');
        $this->assertStringContainsString('Returned items', $returnDetails);
        $this->assertStringContainsString('Invoice credit', $returnDetails);
        $this->getJson(route('register.history', ['kind' => 'all']))->assertOk()->assertJsonCount(2, 'rows');
        $this->getJson(route('register.history', ['kind' => 'all', 'types' => ['customer-return', 'quotations']]))
            ->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.kind', 'customer-return');
        $preview = $this->getJson(route('register.receipt', $sale))->assertOk()->json('html');
        $this->assertStringContainsString('Returns and exchanges', $preview);
        $this->assertStringNotContainsString('<!doctype html>', $preview);
        $this->assertSame(0, $invoice->balance);
        $this->assertDatabaseHas('pos_postings', ['pos_record_id' => $invoice->id, 'action' => 'return-credit', 'value' => 15000]);
        $this->actingAs(User::factory()->create())->getJson($returnReceipt)->assertNotFound();
    }

    public function test_retail_register_searches_catalog_and_records_cash_once(): void
    {
        $cashier = User::factory()->create();
        $this->withoutVite()->actingAs($cashier);
        $category = InventoryRecord::create(['kind' => 'categories', 'name' => 'Drinks', 'details' => []]);
        $item = $this->item();
        $item->targets()->attach($category, ['role' => 'category']);
        $customer = Customer::create(['name' => 'Ayu', 'phone' => '08123456789']);

        $this->get('/')->assertOk()->assertSee('Register')->assertSee('Retail')->assertSee('Café');
        $this->getJson(route('register.products', ['q' => 'CF123', 'category' => $category->id]))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $item->id)->assertJsonPath('0.category', 'Drinks')->assertJsonPath('0.modifiers', []);
        $this->getJson(route('register.customers', ['q' => '08123']))->assertExactJson([['id' => $customer->id, 'name' => 'Ayu']]);

        $sale = [
            'token' => (string) Str::uuid(), 'mode' => 'retail', 'expected_total' => 25000,
            'payment' => 'cash', 'cash_received' => 30000, 'customer_id' => $customer->id,
            'notes' => 'Pack separately', 'receipt_note' => true,
            'lines' => [['item' => $item->id, 'quantity' => 1]],
        ];

        $this->postJson(route('register.checkout'), array_replace($sale, ['cash_received' => 20000]))
            ->assertUnprocessable()->assertJsonValidationErrors('cash_received');
        $this->postJson(route('register.checkout'), array_replace($sale, ['expected_total' => 10000]))
            ->assertUnprocessable()->assertJsonValidationErrors('expected_total');
        $this->assertSame(8, (int) $item->refresh()->details['stock']);

        $completed = $this->postJson(route('register.checkout'), $sale)
            ->assertOk()->assertJsonPath('change', 5000)->assertJsonPath('kitchen', null);
        $this->postJson(route('register.checkout'), $sale)->assertExactJson($completed->json());
        $this->assertSame(7, (int) $item->refresh()->details['stock']);
        $this->assertSame(1, PosRecord::where('kind', 'sales')->count());

        $this->get($completed->json('receipt'))->assertOk()->assertSee('Rp 5.000')->assertSee('Pack separately');
        $this->actingAs(User::factory()->create())->get($completed->json('receipt'))->assertNotFound();
    }

    public function test_cafe_holds_print_tickets_and_post_separate_options_for_one_product(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->put(route('admin.store-config.update'), [
                'store_name' => 'ASDIG POS', 'default_payment' => 'cash', 'low_stock_at' => 5,
                'cafe_tables' => "B4\r\nPatio",
            ])->assertSessionHasNoErrors();
        $cashier = User::factory()->create();
        $this->withoutVite()->actingAs($cashier);
        $this->get('/')->assertOk()->assertSee('value="B4"', false)->assertSee('value="Patio"', false);
        $item = $this->item();
        $option = InventoryRecord::create(['kind' => 'modifiers', 'name' => 'Extra shot', 'details' => ['additional_price' => 4000]]);
        $item->targets()->attach($option, ['role' => 'modifiers']);

        $order = [
            'mode' => 'cafe', 'service' => 'dine-in', 'table' => 'B4', 'notes' => 'One decaf',
            'token' => (string) Str::uuid(),
            'lines' => [
                ['item' => $item->id, 'quantity' => 1, 'modifiers' => [$option->id]],
                ['item' => $item->id, 'quantity' => 1, 'modifiers' => []],
            ],
        ];
        $this->postJson(route('register.hold'), array_replace($order, ['table' => '']))
            ->assertUnprocessable()->assertJsonValidationErrors('table');
        $this->postJson(route('register.hold'), array_replace($order, ['table' => 'Unknown']))
            ->assertUnprocessable()->assertJsonValidationErrors('table');
        $held = $this->postJson(route('register.hold'), $order)->assertOk();
        $this->postJson(route('register.hold'), $order)->assertExactJson($held->json());
        $holdId = $held->json('id');
        $this->get($held->json('kitchen'))->assertOk()->assertSee('Table B4')->assertSee('Extra shot')->assertDontSee('Rp 25.000');
        $this->getJson(route('register.resume', $holdId))->assertOk()->assertJsonPath('mode', 'cafe')->assertJsonPath('table', 'B4');
        $this->assertSame(8, (int) $item->refresh()->details['stock']);

        $checkout = [
            ...$order, 'token' => (string) Str::uuid(), 'hold_id' => $holdId,
            'payment' => 'qris', 'expected_total' => 54000,
        ];
        $this->actingAs(User::factory()->create())->getJson(route('register.resume', $holdId))->assertNotFound();
        $this->postJson(route('register.checkout'), [...$checkout, 'external_confirmed' => true])->assertNotFound();
        $this->actingAs($cashier)->postJson(route('register.checkout'), $checkout)
            ->assertUnprocessable()->assertJsonValidationErrors('external_confirmed');
        $paid = $this->postJson(route('register.checkout'), [...$checkout, 'external_confirmed' => true])->assertOk()->assertJsonPath('total', 54000);

        $record = PosRecord::where('kind', 'sales')->sole();
        $this->assertCount(2, $record->lines);
        $this->assertSame(6, (int) $item->refresh()->details['stock']);
        $this->getJson(route('register.held'))->assertExactJson([]);
        $this->get($paid->json('receipt'))->assertOk()->assertSee('Extra shot')->assertDontSee('One decaf');
        $this->get($paid->json('kitchen'))->assertOk()->assertSee('One decaf')->assertDontSee('Rp 54.000');
    }

    public function test_pay_before_leaving_opens_a_shared_table_before_payment(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->put(route('admin.store-config.update'), [
                'store_name' => 'ASDIG POS', 'default_payment' => 'cash', 'low_stock_at' => 5, 'cafe_tables' => 'T1',
            ])->assertSessionHasNoErrors();
        $item = $this->item();
        $this->withoutVite()->actingAs(User::factory()->create());
        $order = [
            'mode' => 'cafe', 'service' => 'dine-in', 'table' => 'T1', 'timing' => 'before-leaving', 'order_name' => 'Birthday group',
            'token' => (string) Str::uuid(), 'lines' => [['item' => $item->id, 'quantity' => 1]],
        ];
        $payment = ['payment' => 'cash', 'cash_received' => 25000, 'expected_total' => 25000];
        $this->postJson(route('register.checkout'), [...$order, ...$payment])
            ->assertUnprocessable()->assertJsonValidationErrors('hold_id');
        $sent = $this->postJson(route('register.hold'), $order)->assertOk()->assertJsonPath('open', true);
        $id = $sent->json('id');
        $this->getJson(route('register.held'))->assertJsonPath('0.id', $id)
            ->assertJsonPath('0.order_name', 'Birthday group')->assertJsonStructure([['saved_at']]);
        $this->get($sent->json('kitchen'))->assertOk()->assertSee('Table T1');
        $this->postJson(route('register.hold'), $order)->assertExactJson($sent->json());
        $this->assertSame(8, (int) $item->refresh()->details['stock']);

        $this->actingAs(User::factory()->create())->getJson(route('register.resume', $id))
            ->assertOk()->assertJsonPath('open', true)->assertJsonPath('timing', 'before-leaving');
        $this->postJson(route('register.hold'), [...$order, 'token' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('table');
        $this->postJson(route('register.checkout'), [
            ...$order, ...$payment, 'token' => (string) Str::uuid(), 'hold_id' => $id,
            'lines' => [['item' => $item->id, 'quantity' => 2]], 'cash_received' => 50000, 'expected_total' => 50000,
        ])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->postJson(route('register.checkout'), [
            ...$order, ...$payment, 'token' => (string) Str::uuid(), 'hold_id' => $id,
        ])->assertOk();
        $this->assertSame(7, (int) $item->refresh()->details['stock']);
        $this->postJson(route('register.hold'), [...$order, 'token' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('open', true);
    }

    public function test_shared_seating_keeps_bills_and_capacity_separate(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->put(route('admin.store-config.update'), [
                'store_name' => 'ASDIG POS', 'default_payment' => 'cash', 'low_stock_at' => 5,
                'cafe_tables' => "1\n2", 'cafe_shared_tables' => '1=6',
            ])->assertSessionHasNoErrors();
        $item = $this->item();
        $this->withoutVite()->actingAs(User::factory()->create());
        $this->get('/')->assertOk()->assertSee('data-seats="6"', false);

        $order = [
            'mode' => 'cafe', 'service' => 'dine-in', 'table' => '1', 'timing' => 'before-leaving',
            'token' => (string) Str::uuid(), 'guests' => 2, 'lines' => [['item' => $item->id, 'quantity' => 1]],
        ];
        $first = $this->postJson(route('register.hold'), $order)->assertOk();
        $this->get($first->json('kitchen'))->assertOk()->assertSee('Table 1A');

        $second = [...$order, 'token' => (string) Str::uuid(), 'guests' => 3];
        $this->actingAs(User::factory()->create())->postJson(route('register.hold'), $second)
            ->assertUnprocessable()->assertJsonValidationErrors('table');
        $second['new_group'] = true;
        $sent = $this->postJson(route('register.hold'), $second)->assertOk();
        $this->postJson(route('register.hold'), $second)->assertExactJson($sent->json());
        $this->get($sent->json('kitchen'))->assertOk()->assertSee('Table 1B');

        $this->postJson(route('register.hold'), [...$second, 'token' => (string) Str::uuid(), 'guests' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('guests');
        $this->postJson(route('register.hold'), [...$second, 'hold_id' => $sent->json('id'), 'guests' => 4])
            ->assertOk()->assertJsonPath('id', $sent->json('id'));
        $this->getJson(route('register.held'))->assertJsonFragment(['title' => 'Table 1B', 'guests' => 4]);

        $paid = $this->postJson(route('register.checkout'), [
            ...$order, 'hold_id' => $first->json('id'), 'token' => (string) Str::uuid(),
            'payment' => 'cash', 'cash_received' => 25000, 'expected_total' => 25000,
        ])->assertOk();
        $this->get($paid->json('receipt'))->assertOk()->assertSee('Table 1A');
        $this->getJson(route('register.held'))->assertJsonCount(1)->assertJsonPath('0.title', 'Table 1B');
        $this->postJson(route('register.hold'), [...$second, 'token' => (string) Str::uuid(), 'guests' => 2])
            ->assertOk();
    }

    public function test_demo_catalog_is_idempotent_and_register_modes_filter_demo_items(): void
    {
        $this->seed(PosDemoSeeder::class);
        $this->seed(PosDemoSeeder::class);
        $this->withoutVite()->actingAs(User::factory()->create());

        $this->getJson(route('register.products', ['mode' => 'retail']))->assertOk()->assertJsonCount(25);
        $this->getJson(route('register.products', ['mode' => 'cafe']))->assertOk()->assertJsonCount(9)
            ->assertJsonFragment(['name' => 'Nasi Goreng Telur', 'menu_photo' => 0]);
        $this->get('/')->assertOk()->assertSee('value="1"', false)->assertSee('value="6"', false);
    }

    public function test_fixed_register_display_settings_hide_cashier_options(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->put(route('admin.store-config.update'), [
                'store_name' => 'ASDIG POS', 'default_payment' => 'cash', 'low_stock_at' => 5,
                'register_mode' => 'cafe', 'register_product_view' => 'grid', 'register_categories' => 'hide',
                'register_retail_layout' => '1', 'register_cafe_layout' => '2',
            ])->assertSessionHasNoErrors();

        $this->withoutVite()->actingAs(User::factory()->create())->get('/')
            ->assertOk()->assertSee('data-mode-setting="cafe"', false)
            ->assertSee('data-view-setting="grid"', false)
            ->assertSee('data-category-setting="hide"', false)
            ->assertSee('data-retail-layout="1"', false)
            ->assertSee('data-cafe-layout="2"', false)
            ->assertSee('Use store default')
            ->assertDontSee('data-register-mode="retail"', false)
            ->assertDontSee('data-register-view="list"', false)
            ->assertDontSee('data-register-category-toggle', false);
    }

    public function test_store_can_select_order_table_layout(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->put(route('admin.store-config.update'), [
                'store_name' => 'ASDIG POS', 'default_payment' => 'cash', 'low_stock_at' => 5,
                'register_layout' => 'order', 'register_catalog_display' => 'popup', 'register_category_position' => 'left',
            ])->assertSessionHasNoErrors();

        $this->withoutVite()->actingAs(User::factory()->create())->get('/')
            ->assertOk()->assertSee('data-register-layout="order"', false)->assertSee('data-catalog-display="popup"', false)
            ->assertSee('data-category-position="left"', false)->assertSee('Category position')
            ->assertSeeInOrder(['Ordered items</h2>', 'Unit price', 'data-register-lines', 'Order summary</h2>', 'data-register-item-count'], false);
    }

    public function test_held_order_uses_selected_customer_name_and_keeps_manual_override(): void
    {
        $this->actingAs(User::factory()->create());
        $customer = Customer::create(['name' => 'Ayu']);
        $order = [
            'mode' => 'retail', 'customer_id' => $customer->id,
            'token' => (string) Str::uuid(), 'lines' => [['item' => $this->item()->id, 'quantity' => 1]],
        ];

        $id = $this->postJson(route('register.hold'), $order)->assertOk()->json('id');
        $this->getJson(route('register.resume', $id))->assertJsonPath('order_name', 'Ayu');
        $this->postJson(route('register.hold'), [...$order, 'hold_id' => $id, 'order_name' => 'Pickup counter'])->assertOk();
        $this->getJson(route('register.held'))->assertJsonPath('0.order_name', 'Pickup counter');
    }

    public function test_line_discount_survives_hold_and_is_applied_at_checkout(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $item = $this->item();
        $cart = [
            'mode' => 'retail', 'token' => (string) Str::uuid(),
            'lines' => [['item' => $item->id, 'quantity' => 2, 'discount' => 10]],
        ];
        $id = $this->postJson(route('register.hold'), $cart)->assertOk()->json('id');
        $this->getJson(route('register.resume', $id))->assertJsonPath('lines.0.discount', 10);

        $payment = [...$cart, 'token' => (string) Str::uuid(), 'hold_id' => $id,
            'payment' => 'cash', 'cash_received' => 50000, 'expected_total' => 45000];
        $this->postJson(route('register.checkout'), [...$payment,
            'lines' => [['item' => $item->id, 'quantity' => 2, 'discount' => 101]],
        ])->assertUnprocessable()->assertJsonValidationErrors('lines.0.discount');

        $sale = $this->postJson(route('register.checkout'), $payment)->assertOk()->assertJsonPath('change', 5000);
        $this->get($sale->json('receipt'))->assertOk()->assertSee('10% discount')->assertSeeText('Rp 45.000');
    }

    public function test_fixed_discount_is_applied_per_unit(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $item = $this->item();
        $sale = [
            'mode' => 'retail', 'token' => (string) Str::uuid(),
            'payment' => 'cash', 'cash_received' => 50000, 'expected_total' => 47500,
            'lines' => [['item' => $item->id, 'quantity' => 2, 'discount_amount' => 1250]],
        ];
        $completed = $this->postJson(route('register.checkout'), $sale)->assertOk()->assertJsonPath('change', 2500);
        $this->get($completed->json('receipt'))->assertOk()->assertSee('Rp 1.250 per unit discount')->assertSeeText('Rp 47.500');
    }

    public function test_tax_inherits_category_and_product_can_override_it(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create());
        $item = $this->item();
        $category = InventoryRecord::create(['kind' => 'categories', 'name' => 'Taxable drinks', 'details' => ['tax_rate' => '10.00']]);
        $item->targets()->attach($category, ['role' => 'category']);
        $this->getJson(route('register.products'))->assertJsonPath('0.tax_basis_points', 1000);

        $cart = [
            'mode' => 'retail', 'token' => (string) Str::uuid(), 'payment' => 'cash',
            'cash_received' => 50000, 'expected_total' => 49500,
            'lines' => [['item' => $item->id, 'quantity' => 2, 'discount' => 10]],
        ];
        $paid = $this->postJson(route('register.checkout'), $cart)->assertOk()->assertJsonPath('change', 500);
        $this->get($paid->json('receipt'))->assertOk()->assertSeeText('Rp 4.500')->assertSeeText('Rp 49.500');

        $item->update(['details' => [...$item->details, 'tax_rate' => 0]]);
        $this->getJson(route('register.products'))->assertJsonPath('0.tax_basis_points', 0);

        $this->actingAs(User::factory()->create(['is_admin' => true]))->put(route('admin.store-config.update'), [
            'store_name' => 'ASDIG POS', 'default_payment' => 'cash', 'low_stock_at' => 5, 'tax_price_mode' => 'inclusive',
        ])->assertSessionHasNoErrors();
        $item->update(['details' => [...$item->details, 'tax_rate' => '20.00']]);
        $this->getJson(route('register.products'))->assertJsonPath('0.tax_basis_points', 2000);
        $paid = $this->postJson(route('register.checkout'), [...$cart, 'token' => (string) Str::uuid(), 'expected_total' => 45000])
            ->assertOk()->assertJsonPath('change', 5000);
        $this->get($paid->json('receipt'))->assertOk()->assertSee('Tax included')->assertSeeText('Rp 7.500');
    }

    private function item(): InventoryRecord
    {
        return InventoryRecord::create([
            'kind' => 'items', 'name' => 'Coffee', 'code' => 'CF123', 'price' => 25000, 'details' => ['stock' => 8],
        ]);
    }
}
