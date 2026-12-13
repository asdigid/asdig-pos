<?php

namespace Tests\Feature;

use App\Models\PosRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BankStatementImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_matches_unique_exact_payments_and_retains_exceptions(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['is_admin' => true]));
        $exact = $this->batch('BANK-01', 10000);
        $difference = $this->batch('BANK-02', 10000);
        $this->batch('BANK-03', 10000);
        $this->batch('BANK-03', 10000);
        $contested = $this->batch('BANK-05', 15000);
        $csv = "\xEF\xBB\xBF\"payment_reference\",bank_date,amount\n"
            ."BANK-01,2026-12-01,10000\nBANK-02,2026-12-01,12000\n"
            ."BANK-03,2026-12-01,10000\nBANK-04,2026-12-01,10000\n"
            ."BANK-05,2026-12-01,15000\nBANK-05,2026-12-02,15000\n";

        $this->get(route('admin.invoices.suppliers.bank-template'))->assertDownload('bank-statement-template.csv');
        $this->upload($csv)->assertRedirect(route('admin.invoices.suppliers.reconciliation'))
            ->assertSessionHas('reconciliation_status', 'Imported 6. Matched 1. Needs review 5. Duplicates skipped 0.');
        $this->assertSame('matched', $exact->bankPaymentEntry()->firstOrFail()->status);
        $this->assertNull($difference->bankPaymentEntry()->first());
        $this->assertNull($contested->bankPaymentEntry()->first());
        $this->get(route('admin.invoices.suppliers.reconciliation'))->assertOk()
            ->assertSeeText('Amount difference for this payment reference.')
            ->assertSeeText('Multiple possible matches.')
            ->assertSeeText('No batch with this payment reference.');

        $this->upload($csv)->assertSessionHas('reconciliation_status', 'Imported 0. Matched 0. Needs review 0. Duplicates skipped 6.');
        $this->assertDatabaseHas('pos_records', [
            'kind' => 'supplier-bank-import', 'title' => 'statement.csv', 'user_id' => auth()->id(),
        ]);
        $this->get(route('admin.invoices.suppliers.reconciliation', [
            'bank_status' => 'difference', 'from' => '2026-12-01', 'to' => '2026-12-01',
        ]))->assertOk()->assertSeeText('Statement Import History')
            ->assertSeeText('Amount difference for this payment reference.')
            ->assertDontSeeText('Multiple possible matches.');
        $this->get(route('admin.invoices.suppliers.reconciliation', [
            'bank_status' => 'difference', 'from' => '2026-12-02',
        ]))->assertOk()->assertSeeText('No bank entries match this view.');
        $this->assertSame(1, $exact->postings()->where('action', 'bank-match')->count());
        $this->post(route('admin.invoices.suppliers.reconcile', $exact), ['action' => 'clear'])->assertSessionHasNoErrors();
        $this->assertSame('cleared', $exact->bankPaymentEntry()->firstOrFail()->status);
    }

    public function test_bad_csv_is_rejected_in_full_and_import_requires_permission(): void
    {
        $csv = "payment_reference,bank_date,amount\nBANK-01,2026-12-01,10000\nBANK-02,2026-02-30,-12000\n";
        $this->actingAs(User::factory()->create())->upload($csv)->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]))->upload($csv)->assertSessionHasErrors('statement');
        $this->assertDatabaseMissing('pos_records', ['kind' => 'supplier-bank-entry']);
        $this->assertDatabaseMissing('pos_records', ['kind' => 'supplier-bank-import']);
    }

    private function upload(string $csv): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('admin.invoices.suppliers.bank-import'), [
            'statement' => UploadedFile::fake()->createWithContent('statement.csv', $csv),
        ]);
    }

    private function batch(string $reference, int $amount): PosRecord
    {
        return PosRecord::create([
            'kind' => 'supplier-payment-batch', 'status' => 'posted', 'title' => 'Supplier payment batch',
            'occurred_on' => '2026-12-01', 'amount' => $amount, 'details' => ['payment_reference' => $reference],
        ]);
    }
}
