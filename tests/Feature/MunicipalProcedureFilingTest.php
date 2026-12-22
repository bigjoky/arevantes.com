<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\Installation;
use App\Models\MunicipalProcedure;
use App\Models\Person;
use App\Models\User;
use App\Services\MunicipalProcedures\MunicipalProcedureChecklist;
use App\Support\SupplyPointCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class MunicipalProcedureFilingTest extends TestCase
{
    use RefreshDatabase;

    private const CUPS = 'ES1234123456789012JY';

    private User $user;

    private Installation $installation;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.private'));
        $this->user = User::factory()->create(['role' => 'admin']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Íñigo', 'last_name' => 'Muñoz', 'tax_id' => '12345678Z', 'phone' => '600111222', 'email' => 'titular@example.test', 'address_line_1' => 'Calle Larios 1', 'city' => 'Málaga']);
        CompanyProfile::firstOrNew()->fill(['legal_name' => 'AREVANTES, S.L.', 'tax_id' => 'B00000000', 'address' => 'Calle Empresa 1'])->save();
        $this->installation = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'status' => 'active', 'project_reference' => 'MUN-1', 'site_address_line_1' => 'Calle Larios', 'site_city' => 'Málaga', 'cadastral_reference' => '9872023VH5797S0001WX']);
    }

    private function procedure(string $type, array $data = [], string $status = 'draft'): MunicipalProcedure
    {
        return $this->installation->municipalProcedures()->create(['municipality' => 'malaga', 'type' => $type, 'status' => $status, 'data' => $data]);
    }

    private function updateInstallation(array $changes)
    {
        return $this->actingAs($this->user)->put(route('installations.update', $this->installation), $changes + [
            'person_id' => $this->installation->person_id, 'service_type' => 'solar', 'status' => 'in_progress', 'site_address_line_1' => 'Calle Larios', 'site_city' => 'Málaga',
        ]);
    }

    private function attach(MunicipalProcedure $procedure, string $kind, string $name): void
    {
        $this->actingAs($this->user)->post(route('installations.municipal-procedures.attachments.store', [$this->installation, $procedure]), [
            'kind' => $kind, 'file' => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n{$kind}\n%%EOF"),
        ])->assertSessionHasNoErrors();
    }

    /** @return array<string, string> */
    private function package(MunicipalProcedure $procedure): array
    {
        $response = $this->actingAs($this->user)->get(route('installations.municipal-procedures.package', [$this->installation, $procedure]))
            ->assertOk()->assertDownload();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->getFile()->getPathname()));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($response->getFile()->getPathname());

        return $files;
    }

    public function test_supply_codes_are_checked_with_their_control_letters(): void
    {
        $this->assertTrue(SupplyPointCode::isCups('es 1234 1234 5678 9012 jy'));
        $this->assertTrue(SupplyPointCode::isCups(self::CUPS.'0F'));
        $this->assertFalse(SupplyPointCode::isCups('ES1234123456789012XY'));
        $this->assertTrue(SupplyPointCode::isCau(self::CUPS.'0FA000'));
        $this->assertFalse(SupplyPointCode::isCau(self::CUPS));

        $this->updateInstallation(['cups' => 'ES1234123456789012XY', 'cau' => 'A000', 'cie_date' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors(['cups', 'cau', 'cie_date']);
    }

    public function test_legalisation_data_fills_only_blank_fields_of_editable_procedures(): void
    {
        $draft = $this->procedure('ibi_bonus', ['commissioning_reference' => 'YA-ESCRITO', 'installation_cost' => '5400.00']);
        $submitted = $this->procedure('ibi_bonus', [], 'submitted');

        $this->updateInstallation(['cups' => 'es1234123456789012jy', 'cie_number' => 'CIE-1', 'cie_date' => '2026-05-10', 'commissioning_reference' => 'JUNTA-1', 'commissioning_date' => '2026-05-20'])
            ->assertSessionHasNoErrors();

        $this->assertSame(self::CUPS, $this->installation->fresh()->cups);
        $draft->refresh();
        $this->assertSame('2026-05-10', $draft->value('installation_date'));
        $this->assertSame(self::CUPS, $draft->value('cups'));
        $this->assertSame('YA-ESCRITO', $draft->value('commissioning_reference'));
        $this->assertSame('5400.00', $draft->value('installation_cost'));
        $this->assertSame('filled', $draft->events()->first()->type);
        $this->assertSame([], $submitted->fresh()->data);

        $this->updateInstallation(['cie_date' => '2026-05-10']);
        $this->assertSame(1, $draft->events()->count());
    }

    public function test_new_ibi_procedure_starts_with_the_legalisation_data_and_warns_about_another_date(): void
    {
        $this->installation->update(['cie_date' => '2026-05-10', 'completed_date' => '2026-06-01', 'commissioning_reference' => 'JUNTA-1']);
        $this->actingAs($this->user)->post(route('installations.municipal-procedures.store', $this->installation), ['municipality' => 'malaga', 'type' => 'ibi_bonus'])->assertSessionHasNoErrors();

        $procedure = $this->installation->municipalProcedures()->sole();
        $this->assertSame('2026-05-10', $procedure->value('installation_date'));
        $this->assertSame('JUNTA-1', $procedure->value('commissioning_reference'));
        $keys = fn () => collect(app(MunicipalProcedureChecklist::class)->for($procedure->fresh()))->pluck('status', 'key');
        $this->assertArrayNotHasKey('cie_date', $keys());

        $procedure->update(['data' => ['installation_date' => '2026-06-01']]);
        $this->assertSame('warning', $keys()['cie_date']);
    }

    public function test_representation_form_is_only_offered_when_the_company_files(): void
    {
        foreach (['ibi_bonus', 'icio_bonus', 'works_declaration'] as $type) {
            $procedure = $this->procedure($type);
            $url = route('installations.municipal-procedures.representation', [$this->installation, $procedure]);
            $this->actingAs($this->user)->get($url)->assertNotFound();

            $procedure->update(['data' => ['filed_by_representative' => true]]);
            $pdf = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
            $filled = substr($pdf, strrpos(substr($pdf, 0, strrpos($pdf, 'startxref')), '%%EOF'));
            $hex = fn (string $value) => strtoupper(bin2hex(mb_convert_encoding($value, 'UTF-16BE', 'UTF-8')));
            $this->assertStringContainsString($hex('12345678Z'), $filled);
            $this->assertStringContainsString($hex('AREVANTES, S.L.'), $filled);
            foreach (['600111222', 'titular@example.test'] as $private) {
                $this->assertStringNotContainsString($hex($private), $filled);
            }
            $this->assertDoesNotMatchRegularExpression('/\/T \((DIA FIRMA|FIRMA OTORGANTE|Fdo [^)]*|Mes)\)/', $filled);
        }
        $this->get(route('installations.municipal-procedures.index', $this->installation))
            ->assertInertia(fn (Assert $page) => $page->where('procedures.0.has_representation_form', true));
    }

    public function test_package_orders_documents_and_says_what_is_unsigned_or_missing(): void
    {
        $procedure = $this->procedure('ibi_bonus', ['filed_by_representative' => true]);
        $this->attach($procedure, 'payment_proof', 'pago.pdf');
        $this->attach($procedure, 'invoice', 'factura.pdf');
        $this->attach($procedure, 'resolution', 'resolucion.pdf');

        $files = $this->package($procedure);

        $this->assertSame([
            '01-modelo-339-mun-1-sin-firmar.pdf',
            '02-representacion-gestion-tributaria-mun-1-sin-firmar.pdf',
            '03-factura-detallada-de-la-instalacion.pdf',
            '04-justificante-de-pago-de-la-instalacion.pdf',
            'otros/01-resolucion.pdf',
            'uso-interno/expediente-preparatorio.pdf',
            'LEEME.txt',
        ], array_keys($files));
        $this->assertStringContainsString('invoice', $files['03-factura-detallada-de-la-instalacion.pdf']);
        $this->assertStringContainsString('FALTA EL DOCUMENTO: Certificado de Instalación Eléctrica', $files['LEEME.txt']);
        $this->assertStringContainsString('FALTA EL DATO: Coste total', $files['LEEME.txt']);
    }

    public function test_signed_documents_replace_the_generated_forms(): void
    {
        $procedure = $this->procedure('ibi_bonus', ['filed_by_representative' => true]);
        $this->attach($procedure, 'official_form', 'firmado.pdf');
        $this->attach($procedure, 'representation', 'poder.pdf');

        $names = array_keys($this->package($procedure));

        $this->assertSame(['01-modelo-339-firmado.pdf', '02-acreditacion-de-la-representacion.pdf'], array_slice($names, 0, 2));
        $this->assertStringNotContainsString('sin-firmar', implode(' ', $names));
    }

    public function test_package_is_refused_when_a_stored_file_is_missing_and_for_viewers(): void
    {
        $procedure = $this->procedure('ibi_bonus');
        $this->attach($procedure, 'invoice', 'factura.pdf');
        Storage::disk(config('filesystems.private'))->delete($procedure->attachments()->sole()->path);
        $url = route('installations.municipal-procedures.package', [$this->installation, $procedure]);

        $this->actingAs($this->user)->get($url)->assertRedirect(route('installations.municipal-procedures.index', $this->installation))
            ->assertInertiaFlash('toast.type', 'error');

        $this->actingAs(User::factory()->create(['role' => 'technician']))->get($url)->assertForbidden();
    }
}
