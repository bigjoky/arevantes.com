<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\CompanyProfile;
use App\Models\FiscalYear;
use App\Models\User;
use App\Services\Documents\DocumentNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FiscalSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_identity_and_document_series_are_protected_and_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('fiscal-settings.company.update'), [
            'legal_name' => 'Arevantes Energia SL', 'trade_name' => 'Arevantes', 'tax_id' => 'B12345678',
            'address' => 'Calle Energia 1', 'postal_code' => '14001', 'city' => 'Cordoba', 'province' => 'Cordoba',
            'country' => 'Spain', 'email' => 'finance@arevantes.com', 'iban' => 'ES9121000418450200051332',
        ])->assertRedirect();
        $this->assertSame('B12345678', CompanyProfile::firstOrFail()->tax_id);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => CompanyProfile::class, 'event' => 'updated']);

        $issued = app(DocumentNumber::class)->next('quote', now());
        $series = $issued['series']->fresh();
        $this->assertSame(2, $series->next_number);
        $this->patch(route('fiscal-settings.series.update', $series), ['name' => $series->name, 'prefix' => 'CHANGED', 'next_number' => 2, 'is_active' => true])->assertUnprocessable();
        $this->assertSame('PRE', $series->fresh()->prefix);
    }

    public function test_closed_fiscal_year_rejects_new_document_numbers(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('fiscal-settings.years.store'), ['year' => 2027])->assertRedirect();
        $year = FiscalYear::where('year', 2027)->firstOrFail();
        // 14 series de Arevantes + WEB y WEBS de la tienda.
        $this->assertCount(16, $year->series);
        $this->assertEqualsCanonicalizing(['WEB', 'WEBS'], $year->series->whereIn('document_type', ['web_invoice', 'web_simplified_invoice'])->pluck('prefix')->all());
        $this->post(route('fiscal-settings.years.close', $year))->assertSessionHasErrors('confirmation');
        $this->travelTo('2028-01-10');
        $this->post(route('fiscal-settings.years.close', $year), ['confirmation' => '2027'])->assertSessionHasErrors('year');
        foreach (range(1, 12) as $month) {
            AccountingPeriod::create(['fiscal_year_id' => $year->id, 'year' => 2027, 'month' => $month, 'status' => 'closed', 'closed_by' => $admin->id, 'closed_at' => now()]);
        }
        $this->post(route('fiscal-settings.years.close', $year), ['confirmation' => '2027'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('closed', $year->fresh()->status);

        $this->expectException(ValidationException::class);
        app(DocumentNumber::class)->next('invoice', '2027-03-01');
    }

    public function test_current_fiscal_year_cannot_be_closed_early_even_with_confirmation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $year = FiscalYear::where('year', now()->year)->firstOrFail();

        $this->actingAs($admin)
            ->post(route('fiscal-settings.years.close', $year), ['confirmation' => (string) $year->year])
            ->assertSessionHasErrors('year');

        $this->assertSame('open', $year->fresh()->status);
    }

    public function test_only_administrators_can_access_fiscal_configuration(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $this->actingAs($commercial)->get(route('fiscal-settings.index'))->assertForbidden();
    }
}
