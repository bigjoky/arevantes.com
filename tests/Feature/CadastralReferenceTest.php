<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\Person;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\User;
use App\Support\CadastralReference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CadastralReferenceTest extends TestCase
{
    use RefreshDatabase;

    // Ejemplo publicado por la Dirección General del Catastro.
    private const VALID = '9872023VH5797S0001WX';

    private ?string $archiveRoot = null;

    protected function tearDown(): void
    {
        if ($this->archiveRoot) {
            File::deleteDirectory($this->archiveRoot);
        }
        parent::tearDown();
    }

    public function test_reference_is_normalized_and_its_control_characters_are_checked(): void
    {
        $this->assertTrue(CadastralReference::isValid(self::VALID));
        $this->assertTrue(CadastralReference::isValid('9872023 vh5797s 0001 wx'));
        $this->assertSame(self::VALID, CadastralReference::normalize('9872023-VH5797S-0001-WX'));
        $this->assertSame('9872023VH5797S 0001 WX', CadastralReference::format(self::VALID));
        $this->assertFalse(CadastralReference::isValid('9872023VH5797S0001WY'));
        $this->assertFalse(CadastralReference::isValid('9872023VH5797S'));
    }

    public function test_installation_form_stores_a_valid_reference_and_rejects_a_wrong_one(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Cliente catastro']);
        $base = ['person_id' => $customer->id, 'status' => 'lead', 'service_type' => 'solar', 'site_address_line_1' => 'Calle Prueba', 'site_country' => 'Spain'];

        $this->actingAs($admin)->post(route('installations.store'), [...$base, 'cadastral_reference' => '9872023VH5797S0001WY'])
            ->assertSessionHasErrors('cadastral_reference');
        $this->assertSame(0, Installation::count());

        $this->post(route('installations.store'), [...$base, 'cadastral_reference' => '9872023 vh5797s 0001 wx'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(self::VALID, Installation::firstOrFail()->cadastral_reference);
    }

    public function test_invoice_prints_the_reference_and_freezes_it_when_issued(): void
    {
        $this->archiveRoot = sys_get_temp_dir().'/arevantes-cadastral-pdf-'.bin2hex(random_bytes(8));
        Storage::set(config('filesystems.private'), Storage::build(['driver' => 'local', 'root' => $this->archiveRoot, 'throw' => true]));
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Cliente catastro']);
        $installation = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'status' => 'approved', 'site_address_line_1' => 'Calle Mayor', 'site_street_number' => '5', 'site_city' => 'Madrid', 'site_country' => 'Spain', 'cadastral_reference' => self::VALID]);
        $invoice = SalesDocument::create(['type' => 'invoice', 'person_id' => $customer->id, 'installation_id' => $installation->id, 'number' => 'SYNTHETIC-'.Str::random(12), 'status' => 'draft', 'issue_date' => today(), 'due_date' => today()->addDays(30), 'subtotal' => '100.00', 'tax_amount' => 0, 'amount' => '100.00', 'paid_amount' => 0, 'customer_snapshot' => []]);
        $invoice->lines()->create(['position' => 1, 'description' => 'Instalación', 'quantity' => 1, 'unit_price' => '100.00', 'discount_percent' => 0, 'tax_percent' => 0, 'subtotal' => '100.00', 'tax_amount' => 0, 'total' => '100.00']);

        $this->assertStringContainsString('9872023VH5797S 0001 WX', $this->html($invoice->fresh()));

        $this->post(route('sales-documents.issue', $invoice), ['issue_date' => today()->toDateString()])->assertRedirect()->assertSessionHasNoErrors();
        $issued = $invoice->fresh();
        $this->assertNotNull($issued->archived_pdf_path);
        $this->assertSame(self::VALID, $issued->site_snapshot['cadastral_reference']);

        // A later change to the installation must not alter the issued invoice.
        $installation->update(['cadastral_reference' => null]);
        $this->assertSame(self::VALID, $issued->fresh()->siteDetails()['cadastral_reference']);
        $this->assertStringContainsString('9872023VH5797S 0001 WX', $this->html($issued->fresh()));

        // The credit note mirrors the property of the invoice it corrects.
        $this->post(route('sales-documents.credit-note', $issued))->assertRedirect();
        $this->assertSame(self::VALID, $issued->childDocuments()->firstOrFail()->site_snapshot['cadastral_reference']);
    }

    public function test_invoice_without_installation_omits_the_site_block(): void
    {
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Sin instalación']);
        $invoice = SalesDocument::create(['type' => 'invoice', 'person_id' => $customer->id, 'number' => 'SYNTHETIC-'.Str::random(12), 'status' => 'draft', 'issue_date' => today(), 'subtotal' => '10.00', 'tax_amount' => 0, 'amount' => '10.00', 'paid_amount' => 0, 'customer_snapshot' => []]);

        $this->assertNull($invoice->site_snapshot);
        $this->assertStringNotContainsString('Referencia catastral', $this->html($invoice));
    }

    public function test_quote_pdf_shows_the_reference_of_its_installation(): void
    {
        $installation = new Installation(['project_reference' => 'PRJ-2026-00012', 'cadastral_reference' => self::VALID]);
        $quote = (new Quote(['number' => 'PRE-2026-0001', 'status' => 'sent', 'issue_date' => today(), 'customer_snapshot' => [], 'subtotal' => 0, 'discount_amount' => 0, 'tax_amount' => 0, 'amount' => 0]))
            ->setRelation('lines', collect())->setRelation('opportunity', null)->setRelation('installation', $installation);
        $render = fn () => view('pdf.quote', ['document' => $quote, 'company' => ['legal_name' => 'Arevantes', 'logo_data' => null], 'isDraft' => false])->render();

        $this->assertStringContainsString('9872023VH5797S 0001 WX', $render());

        $installation->cadastral_reference = null;
        $this->assertStringNotContainsString('Referencia catastral', $render());
    }

    private function html(SalesDocument $document): string
    {
        $document->loadMissing('lines');

        return view('pdf.sales-document', [
            'document' => $document,
            'kind' => $document->type,
            'company' => $document->issuerIdentity() + ['logo_data' => null],
            'isReconstruction' => false,
            'isDraft' => $document->status === 'draft',
        ])->render();
    }
}
