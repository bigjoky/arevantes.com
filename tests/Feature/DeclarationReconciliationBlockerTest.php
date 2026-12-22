<?php

namespace Tests\Feature;

use App\Models\CompanyCensusVersion;
use App\Models\CompanyProfile;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Tax\CompanyCensus;
use App\Services\Tax\Filing\DeclarationProposal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Uses the real books and ledger: the other filing tests replace the 303 projection with a synthetic one. */
class DeclarationReconciliationBlockerTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(string $number, string $date, float $base): void
    {
        $vat = $base * 0.21;
        SalesDocument::create(['type' => 'invoice', 'number' => $number, 'status' => 'issued', 'issue_date' => $date, 'issued_at' => now(), 'locked_at' => now(),
            'subtotal' => $base, 'discount_amount' => 0, 'tax_amount' => $vat, 'amount' => $base + $vat, 'paid_amount' => 0, 'customer_snapshot' => ['country' => 'ES']])
            ->lines()->create(['position' => 1, 'description' => 'Installation', 'quantity' => 1, 'unit_price' => $base, 'subtotal' => $base,
                'discount_amount' => 0, 'tax_percent' => 21, 'tax_amount' => $vat, 'total' => $base + $vat]);
    }

    public function test_a_303_is_blocked_while_the_vat_books_do_not_match_accounting(): void
    {
        $this->travelTo(now()->setDate(2026, 4, 10));
        $admin = User::factory()->create(['role' => 'admin']);
        CompanyProfile::firstOrFail()->update(['tax_id' => 'B12345674', 'legal_name' => 'Synthetic Company, S.L.']);
        $company = CompanyProfile::firstOrFail();
        $census = app(CompanyCensus::class);
        CompanyCensusVersion::create(['company_profile_id' => $company->id, 'year' => 2026, 'status' => 'reviewed',
            'settings' => ['model303' => 'yes', 'vat_regime' => 'general', 'periodicity' => 'quarterly', 'territory' => 'common',
                'cash_accounting' => 'no', 'cash_recipient' => 'no', 'prorrata' => 'none', 'redeme' => 'no', 'sii' => 'no'],
            'company_snapshot' => $census->identity($company), 'company_fingerprint' => $census->fingerprint($company),
            'author_name' => 'Synthetic reviewer', 'source_reference' => 'Synthetic census', 'reason' => 'Synthetic census for tests']);
        $this->invoice('FAC-303-1', '2026-01-10', 1000);
        $this->invoice('FAC-303-2', '2026-02-10', 2000);

        // Issued but not posted: the books hold VAT that accounting does not.
        $this->assertSame(['books_do_not_match_accounting'], app(DeclarationProposal::class)->make('303', 2026, '1T')['blockers']);

        app(AccountingSynchronizer::class)->sync($admin->id);
        $proposal = app(DeclarationProposal::class)->make('303', 2026, '1T');
        $this->assertSame([], $proposal['blockers']);
        $this->assertContains('630.00', array_column($proposal['fields'], 'value'));
    }
}
