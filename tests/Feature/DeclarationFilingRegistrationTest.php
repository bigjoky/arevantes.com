<?php

namespace Tests\Feature;

use App\Models\CompanyCensusVersion;
use App\Models\CompanyProfile;
use App\Models\Filed347Record;
use App\Models\FiledTaxDeclaration;
use App\Models\TaxDeclarationDraft;
use App\Models\TaxDeclarationExport;
use App\Models\User;
use App\Services\Tax\CompanyCensus;
use App\Services\Tax\FiledDeclarationReconciliation;
use App\Services\Tax\FiledDeclarationRegistry;
use App\Services\Tax\Filing\AeatFilingLinks;
use App\Services\Tax\Filing\AeatLayout;
use App\Services\Tax\Filing\AeatRecordReader;
use App\Services\Tax\Filing\DeclarationDraftPdf;
use App\Services\Tax\Filing\DeclarationDraftService;
use App\Services\Tax\Filing\DeclarationFile;
use App\Services\Tax\Filing\DeclarationFileBoxes;
use App\Services\Tax\Model303Projection;
use App\Services\Tax\Model347Design;
use App\Services\Tax\Model347Projection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** FIN-07: draft PDF read back from the AEAT file, and filings recorded with their receipt and the file they came from. */
class DeclarationFilingRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['filesystems.private' => 'local']);
        $this->travelTo(now()->setDate(2026, 4, 25));
        $this->admin = User::factory()->create(['role' => 'admin']);
        CompanyProfile::firstOrFail()->update(['tax_id' => 'B12345674', 'legal_name' => 'Arevantes Instalaciones, S.L.', 'phone' => '600 123 456']);
        $company = CompanyProfile::firstOrFail();
        CompanyCensusVersion::create(['company_profile_id' => $company->id, 'year' => 2026, 'status' => 'reviewed',
            'settings' => ['model303' => 'yes', 'vat_regime' => 'general', 'periodicity' => 'quarterly', 'territory' => 'common',
                'cash_accounting' => 'no', 'cash_recipient' => 'no', 'prorrata' => 'none', 'redeme' => 'no', 'sii' => 'no'],
            'company_snapshot' => app(CompanyCensus::class)->identity($company), 'company_fingerprint' => app(CompanyCensus::class)->fingerprint($company),
            'author_name' => 'Synthetic reviewer', 'source_reference' => 'Synthetic census', 'reason' => 'Synthetic census for tests']);
        $preview = ['supported' => true, 'groups' => [['base_box' => '07', 'vat_box' => '09', 'base' => 1000.0, 'vat' => 210.0]],
            'deductions' => [['base_box' => '28', 'vat_box' => '29', 'base' => 400.0, 'vat' => 84.0]], 'pendingIssued' => [],
            'pendingReceived' => [], 'zero_rate' => ['documents' => 0], 'self_assessed' => ['accrued' => [], 'deductions' => []],
            'imports' => ['deductions' => []]];
        $this->mock(Model303Projection::class)->shouldReceive('make')->andReturn(['books' => ['accountingCheck' => ['matches' => true]], 'preview' => $preview]);
    }

    private function export303(): TaxDeclarationExport
    {
        $service = app(DeclarationDraftService::class);
        $draft = $service->save(['model' => '303', 'fiscal_year' => 2026, 'period' => '1T', 'filing_kind' => 'original', 'revision' => 'new',
            'reason' => 'Synthetic 303 draft for tests', 'fields' => ['DP30303#20' => ['value' => '0', 'reason' => 'No compensation carried from 4T 2025']]], $this->admin);

        return $service->export($service->confirm($draft, (string) $draft->id, $this->admin), $this->admin);
    }

    private function receipt(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('justificante.pdf', "%PDF-1.4\n% synthetic receipt\n%%EOF\n");
    }

    private function filing(array $data): array
    {
        return ['model' => '303', 'fiscal_year' => 2026, 'period' => '1T', 'filing_kind' => 'original', 'receipt_number' => '3031234567890',
            'csv' => 'SYNTHETICCSV0001', 'filed_on' => '2026-04-20', 'reason' => 'Filed at the AEAT Sede from the Arevantes file', ...$data];
    }

    private function rejects(string $field, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected a validation error on {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors(), json_encode($exception->errors()));
        }
    }

    public function test_the_file_reads_back_as_saved_for_the_303_390_and_347(): void
    {
        $export = $this->export303();
        $layout = AeatLayout::for('303', 2026);
        $reader = new AeatRecordReader;
        $read = $reader->read('303', $layout, $export->contents());
        $this->assertSame([], $reader->errors);
        $this->assertSame(['DP30301', 'DP30303'], $read['pages']);
        $this->assertSame([], AeatRecordReader::differences($layout, $export->draft->content['fields'], $read['fields']));
        $this->assertSame(['B12345674', 'AREVANTES INSTALACIONES SL', '210.00', '126.00', '100.00'],
            [$read['fields']['DP30301#7'], $read['fields']['DP30301#8'], $read['fields']['DP30301#43'], $read['fields']['DP30301#86'], $read['fields'][AeatLayout::boxKey($layout, '65')]]);
        $boxes = app(DeclarationFileBoxes::class)->fromExport($export);
        $this->assertSame([], $boxes['errors']);
        $this->assertSame(['1000.00', '210.00', '400.00', '84.00', '126.00', '126.00'],
            [$boxes['boxes']['07'], $boxes['boxes']['09'], $boxes['boxes']['28'], $boxes['boxes']['29'], $boxes['boxes']['46'], $boxes['boxes']['71']]);

        // A typed difference is caught, and so is a file changed after it was generated.
        $changed = $export->draft->content['fields'];
        $changed['DP30301#43']['value'] = '211.00';
        $this->assertSame(['DP30301#43'], AeatRecordReader::differences($layout, $changed, $read['fields']));
        Storage::disk('local')->put($export->path, str_replace('B12345674', 'B12345675', $export->contents()));
        $this->assertSame(['file_altered_or_missing'], app(DeclarationFileBoxes::class)->fromExport($export->fresh())['errors']);

        // 390: envelope and page 1 read back.
        $draft390 = new TaxDeclarationDraft(['model' => '390', 'fiscal_year' => 2026, 'period' => '0A', 'version' => 1,
            'content' => ['fields' => ['Pág. 1#7' => ['value' => 'B12345674'], 'Pág. 1#8' => ['value' => 'Arevantes, S.L.'], 'Pág. 1#10' => ['value' => '2026']]]]);
        $layout390 = AeatLayout::for('390', 2026);
        $read390 = $reader->read('390', $layout390, app(DeclarationFile::class)->build($draft390)['bytes']);
        $this->assertSame([], $reader->errors);
        $this->assertSame([], AeatRecordReader::differences($layout390, $draft390->content['fields'], $read390['fields']));
        $this->assertSame(['B12345674', 'AREVANTES SL'], [$read390['fields']['Pág. 1#7'], $read390['fields']['Pág. 1#8']]);
    }

    public function test_the_draft_pdf_shows_the_file_as_the_aeat_will_import_it(): void
    {
        $export = $this->export303();
        $document = app(DeclarationDraftPdf::class)->html($export->draft, $export, $this->admin);
        $this->assertSame('BORRADOR_303_2026_1T_B12345674_v2.pdf', $document['name']);
        foreach (['BORRADOR — NO VÁLIDO PARA PRESENTACIÓN', $export->sha256, '210,00', '1.000,00', 'Datos de empresa',
            'coincide con la versión guardada', 'Se cumplen todas las comprobaciones', 'Vista previa', 'No compensation carried from 4T 2025'] as $text) {
            $this->assertStringContainsString($text, $document['html']);
        }

        // An earlier draft version is shown from the file it would produce, with its failed checks.
        $first = TaxDeclarationDraft::where('version', 1)->sole();
        $this->assertStringContainsString('aún no generado', app(DeclarationDraftPdf::class)->html($first, null, $this->admin)['html']);

        $this->actingAs($this->admin);
        foreach (["/tax/declarations/exports/{$export->id}/pdf", "/tax/declarations/drafts/{$first->id}/pdf"] as $url) {
            $response = $this->get($url)->assertOk();
            $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', $response->getContent());
        }
        $this->actingAs(User::factory()->create(['role' => 'technician']))->get("/tax/declarations/exports/{$export->id}/pdf")->assertForbidden();
    }

    public function test_a_filing_from_a_file_proposes_its_boxes_needs_confirmation_and_shows_any_difference(): void
    {
        $export = $this->export303();
        $this->actingAs($this->admin)->get('/tax/declarations?model=303&year=2026&period=1T')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('aeat.available', true)
                ->where('aeat.source', 'https://sede.agenciatributaria.gob.es/Sede/procedimientoini/G414.shtml')
                ->where('filing.exports.0.id', $export->id)->where('filing.exports.0.boxes.71', '126.00')
                ->where('filing.boxes.original', fn ($boxes) => collect($boxes)->contains('box', '110'))->where('filings', []));
        $this->assertSame(['available' => false, 'source' => 'https://sede.agenciatributaria.gob.es/Sede/procedimientoini/G412.shtml',
            'checked_on' => '2026-12-15', 'note' => 'La Sede solo ofrece la presentación del ejercicio 2025.'], AeatFilingLinks::for('390', 2026));

        $boxes = app(DeclarationFileBoxes::class)->fromExport($export)['boxes'];
        $registry = app(FiledDeclarationRegistry::class);
        $this->rejects('matches_export', fn () => $registry->record($this->filing(['boxes' => $boxes, 'tax_declaration_export_id' => $export->id]), $this->receipt(), $this->admin));
        $this->rejects('tax_declaration_export_id', fn () => $registry->record($this->filing(['period' => '2T', 'filed_on' => '2026-04-24', 'boxes' => $boxes,
            'tax_declaration_export_id' => $export->id, 'matches_export' => true]), $this->receipt(), $this->admin));

        // Through the screen: the receipt shows 127.00 in box 71, so the filing is recorded and flagged against the file.
        $this->post('/tax/declarations/filings', $this->filing(['boxes' => ['71' => '127.00'] + $boxes, 'tax_declaration_export_id' => $export->id,
            'matches_export' => '1', 'receipt' => $this->receipt()]))->assertSessionHasNoErrors();
        $filing = FiledTaxDeclaration::sole();
        $this->assertSame($export->id, $filing->tax_declaration_export_id);
        $this->assertSame(['state' => 'differs', 'differences' => [['box' => '71', 'filed' => '127.00', 'file' => '126.00', 'status' => 'differs']]],
            app(DeclarationFileBoxes::class)->compare($filing));
        $this->assertSame('differs', app(FiledDeclarationReconciliation::class)->forPeriod($filing->company_profile_id, 2026, '1T')['file']['state']);
        $this->rejects('tax_declaration_export_id', fn () => $registry->record($this->filing(['receipt_number' => '3031234567891', 'filing_kind' => 'substitute',
            'corrected_receipt_number' => '3031234567890', 'boxes' => $boxes, 'tax_declaration_export_id' => $export->id, 'matches_export' => true]),
            $this->receipt(), $this->admin));

        $this->get('/tax/declarations?model=303&year=2026&period=1T')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('filing.exports', [])->where('exports.0.filed', true)->where('filings.0.comparison.state', 'differs')
            ->where('filings.0.file_name', $export->file_name));

        // A period filed outside Arevantes is recorded without a file.
        $this->travelTo(now()->setDate(2026, 7, 25));
        $this->post('/tax/declarations/filings', $this->filing(['period' => '2T', 'receipt_number' => '3032222222222', 'filed_on' => '2026-07-20',
            'boxes' => ['71' => '50.00'], 'receipt' => $this->receipt()]))->assertSessionHasNoErrors();
        $this->assertSame(['state' => 'no_file', 'differences' => []], app(DeclarationFileBoxes::class)->compare(FiledTaxDeclaration::where('period', '2T')->sole()));
    }

    public function test_a_347_filing_from_its_file_takes_the_declared_parties_from_the_file(): void
    {
        $this->travelTo(now()->setDate(2027, 2, 10));
        $record = ['declared_tax_id' => '12345678Z', 'name' => 'García López, Ana', 'province_code' => '28', 'operation_key' => 'B',
            ...array_fill_keys(Model347Design::FLAGS, false), 'annual_amount' => '8000.00', 'q1_amount' => '5000.00', 'q2_amount' => '0.00',
            'q3_amount' => '3500.00', 'q4_amount' => '-500.00', 'cash_amount' => '6500.00', 'documents' => [], 'issues' => []];
        $this->mock(Model347Projection::class)->shouldReceive('make')->andReturn(['year' => 2026, 'supported' => true, 'year_complete' => true,
            'records' => [$record], 'pending' => [], 'excluded' => [], 'below_threshold' => [], 'not_calculated' => []]);
        $service = app(DeclarationDraftService::class);
        $draft = $service->save(['model' => '347', 'fiscal_year' => 2026, 'period' => '0A', 'revision' => 'new', 'reason' => 'Synthetic 347 draft',
            'fields' => ['R1#8' => ['value' => 'Arévalo Bueno, Joaquín', 'reason' => 'Contact person for the AEAT']]], $this->admin);
        $export = $service->export($service->confirm($draft, (string) $draft->id, $this->admin), $this->admin);

        $file = app(DeclarationFileBoxes::class)->fromExport($export);
        $this->assertSame(['declared_count' => '1.00', 'annual_total' => '8000.00', 'property_count' => '0.00', 'property_total' => '0.00'], $file['boxes']);
        $this->assertSame(['12345678Z', 'GARCIA LOPEZ ANA', '-500.00', '6500.00', '2026'],
            [$file['records'][0]['declared_tax_id'], $file['records'][0]['name'], $file['records'][0]['q4_amount'], $file['records'][0]['cash_amount'], $file['records'][0]['cash_year']]);

        $filing = app(FiledDeclarationRegistry::class)->record(['model' => '347', 'fiscal_year' => 2026, 'period' => '0A', 'filing_kind' => 'original',
            'receipt_number' => '3471234567890', 'csv' => 'SYNTHETICCSV0347', 'filed_on' => '2027-02-05', 'reason' => 'Filed from the Arevantes file',
            'boxes' => $file['boxes'], 'tax_declaration_export_id' => $export->id, 'matches_export' => true], $this->receipt(), $this->admin);
        $this->assertSame(1, Filed347Record::count());
        $this->assertSame('-500.00', (string) Filed347Record::sole()->q4_amount);
        $this->assertSame('matches', app(DeclarationFileBoxes::class)->compare($filing)['state']);
    }
}
