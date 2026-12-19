<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\PurchaseDocument;
use App\Models\PurchaseSetting;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Documents\DocumentFingerprint;
use App\Services\Documents\PurchaseOrderEditor;
use App\Support\CompanyBrand;
use App\Support\Documents\LineHierarchy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentLineHierarchyTest extends TestCase
{
    use RefreshDatabase;

    private function line(string $description, int $depth, float $price = 10): array
    {
        return ['description' => $description, 'depth' => $depth, 'quantity' => 1, 'unit_price' => $price, 'discount_percent' => 0, 'tax_percent' => 21];
    }

    /** @return array<int, array{0: string, 1: int, 2: ?string}> */
    private function structure($lines): array
    {
        $byId = $lines->keyBy('id');

        return $lines->sortBy('position')->values()->map(fn ($line) => [$line->description, (int) $line->depth, $line->parent_line_id ? $byId[$line->parent_line_id]->description : null])->all();
    }

    private function customer(): Person
    {
        return Person::create(['category' => 'customer', 'first_name' => 'Cliente de jerarquía']);
    }

    public function test_normalize_keeps_a_valid_tree_and_link_derives_parents(): void
    {
        $this->assertSame([1, 2, 3, 2, 1, 2, 1], array_column(LineHierarchy::normalize([
            ['depth' => 3], ['depth' => 2], ['depth' => 4], ['depth' => 2], ['depth' => null], ['depth' => 9], [],
        ]), 'depth'));
    }

    public function test_sales_document_lines_keep_their_order_and_level_without_changing_totals(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $customer = $this->customer();
        $payload = ['creation_key' => (string) Str::uuid(), 'type' => 'order', 'person_id' => $customer->id, 'issue_date' => today()->toDateString(), 'lines' => [
            $this->line('Instalación', 1, 100),
            $this->line('Paneles', 2, 50),
            $this->line('Inversor', 2, 30),
            $this->line('Cableado del inversor', 3, 5),
            $this->line('Mantenimiento', 1, 20),
        ]];

        $this->post(route('sales-documents.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();

        $document = SalesDocument::with('lines')->latest('id')->firstOrFail();
        $this->assertSame([
            ['Instalación', 1, null],
            ['Paneles', 2, 'Instalación'],
            ['Inversor', 2, 'Instalación'],
            ['Cableado del inversor', 3, 'Inversor'],
            ['Mantenimiento', 1, null],
        ], $this->structure($document->lines));
        $this->assertSame('205.00', $document->subtotal);
        $this->assertSame('248.05', $document->amount);

        $this->put(route('sales-documents.update', $document), [...$payload, 'lines' => [
            $this->line('Mantenimiento', 1, 20),
            $this->line('Instalación', 2, 100),
            $this->line('Cableado del inversor', 3, 5),
            $this->line('Paneles', 1, 50),
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $document->refresh()->load('lines');
        $this->assertSame([
            ['Mantenimiento', 1, null],
            ['Instalación', 2, 'Mantenimiento'],
            ['Cableado del inversor', 3, 'Instalación'],
            ['Paneles', 1, null],
        ], $this->structure($document->lines));
        $this->assertSame([1, 2, 3, 4], $document->lines->pluck('position')->map(fn ($position) => (int) $position)->all());
        $this->assertSame('175.00', $document->subtotal);
    }

    public function test_level_is_validated_and_orphan_levels_are_normalized(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $customer = $this->customer();
        $base = ['type' => 'order', 'person_id' => $customer->id, 'issue_date' => today()->toDateString()];

        $this->post(route('sales-documents.store'), [...$base, 'creation_key' => (string) Str::uuid(), 'lines' => [$this->line('Fuera de rango', 6)]])->assertSessionHasErrors('lines.0.depth');

        $this->post(route('sales-documents.store'), [...$base, 'creation_key' => (string) Str::uuid(), 'lines' => [$this->line('Primera', 3), $this->line('Segunda', 4)]])->assertSessionHasNoErrors();
        $this->assertSame([['Primera', 1, null], ['Segunda', 2, 'Primera']], $this->structure(SalesDocument::latest('id')->firstOrFail()->lines));
    }

    public function test_duplicates_keep_the_hierarchy_and_flat_documents_keep_their_fingerprint(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $customer = $this->customer();
        $this->post(route('sales-documents.store'), ['creation_key' => (string) Str::uuid(), 'type' => 'invoice', 'person_id' => $customer->id, 'issue_date' => today()->toDateString(), 'lines' => [$this->line('Capítulo', 1), $this->line('Partida', 2)]])->assertSessionHasNoErrors();
        $invoice = SalesDocument::latest('id')->firstOrFail();

        $this->post(route('sales-documents.duplicate', $invoice), ['creation_key' => (string) Str::uuid()])->assertRedirect();
        $copy = SalesDocument::latest('id')->firstOrFail();
        $this->assertNotSame($invoice->id, $copy->id);
        $this->assertSame([['Capítulo', 1, null], ['Partida', 2, 'Capítulo']], $this->structure($copy->lines));

        $fingerprints = app(DocumentFingerprint::class);
        $nested = $fingerprints->for($invoice->fresh());
        $invoice->lines()->update(['depth' => 1, 'parent_line_id' => null]);
        $flat = $fingerprints->for($invoice->fresh());
        $this->assertNotSame($nested['hash'], $flat['hash']);

        // Sin anidar, la huella coincide con la de antes de existir la jerarquía (nivel y padre nulos).
        $invoice = $invoice->fresh('lines');
        $legacy = hash('sha256', json_encode([
            'document' => $invoice->only(['id', 'number', 'issue_date', 'due_date', 'valid_until', 'subtotal', 'discount_amount', 'tax_amount', 'amount', 'customer_snapshot', 'notes']),
            'lines' => $invoice->lines->map(fn ($line) => [...$line->only(['parent_line_id', 'depth', 'position', 'selection_mode', 'option_group', 'is_selected', 'description', 'quantity', 'unit_price', 'discount_percent', 'tax_percent', 'subtotal', 'discount_amount', 'tax_amount', 'total']), 'parent_line_id' => null, 'depth' => null])->values()->all(),
        ], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
        $this->assertSame($legacy, $flat['hash']);
    }

    public function test_purchase_lines_keep_order_and_level_when_created_and_edited(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        PurchaseSetting::current()->update(['order_approval_threshold' => 10000]);
        $supplier = Supplier::create(['legal_name' => 'Proveedor jerarquía', 'is_active' => true]);
        $this->post(route('purchases.store'), ['type' => 'purchase_order', 'supplier_id' => $supplier->id, 'issue_date' => today()->toDateString(), 'lines' => [
            $this->line('Estructura', 1), $this->line('Perfiles', 2), $this->line('Tornillería', 1),
        ]])->assertSessionHasNoErrors();
        $order = PurchaseDocument::where('type', 'purchase_order')->latest('id')->firstOrFail();
        $this->assertSame([['Estructura', 1, null], ['Perfiles', 2, 'Estructura'], ['Tornillería', 1, null]], $this->structure($order->lines));
        $this->assertSame('30.00', $order->subtotal);

        $this->put(route('purchases.update', $order), ['type' => 'purchase_order', 'revision' => app(PurchaseOrderEditor::class)->revision($order->fresh()), 'reason' => 'Reordenar partidas', 'supplier_id' => $supplier->id, 'issue_date' => today()->toDateString(), 'lines' => [
            $this->line('Tornillería', 1), $this->line('Estructura', 2), $this->line('Perfiles', 3),
        ]])->assertSessionHasNoErrors();
        $this->assertSame([['Tornillería', 1, null], ['Estructura', 2, 'Tornillería'], ['Perfiles', 3, 'Estructura']], $this->structure($order->fresh()->lines));

        $html = view('pdf.purchase-document', ['document' => $order->fresh(['lines', 'supplier']), 'company' => config('company') + ['logo_data' => null, 'logo_is_fallback' => false], 'supplierIdentity' => $order->supplierIdentity()])->render();
        $this->assertStringContainsString('style="padding-left: 8mm">Perfiles', $html);
    }

    public function test_quote_lines_keep_level_in_the_document_and_its_pdf(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $customer = $this->customer();
        $this->post(route('quotes.store'), ['person_id' => $customer->id, 'issue_date' => today()->toDateString(), 'lines' => [
            [...$this->line('Instalación fotovoltaica', 1, 1000), 'client_key' => 'a'],
            [...$this->line('Módulos', 2, 400), 'client_key' => 'b'],
            [...$this->line('Legalización', 1, 200), 'client_key' => 'c'],
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $quote = Quote::with('lines')->latest('id')->firstOrFail();
        $this->assertSame([['Instalación fotovoltaica', 1, null], ['Módulos', 2, 'Instalación fotovoltaica'], ['Legalización', 1, null]], $this->structure($quote->lines));
        $this->assertSame('1600.00', $quote->subtotal);

        $html = view('pdf.quote', ['document' => $quote, 'kind' => 'quote', 'company' => config('company') + ['logo_data' => app(CompanyBrand::class)->dataUri(null), 'logo_is_fallback' => false], 'isReconstruction' => false, 'isDraft' => true])->render();
        $this->assertMatchesRegularExpression('/style="padding-left: 4mm">\s*<div class="line-description">Módulos/', $html);
    }

    public function test_quote_components_keep_the_order_and_parent_sent_by_the_editor(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $component = fn (string $key, ?string $parent, string $description) => ['client_key' => $key, 'parent_client_key' => $parent, 'kind' => 'material', 'fulfillment_kind' => 'none', 'visibility' => 'detailed', 'description' => $description, 'quantity' => 1, 'planned_unit_cost' => 10];

        // Orden tras arrastrar: «Cableado» sube al principio y «Conectores» pasa a colgar de él.
        $this->post(route('quotes.store'), ['person_id' => $this->customer()->id, 'issue_date' => today()->toDateString(), 'lines' => [
            [...$this->line('Instalación', 1, 1000), 'client_key' => 'line', 'components' => [
                $component('c3', null, 'Cableado'),
                $component('c4', 'c3', 'Conectores'),
                $component('c1', null, 'Módulos'),
                $component('c2', 'c1', 'Fijaciones'),
            ]],
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $components = Quote::latest('id')->firstOrFail()->lines()->firstOrFail()->components()->with('parent')->get();
        $this->assertSame(
            [['Cableado', 2, null], ['Conectores', 3, 'Cableado'], ['Módulos', 2, null], ['Fijaciones', 3, 'Módulos']],
            $components->map(fn ($item) => [$item->description, (int) $item->depth, $item->parent?->description])->all(),
        );
    }
}
