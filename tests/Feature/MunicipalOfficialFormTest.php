<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\Installation;
use App\Models\MunicipalProcedure;
use App\Models\Person;
use App\Models\User;
use App\Support\Pdf\AcroFormFiller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MunicipalOfficialFormTest extends TestCase
{
    use RefreshDatabase;

    private function procedure(string $type, array $data): MunicipalProcedure
    {
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Íñigo', 'last_name' => 'Muñoz (hijo)', 'tax_id' => '12345678Z', 'phone' => '600111222', 'email' => 'titular@example.test', 'address_line_1' => 'Calle Larios 1', 'city' => 'Málaga', 'province_state' => 'Málaga', 'postal_code' => '29005']);

        return Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'status' => 'active', 'project_reference' => 'MUN-1', 'site_address_line_1' => 'Calle Larios', 'site_street_number' => '1', 'site_city' => 'Málaga', 'cadastral_reference' => '9872023VH5797S0001WX', 'system_power_kw' => 4.5])
            ->municipalProcedures()->create(['municipality' => 'malaga', 'type' => $type, 'status' => 'draft', 'data' => $data]);
    }

    private function form(MunicipalProcedure $procedure): string
    {
        return $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('installations.municipal-procedures.form', [$procedure->installation_id, $procedure]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    }

    /** Valor escrito en un campo, o null si sigue en blanco. */
    private function value(string $pdf, string $field): ?string
    {
        // Se busca por objetos: una sola expresión sobre todo el PDF agota la pila del JIT de PCRE.
        $name = '/T ('.mb_convert_encoding($field, 'Windows-1252', 'UTF-8').')';
        $objects = array_filter(explode('endobj', $pdf), fn (string $object) => str_contains($object, $name));
        $object = end($objects);
        $this->assertNotFalse($object, $field);

        return preg_match('/\/V <FEFF([0-9A-F]*)>/', $object, $value) ? mb_convert_encoding(hex2bin($value[1]), 'UTF-8', 'UTF-16BE') : (preg_match('/\/V \/(\S+)/', $object, $state) ? $state[1] : null);
    }

    public function test_model_339_is_filled_and_leaves_consent_bank_and_signature_fields_blank(): void
    {
        $procedure = $this->procedure('ibi_bonus', ['filed_by_representative' => false]);
        foreach (['invoice', 'payment_proof'] as $kind) {
            $procedure->attachments()->create(['kind' => $kind, 'original_name' => $kind.'.pdf', 'path' => $kind, 'mime_type' => 'application/pdf', 'size' => 1, 'file_hash' => hash('sha256', $kind)]);
        }
        $pdf = $this->form($procedure);

        $this->assertSame('12345678Z', $this->value($pdf, 'DNI'));
        $this->assertSame('Muñoz (hijo)', $this->value($pdf, 'APELLIDOS'));
        $this->assertSame('Íñigo', $this->value($pdf, 'NOMBRE'));
        $this->assertSame('9872023VH5797S0001WX', $this->value($pdf, 'NUMRECUTM'));
        $this->assertSame('S#ED', $this->value($pdf, 'SELEC1'));
        $this->assertNull($this->value($pdf, 'SELEC2'));
        foreach (['TELEFONO', 'EMAIL', 'IBAN1', 'DNITIT', 'DIAFIRMA', 'AÑOFIRMA', 'NOMBREFIRMA', 'DNIR'] as $blank) {
            $this->assertNull($this->value($pdf, $blank), $blank);
        }
        $this->assertStringStartsWith(file_get_contents(resource_path('forms/malaga/modelo-339-v13.pdf'), length: 300000), $pdf);
    }

    public function test_general_request_states_only_known_facts(): void
    {
        $partial = $this->value($this->form($this->procedure('icio_bonus', [])), 'EXPONE');
        $this->assertStringContainsString('4,5 kW', $partial);
        $this->assertStringNotContainsString('conectada a la red', $partial);
        $this->assertStringNotContainsString('no es obligatoria', $partial);

        CompanyProfile::firstOrNew()->fill(['legal_name' => 'AREVANTES, S.L.', 'tax_id' => 'B00000000', 'address' => 'Calle Empresa 1'])->save();
        $pdf = $this->form($this->procedure('icio_bonus', ['filed_by_representative' => true, 'budget_amount' => '5400.00', 'grid_connected' => true, 'installation_mandatory' => false, 'approval_body' => 'Junta de Andalucía']));
        $statement = $this->value($pdf, 'EXPONE');
        $this->assertStringContainsString('5.400,00 €', $statement);
        $this->assertStringContainsString('conectada a la red', $statement);
        $this->assertStringContainsString('artículo 8.1.b', $this->value($pdf, 'SOLICITA'));
        $this->assertSame('B00000000', $this->value($pdf, 'DNI R'));
        $this->assertNull($this->value($pdf, 'EMAIL R'));
    }

    public function test_works_declaration_has_no_fillable_form_because_it_is_filed_online(): void
    {
        $procedure = $this->procedure('works_declaration', []);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('installations.municipal-procedures.form', [$procedure->installation_id, $procedure]))->assertNotFound();
    }

    public function test_cross_reference_offsets_point_to_the_written_objects(): void
    {
        $pdf = (new AcroFormFiller(resource_path('forms/malaga/solicitud-general-v18.pdf')))->fill(['DNI' => '12345678Z', 'EXPONE' => str_repeat('Texto largo con eñes. ', 200)]);

        preg_match('/startxref\n(\d+)\n%%EOF\n$/', $pdf, $start);
        $this->assertSame('xref', substr($pdf, (int) $start[1], 4));
        preg_match_all('/(\d+) 1\n(\d{10}) 00000 n/', substr($pdf, (int) $start[1]), $entries, PREG_SET_ORDER);
        $this->assertCount(4, $entries);
        foreach ($entries as [, $number, $offset]) {
            $this->assertStringStartsWith($number.' 0 obj', substr($pdf, (int) $offset, 20));
        }
    }
}
