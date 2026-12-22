<?php

namespace Tests\Feature;

use App\Models\CompanyCensusVersion;
use App\Models\CompanyProfile;
use App\Models\JournalEntry;
use App\Models\TaxDeclarationDraft;
use App\Models\TaxDeclarationExport;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Tax\CompanyCensus;
use App\Services\Tax\Filing\AeatLayout;
use App\Services\Tax\Filing\AeatRecordWriter;
use App\Services\Tax\Filing\DeclarationDraftService;
use App\Services\Tax\Filing\DeclarationFile;
use App\Services\Tax\Model303Projection;
use App\Services\Tax\Model347Design;
use App\Services\Tax\Model347Projection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DeclarationFilingFileTest extends TestCase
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
    }

    private function preview(array $overrides = []): void
    {
        $preview = ['supported' => true, 'groups' => [['base_box' => '07', 'vat_box' => '09', 'base' => 1000.0, 'vat' => 210.0]],
            'deductions' => [['base_box' => '28', 'vat_box' => '29', 'base' => 400.0, 'vat' => 84.0]], 'pendingIssued' => [],
            'pendingReceived' => [], 'zero_rate' => ['documents' => 0], 'self_assessed' => ['accrued' => [], 'deductions' => []],
            'imports' => ['deductions' => []], ...$overrides];
        $this->mock(Model303Projection::class)->shouldReceive('make')->andReturn(['books' => ['accountingCheck' => ['matches' => true]], 'preview' => $preview]);
    }

    private function service(): DeclarationDraftService
    {
        return app(DeclarationDraftService::class);
    }

    private function save(array $data = []): TaxDeclarationDraft
    {
        return $this->service()->save($data + ['model' => '303', 'fiscal_year' => 2026, 'period' => '1T', 'filing_kind' => 'original',
            'revision' => 'new', 'reason' => 'Synthetic 303 draft for tests',
            'fields' => ['DP30303#20' => ['value' => '0', 'reason' => 'No compensation carried from 4T 2025']]], $this->admin);
    }

    private function rejects(string $field, callable $callback): array
    {
        try {
            $callback();
            $this->fail("Expected a validation error on {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors(), json_encode($exception->errors()));

            return $exception->errors()[$field];
        }
    }

    public function test_the_writer_follows_the_layout_rules_without_truncating_or_rounding(): void
    {
        $writer = new AeatRecordWriter;
        $amount = ['len' => 17, 'type' => 'N', 'kind' => 'box', 'scale' => 2];
        $this->assertSame(['N0000000000012345', '00000000000012345', '00000000000000000', '                 '], [
            $writer->field($amount, '-123.45', 'a'), $writer->field($amount, '123.45', 'b'), $writer->field($amount, null, 'c'), $writer->field($amount, ' ', 'd')]);
        $this->assertSame([], $writer->errors);
        $writer->field(['len' => 5, 'type' => 'Num', 'kind' => 'box', 'scale' => 2], '-1', 'negative');
        $writer->field(['len' => 5, 'type' => 'Num', 'kind' => 'box', 'scale' => 2], '1000.00', 'overflow');
        $writer->field(['len' => 5, 'type' => 'Num', 'kind' => 'box', 'scale' => 2], '1.005', 'decimals');
        $writer->field(['len' => 3, 'type' => 'An', 'kind' => 'field'], 'ABCD', 'long');
        $this->assertCount(4, $writer->errors);
        $this->assertSame(mb_convert_encoding('PEÑA Y CIA SL', 'ISO-8859-1', 'UTF-8').'   ', (new AeatRecordWriter)->field(['len' => 16, 'type' => 'An', 'kind' => 'field'], 'Peña y Cía, S.L.', 'x'));
        $this->assertSame('00B12345674', (new AeatRecordWriter)->field(['len' => 11, 'type' => 'An', 'kind' => 'field', 'align' => 'right_zero'], 'B12345674', 'x'));
        // Positions come straight from the official workbook and chain without gaps.
        $this->assertSame([1581, 1017, 823], array_map(fn ($page) => strlen((new AeatRecordWriter)->record(AeatLayout::for('303', 2026)['pages'][$page], [], $page)),
            ['DP30301', 'DP30303', 'DP303DID']));
        $this->assertNull(AeatLayout::for('303', 2025));
    }

    public function test_a_303_draft_is_versioned_confirmed_and_exported_as_the_layout_states(): void
    {
        $this->preview();
        $entries = JournalEntry::count();
        $draft = $this->save();
        $fields = $draft->content['fields'];
        $this->assertSame(['erp', 'derived', 'manual', 'company', 'census'], [$fields['DP30301#43']['origin'], $fields['DP30303#29']['origin'],
            $fields['DP30303#20']['origin'], $fields['DP30301#7']['origin'], $fields['DP30301#13']['origin']]);
        $this->assertSame(['210.00', '84.00', '126.00', '126.00', 'I', 'B12345674'], [$fields['DP30301#43']['value'], $fields['DP30301#85']['value'],
            $fields['DP30301#86']['value'], $fields['DP30303#29']['value'], $fields['DP30301#6']['value'], $fields['DP30301#7']['value']]);

        // Stale revisions, untyped reasons and values outside the design are refused.
        $this->rejects('revision', fn () => $this->save());
        $this->rejects('fields.DP30303#20', fn () => $this->save(['revision' => $draft->id, 'fields' => ['DP30303#20' => ['value' => '5', 'reason' => 'short']]]));
        $this->rejects('fields.DP30302#7', fn () => $this->save(['revision' => $draft->id, 'fields' => ['DP30302#7' => ['value' => '5', 'reason' => 'Simplified regime value']]]));
        $this->rejects('fields.DP30303#20', fn () => $this->save(['revision' => $draft->id, 'fields' => ['DP30303#20' => ['value' => '-5', 'reason' => 'Negative in an unsigned box']]]));
        $this->rejects('fiscal_year', fn () => $this->save(['fiscal_year' => 2025]));
        $this->rejects('period', fn () => $this->save(['period' => '01']));

        // A typed result that breaks the layout formula blocks the confirmation; so does a direct debit without IBAN.
        $wrong = $this->save(['revision' => $draft->id, 'fields' => ['DP30303#20' => ['value' => '0', 'reason' => 'No compensation carried from 4T 2025'],
            'DP30303#29' => ['value' => '999.00', 'reason' => 'Typed by mistake for the test'], 'DP30301#6' => ['value' => 'U', 'reason' => 'Direct debit chosen by the company']]]);
        $codes = collect($this->service()->checks($wrong))->pluck('code')->all();
        $this->assertEqualsCanonicalizing(['formula_mismatch', 'spanish_iban_required'], $codes);
        $this->assertSame(['checks'], array_keys(rescue(fn () => $this->service()->confirm($wrong, (string) $wrong->id, $this->admin), fn ($e) => $e->errors(), false)));

        $good = $this->save(['revision' => $wrong->id]);
        $this->rejects('draft', fn () => $this->service()->export($good, $this->admin));
        $confirmed = $this->service()->confirm($good, (string) $good->id, $this->admin);
        $this->assertSame(['confirmed', 4], [$confirmed->status, $confirmed->version]);
        $export = $this->service()->export($confirmed, $this->admin);
        $bytes = Storage::disk('local')->get($export->path);
        $this->assertSame([hash('sha256', $bytes), strlen($bytes)], [$export->sha256, $export->bytes]);

        // Envelope, pages and fields at the positions of DR303e26v101.
        $this->assertSame(328 + 1581 + 1017 + 18, strlen($bytes));
        $this->assertStringStartsWith('<T303020261T0000><AUX>', $bytes);
        $this->assertStringEndsWith('</T303020261T0000>', $bytes);
        $layout = AeatLayout::for('303', 2026);
        $pages = ['DP30301' => substr($bytes, 328, 1581), 'DP30303' => substr($bytes, 328 + 1581, 1017)];
        // A field read back at the position and length the official workbook gives it.
        $at = function (string $page, int $n) use ($layout, $pages): string {
            $field = collect($layout['pages'][$page])->firstWhere('n', $n);

            return substr($pages[$page], $field['pos'] - 1, $field['len']);
        };
        $box = fn (string $code) => [$page = explode('#', AeatLayout::boxKey($layout, $code))[0], $at($page, (int) explode('#', AeatLayout::boxKey($layout, $code))[1])][1];
        $this->assertSame(['<T30301000>', 'I', 'B12345674', 'AREVANTES INSTALACIONES SL', '2026', '1T'], [$at('DP30301', 1).$at('DP30301', 2).$at('DP30301', 3).$at('DP30301', 4),
            $at('DP30301', 6), $at('DP30301', 7), rtrim($at('DP30301', 8)), $at('DP30301', 9), $at('DP30301', 10)]);
        // Census flags (notes 3 to 9): blank prorrata fields outside the last period, "0" for 390 data before 4T.
        $this->assertSame(['2', '2', '3', '2', '2', '2', ' ', ' ', '2', '2', '0', '0', '0'], array_map(fn ($n) => $at('DP30301', $n), [11, 12, 13, 14, 15, 16, 17, 18, 19, 22, 23, 24, 25]));
        $this->assertSame(['00000000000100000', '02100', '00000000000021000', '00000000000040000', '00000000000008400', '00000000000012600'],
            [$box('07'), $at('DP30301', 42), $box('09'), $box('28'), $box('29'), $box('46')]);
        $this->assertSame(['10000', '00000000000012600', '00000000000012600', '00000000000000000', '</T30303000>'],
            [$box('65'), $box('66'), $box('71'), $box('110'), $at('DP30303', 38)]);
        $this->assertSame([$entries, 0, 1], [JournalEntry::count(), TaxReturn::count(), TaxDeclarationExport::count()]);
        $this->expectException(\LogicException::class);
        $confirmed->delete();
    }

    public function test_the_screen_shows_origins_and_drives_save_confirm_export_and_download(): void
    {
        $this->preview();
        $this->get('/tax/declarations?model=303&year=2026&period=1T')->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => 'technician']))->get('/tax/declarations')->assertForbidden();

        $this->actingAs($this->admin)->get('/tax/declarations?model=303&year=2026&period=1T')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tax/declaration-drafts')
                ->where('available', true)->where('draft', null)->where('revision', 'new')
                ->where('filing.kinds', ['original', 'rectifying'])
                ->where('rows', fn ($rows) => collect($rows)->firstWhere('key', 'DP30301#43')['origin'] === 'erp'
                    && collect($rows)->firstWhere('key', 'DP30301#43')['value'] === '210.00'
                    && collect($rows)->firstWhere('key', 'DP30303#20')['required'] === true));
        // Years without an official layout are shown as not available, not as empty.
        $this->get('/tax/declarations?model=303&year=2025&period=1T')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('available', false)->where('layout_available', false)->where('rows', []));

        $target = ['model' => '303', 'fiscal_year' => 2026, 'period' => '1T', 'filing_kind' => 'original', 'reason' => 'Synthetic 303 draft from the screen'];
        $this->post('/tax/declarations/drafts', $target + ['revision' => 'new', 'fields' => ['DP30303#20' => ['value' => '0', 'reason' => 'short']]])
            ->assertSessionHasErrors('fields.DP30303#20');
        $this->post('/tax/declarations/drafts', $target + ['revision' => 'new',
            'fields' => ['DP30303#20' => ['value' => '0', 'reason' => 'No compensation carried from 4T 2025']]])->assertSessionHasNoErrors();
        $draft = TaxDeclarationDraft::sole();
        $this->post("/tax/declarations/drafts/{$draft->id}/exports")->assertSessionHasErrors('draft');
        $this->post("/tax/declarations/drafts/{$draft->id}/confirm", ['revision' => 'new'])->assertSessionHasErrors('revision');
        $this->post("/tax/declarations/drafts/{$draft->id}/confirm", ['revision' => (string) $draft->id])->assertSessionHasNoErrors();
        $confirmed = TaxDeclarationDraft::where('status', 'confirmed')->sole();
        $this->post("/tax/declarations/drafts/{$confirmed->id}/exports")->assertSessionHasNoErrors();
        $export = TaxDeclarationExport::sole();

        $this->get('/tax/declarations?model=303&year=2026&period=1T')->assertInertia(fn (Assert $page) => $page
            ->where('draft.status', 'confirmed')->where('checks', [])->has('history', 2)
            ->where('exports.0.file_name', '303_2026_1T_B12345674_v2.txt')->where('exports.0.sha256', $export->sha256));
        $download = $this->get("/tax/declarations/exports/{$export->id}")->assertOk();
        $this->assertSame($export->sha256, hash('sha256', $download->streamedContent()));
        $this->assertStringContainsString('ISO-8859-1', $download->headers->get('Content-Type'));
    }

    public function test_pending_documents_unclassified_zero_rate_and_unfinished_periods_block_the_file(): void
    {
        $this->preview(['pendingIssued' => [['source_id' => 1]], 'zero_rate' => ['documents' => 2]]);
        $this->travelTo(now()->setDate(2026, 3, 20));
        $draft = $this->save();
        $this->assertEqualsCanonicalizing(['documents_pending_review', 'zero_rate_not_classified', 'period_not_finished'],
            collect($this->service()->checks($draft))->pluck('code')->all());
        $this->assertSame(0, TaxDeclarationDraft::where('status', 'confirmed')->count());
    }

    public function test_the_347_file_has_a_declarant_record_and_one_500_position_record_per_party(): void
    {
        $this->travelTo(now()->setDate(2027, 2, 10));
        $record = ['declared_tax_id' => '12345678Z', 'name' => 'García López, Ana', 'province_code' => '28', 'operation_key' => 'B',
            ...array_fill_keys(Model347Design::FLAGS, false), 'annual_amount' => '8000.00', 'q1_amount' => '5000.00', 'q2_amount' => '0.00',
            'q3_amount' => '3500.00', 'q4_amount' => '-500.00', 'cash_amount' => '6500.00', 'documents' => [], 'issues' => []];
        $this->mock(Model347Projection::class)->shouldReceive('make')->andReturn(['year' => 2026, 'supported' => true, 'year_complete' => true,
            'records' => [$record, [...$record, 'declared_tax_id' => 'A58818501', 'name' => 'Proveedor SA', 'operation_key' => 'A',
                'reverse_charge' => true, 'annual_amount' => '4000.00', 'q1_amount' => '4000.00', 'q3_amount' => '0.00', 'q4_amount' => '0.00', 'cash_amount' => null]],
            'pending' => [], 'excluded' => [], 'below_threshold' => [], 'not_calculated' => []]);
        $draft = $this->service()->save(['model' => '347', 'fiscal_year' => 2026, 'period' => '0A', 'revision' => 'new',
            'reason' => 'Synthetic 347 draft for tests'], $this->admin);
        $this->assertSame([['code' => 'required_field_missing', 'field' => 'R1#8']], $this->service()->checks($draft));
        $draft = $this->service()->save(['model' => '347', 'fiscal_year' => 2026, 'period' => '0A', 'revision' => $draft->id,
            'reason' => 'Contact person added', 'fields' => ['R1#8' => ['value' => 'Arévalo Bueno, Joaquín', 'reason' => 'Contact person for the AEAT']]], $this->admin);
        $export = $this->service()->export($this->service()->confirm($draft, (string) $draft->id, $this->admin), $this->admin);
        $lines = explode("\r\n", rtrim(Storage::disk('local')->get($export->path), "\r\n"));
        $this->assertSame([3, [500, 500, 500]], [count($lines), array_map('strlen', $lines)]);
        [$declarant, $party] = $lines;
        $this->assertSame(['1347', '2026', 'B12345674', 'T', '600123456', 'AREVALO BUENO JOAQUIN', '3472026000003', '000000002', ' ', '000000001200000'],
            [substr($declarant, 0, 4), substr($declarant, 4, 4), substr($declarant, 8, 9), $declarant[57], substr($declarant, 58, 9),
                rtrim(substr($declarant, 67, 40)), substr($declarant, 107, 13), substr($declarant, 135, 9), $declarant[144], substr($declarant, 145, 15)]);
        $this->assertSame(['2347', '12345678Z', 'GARCIA LOPEZ ANA', 'D', '28', 'B', ' ', '000000000800000', '000000000650000', '2026',
            '000000000500000', '000000000350000', 'N', '000000000050000', ' '], [substr($party, 0, 4), substr($party, 17, 9), rtrim(substr($party, 35, 40)),
                $party[75], substr($party, 76, 2), $party[81], $party[82], substr($party, 83, 15), substr($party, 100, 15), substr($party, 131, 4),
                substr($party, 136, 15), substr($party, 200, 15), $party[231], substr($party, 232, 15), $party[281]]);
        $this->assertSame(['X', '0000'], [$lines[2][281], substr($lines[2], 131, 4)]);
    }

    public function test_the_390_for_2026_waits_for_its_instructions_but_its_file_follows_the_layout(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 20));
        $this->rejects('fields.Pág. 2#26', fn () => $this->service()->save(['model' => '390', 'fiscal_year' => 2026, 'period' => '0A', 'revision' => 'new',
            'reason' => 'Synthetic 390 draft', 'fields' => ['Pág. 2#26' => ['value' => '1', 'reason' => 'Zero-only box typed']]], $this->admin));
        $draft = new TaxDeclarationDraft(['model' => '390', 'fiscal_year' => 2026, 'period' => '0A', 'version' => 1,
            'content' => ['fields' => ['Pág. 1#7' => ['value' => 'B12345674'], 'Pág. 1#8' => ['value' => 'Arevantes'], 'Pág. 1#10' => ['value' => '2026']]]]);
        $file = app(DeclarationFile::class)->build($draft);
        $this->assertSame([], $file['errors']);
        $this->assertStringStartsWith('<T390020260A0000><AUX>', $file['bytes']);
        $this->assertSame('<T39001000>', substr($file['bytes'], 328, 11));
        $this->assertStringEndsWith('</T390020260A0000>', $file['bytes']);
    }
}
