<?php

namespace Tests\Feature;

use App\Jobs\GeocodeInstallation;
use App\Models\MaintenancePlan;
use App\Models\Person;
use App\Models\Product;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class QuoteCompositionTest extends TestCase
{
    use RefreshDatabase;

    public function test_three_decimal_prices_and_vat_inclusive_line_totals_survive_saving_and_revising(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $customer = Person::forceCreate(['owner_user_id' => $commercial->id, 'category' => 'customer', 'first_name' => 'Cliente precisión']);
        $payload = [
            'person_id' => $customer->id,
            'issue_date' => today()->toDateString(),
            'lines' => [
                ['description' => 'Precio preciso', 'quantity' => 100, 'unit_price' => '0.333', 'discount_percent' => 0, 'tax_percent' => 21],
                ['description' => 'Total exacto', 'quantity' => 3, 'unit_price' => 0, 'total_with_tax' => '100.00', 'discount_percent' => 10, 'tax_percent' => 21],
            ],
        ];
        $this->actingAs($commercial)->post(route('quotes.store'), $payload)->assertRedirect();
        $quote = Quote::with('lines')->firstOrFail();
        $this->assertSame('0.333', $quote->lines[0]->unit_price);
        $this->assertSame('33.30', $quote->lines[0]->subtotal);
        $this->assertSame('100.00', $quote->lines[1]->total_with_tax);
        $this->assertSame('100.00', $quote->lines[1]->total);
        $this->assertSame('82.64', number_format((float) $quote->lines[1]->subtotal - (float) $quote->lines[1]->discount_amount, 2, '.', ''));
        $this->assertSame('140.29', $quote->amount);

        $payload['change_note'] = 'Comprobar que el importe exacto se conserva';
        $payload['lines'] = $quote->lines->map(fn ($line) => $line->only(['description', 'quantity', 'unit_price', 'total_with_tax', 'discount_percent', 'tax_percent']))->all();
        $this->actingAs($commercial)->put("/quotes/{$quote->id}", $payload)->assertRedirect();
        $this->assertSame('140.29', $quote->fresh()->amount);
        $this->assertSame('100.00', $quote->fresh()->lines[1]->total_with_tax);
    }

    public function test_positive_vat_inclusive_total_rejects_a_full_discount(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $customer = Person::forceCreate(['owner_user_id' => $commercial->id, 'category' => 'customer', 'first_name' => 'Cliente descuento']);
        $this->actingAs($commercial)->post(route('quotes.store'), [
            'person_id' => $customer->id,
            'issue_date' => today()->toDateString(),
            'lines' => [['description' => 'Total incompatible', 'quantity' => 1, 'unit_price' => 1, 'total_with_tax' => 100, 'discount_percent' => 100, 'tax_percent' => 21]],
        ])->assertSessionHasErrors('lines.0.total_with_tax');
        $this->assertDatabaseCount('quotes', 0);
    }

    public function test_custom_quote_line_components_can_be_nested_up_to_level_five(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $customer = Person::forceCreate(['owner_user_id' => $commercial->id, 'category' => 'customer', 'first_name' => 'Cliente jerarquía', 'payment_terms_days' => 45]);
        $components = collect(range(2, 5))->map(fn (int $level): array => [
            'client_key' => "level-{$level}",
            'parent_client_key' => $level === 2 ? null : 'level-'.($level - 1),
            'kind' => 'other',
            'fulfillment_kind' => 'none',
            'visibility' => 'detailed',
            'description' => "Componente nivel {$level}",
            'quantity' => 2,
            'planned_unit_cost' => 1,
        ])->all();

        $this->actingAs($commercial)->post(route('quotes.store'), [
            'person_id' => $customer->id,
            'issue_date' => today()->toDateString(),
            'lines' => [[
                'description' => 'Partida personalizada nivel 1',
                'quantity' => 3,
                'unit_price' => 100,
                'discount_percent' => 0,
                'tax_percent' => 0,
                'components' => $components,
            ]],
        ])->assertRedirect();

        $quote = Quote::with('lines')->firstOrFail();
        $this->assertSame('300.00', $quote->amount);
        $this->assertSame(45, $quote->acceptance_payment_due_days);
        $this->assertSame([2, 3, 4, 5], $quote->lines->first()->components->pluck('depth')->all());
        $this->assertSame('210.00', $quote->expected_margin_amount);

        foreach ($quote->lines->first()->components->skip(1)->values() as $index => $component) {
            $this->assertSame($quote->lines->first()->components[$index]->id, $component->parent_component_id);
        }
    }

    public function test_custom_quote_line_components_cannot_exceed_level_five(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $customer = Person::forceCreate(['owner_user_id' => $commercial->id, 'category' => 'customer', 'first_name' => 'Cliente límite']);
        $components = collect(range(2, 6))->map(fn (int $level): array => [
            'client_key' => "level-{$level}",
            'parent_client_key' => $level === 2 ? null : 'level-'.($level - 1),
            'kind' => 'other',
            'fulfillment_kind' => 'none',
            'visibility' => 'detailed',
            'description' => "Componente nivel {$level}",
            'quantity' => 1,
            'planned_unit_cost' => 0,
        ])->all();

        $this->actingAs($commercial)->post(route('quotes.store'), [
            'person_id' => $customer->id,
            'issue_date' => today()->toDateString(),
            'lines' => [[
                'description' => 'Partida personalizada nivel 1',
                'quantity' => 1,
                'unit_price' => 10,
                'discount_percent' => 0,
                'tax_percent' => 0,
                'components' => $components,
            ]],
        ])->assertSessionHasErrors('lines.0.components.4.parent_client_key');

        $this->assertDatabaseCount('quotes', 0);
    }

    public function test_commercial_part_keeps_its_price_and_components_drive_project_operations(): void
    {
        Bus::fake([GeocodeInstallation::class]);
        $commercial = User::factory()->create(['role' => 'commercial']);
        $customer = Person::forceCreate(['owner_user_id' => $commercial->id, 'category' => 'customer', 'first_name' => 'Cliente composición']);
        $unit = Unit::where('code', 'unit')->firstOrFail();
        $tax = TaxRate::where('is_default', true)->firstOrFail();
        $panel = Product::create([
            'type' => 'product',
            'sku' => 'PANEL-COMP',
            'name' => 'Panel 500 W',
            'unit_id' => $unit->id,
            'tax_rate_id' => $tax->id,
            'sale_price' => 200,
            'cost_price' => 10,
            'track_stock' => true,
            'track_serials' => true,
            'is_active' => true,
        ]);

        $this->actingAs($commercial)->post(route('quotes.store'), [
            'person_id' => $customer->id,
            'issue_date' => today()->toDateString(),
            'valid_until' => today()->addMonth()->toDateString(),
            'lines' => [[
                'description' => 'Instalación fotovoltaica completa',
                'quantity' => 2,
                'unit_price' => 1000,
                'discount_percent' => 0,
                'tax_percent' => 21,
                'components' => [
                    [
                        'client_key' => 'custom-assembly',
                        'kind' => 'other',
                        'fulfillment_kind' => 'none',
                        'visibility' => 'summary',
                        'description' => 'Conjunto fotovoltaico personalizado',
                        'quantity' => 2,
                        'planned_unit_cost' => 0,
                    ],
                    [
                        'client_key' => 'panel',
                        'parent_client_key' => 'custom-assembly',
                        'product_id' => $panel->id,
                        'unit_id' => $unit->id,
                        'kind' => 'material',
                        'fulfillment_kind' => 'stock',
                        'visibility' => 'detailed',
                        'description' => 'Panel fotovoltaico 500 W',
                        'quantity' => 4,
                        'planned_unit_cost' => 1,
                    ],
                    [
                        'kind' => 'document',
                        'fulfillment_kind' => 'activity',
                        'visibility' => 'summary',
                        'description' => 'Legalización ante Industria',
                        'quantity' => 1,
                        'planned_unit_cost' => 50,
                    ],
                    [
                        'kind' => 'service',
                        'fulfillment_kind' => 'recurring',
                        'visibility' => 'detailed',
                        'description' => 'Mantenimiento preventivo anual',
                        'quantity' => 1,
                        'planned_unit_cost' => 50,
                        'interval_months' => 12,
                    ],
                ],
            ]],
        ])->assertRedirect();

        $quote = Quote::with('lines.components')->firstOrFail();
        $this->assertSame('2420.00', $quote->amount);
        $this->assertSame('10.00', $quote->lines->first()->components->firstWhere('product_id', $panel->id)->planned_unit_cost);
        $this->assertSame(2, $quote->lines->first()->components->firstWhere('description', 'Conjunto fotovoltaico personalizado')->depth);
        $this->assertSame(3, $quote->lines->first()->components->firstWhere('product_id', $panel->id)->depth);
        $this->assertCount(4, $quote->versions()->firstOrFail()->lines[0]['components']);
        $this->get(route('quotes.pdf', $quote))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->patch(route('quotes.status.update', $quote), ['status' => 'accepted'])->assertRedirect();
        $this->post(route('quotes.project.store', $quote), [
            'service_type' => 'solar',
            'scheduled_at' => today()->addDay()->setTime(9, 0)->toDateTimeString(),
            'site_name' => 'Proyecto composición',
            'site_address_line_1' => 'Calle Solar',
            'site_city' => 'Madrid',
            'site_country' => 'Spain',
        ])->assertRedirect();

        $installation = $quote->fresh()->installation;
        $this->assertDatabaseHas('installation_material_requirements', [
            'installation_id' => $installation->id,
            'product_id' => $panel->id,
            'planned_quantity' => 16,
            'planned_unit_cost' => 10,
        ]);
        $this->assertDatabaseHas('crm_activities', [
            'installation_id' => $installation->id,
            'title' => 'Legalización ante Industria',
            'status' => 'pending',
        ]);
        $this->assertSame(12, MaintenancePlan::where('installation_id', $installation->id)->firstOrFail()->interval_months);

        $this->post(route('quotes.convert', $quote), ['type' => 'invoice'])->assertRedirect();
        $invoice = SalesDocument::where('quote_id', $quote->id)->where('type', 'invoice')->where('is_acceptance_invoice', false)->firstOrFail();
        $this->assertCount(1, $invoice->lines);
        $this->assertSame('1694.00', $invoice->amount);
        $this->assertSame(2420.0, (float) SalesDocument::where('quote_id', $quote->id)->where('type', 'invoice')->sum('amount'));
        $this->assertSame('Instalación fotovoltaica completa', $invoice->lines->first()->description);
    }

    public function test_unselected_options_are_included_in_the_approval_risk_check(): void
    {
        $commercial = User::factory()->create(['role' => 'commercial']);
        $customer = Person::forceCreate(['owner_user_id' => $commercial->id, 'category' => 'customer', 'first_name' => 'Cliente opciones']);

        $this->actingAs($commercial)->post(route('quotes.store'), [
            'person_id' => $customer->id,
            'issue_date' => today()->toDateString(),
            'lines' => [
                [
                    'description' => 'Instalación base',
                    'quantity' => 1,
                    'unit_price' => 1000,
                    'discount_percent' => 0,
                    'tax_percent' => 21,
                    'selection_mode' => 'included',
                    'is_selected' => true,
                ],
                [
                    'description' => 'Opción con descuento excepcional',
                    'quantity' => 1,
                    'unit_price' => 500,
                    'discount_percent' => 20,
                    'tax_percent' => 21,
                    'selection_mode' => 'optional',
                    'is_selected' => false,
                ],
            ],
        ])->assertRedirect();

        $quote = Quote::firstOrFail();
        $this->assertSame('1000.00', $quote->subtotal);
        $this->assertSame('pending', $quote->approval_status);
    }
}
