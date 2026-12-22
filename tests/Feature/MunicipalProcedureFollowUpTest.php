<?php

namespace Tests\Feature;

use App\Mail\MunicipalSignatureRequestMail;
use App\Models\CompanyProfile;
use App\Models\HrCalendarHoliday;
use App\Models\Installation;
use App\Models\MunicipalProcedure;
use App\Models\MunicipalSignatureRequest;
use App\Models\Person;
use App\Models\User;
use App\Services\MunicipalProcedures\AdministrativeDeadline;
use App\Services\MunicipalProcedures\MunicipalProcedureSavings;
use App\Services\MunicipalProcedures\MunicipalRequirementAnswer;
use App\Services\MunicipalProcedures\MunicipalSignatureRequests;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MunicipalProcedureFollowUpTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Installation $installation;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.private'));
        $this->user = User::factory()->create(['role' => 'admin']);
        $customer = Person::create(['category' => 'customer', 'first_name' => 'Íñigo', 'last_name' => 'Muñoz', 'tax_id' => '12345678Z', 'email' => 'titular@example.test', 'address_line_1' => 'Calle Larios 1', 'city' => 'Málaga']);
        CompanyProfile::firstOrNew()->fill(['legal_name' => 'AREVANTES, S.L.', 'tax_id' => 'B00000000', 'address' => 'Calle Empresa 1'])->save();
        $this->installation = Installation::create(['person_id' => $customer->id, 'service_type' => 'solar', 'status' => 'active', 'project_reference' => 'MUN-2', 'site_address_line_1' => 'Calle Larios', 'site_city' => 'Málaga', 'cadastral_reference' => '9872023VH5797S0001WX']);
    }

    private function procedure(string $type, array $data = [], string $status = 'draft', array $attributes = []): MunicipalProcedure
    {
        return $this->installation->municipalProcedures()->create(['municipality' => 'malaga', 'type' => $type, 'status' => $status, 'data' => $data] + $attributes);
    }

    private function savings(MunicipalProcedure $procedure, string $today): ?array
    {
        return app(MunicipalProcedureSavings::class)->for($procedure->fresh(), CarbonImmutable::parse($today));
    }

    public function test_icio_saving_uses_the_ordinance_rate_and_bonus_and_never_guesses_the_base(): void
    {
        $procedure = $this->procedure('icio_bonus', ['grid_connected' => true, 'installation_mandatory' => false, 'budget_amount' => '10000.00']);

        $savings = $this->savings($procedure, '2026-12-19');
        $this->assertSame('estimated', $savings['status']);
        $this->assertSame([380.0, 361.0, 19.0], [$savings['quota'], $savings['saving'], $savings['payable']]);

        $procedure->update(['data' => ['grid_connected' => true, 'installation_mandatory' => false, 'budget_amount' => null]]);
        $this->assertSame(['status' => 'missing', 'missing' => ['Presupuesto de la instalación bonificada (sin IVA)']], array_intersect_key($this->savings($procedure, '2026-12-19'), ['status' => 1, 'missing' => 1]));

        $procedure->update(['data' => ['grid_connected' => false, 'budget_amount' => '10000.00']]);
        $blocked = $this->savings($procedure, '2026-12-19');
        $this->assertSame('blocked', $blocked['status']);
        $this->assertArrayNotHasKey('saving', $blocked);
    }

    public function test_ibi_saving_covers_only_the_years_still_reachable_and_respects_the_annual_cap(): void
    {
        $data = ['cadastral_use_dwelling' => true, 'installation_date' => '2026-06-01', 'installation_cost' => '5000.00', 'ibi_annual_quota' => '600.00'];
        $procedure = $this->procedure('ibi_bonus', $data);

        $january = $this->savings($procedure, '2027-01-15');
        $this->assertSame([90.0, 270.0, false], [$january['annual_saving'], $january['saving'], $january['capped']]);
        $this->assertSame([2027, 2028, 2029], array_column($january['years'], 'year'));

        // Después del 31 de enero se pierde el ejercicio en curso.
        $february = $this->savings($procedure, '2027-02-01');
        $this->assertSame([2028, 2029], array_column($february['years'], 'year'));
        $this->assertSame([2027], $february['lost_years']);
        $this->assertSame(180.0, $february['saving']);

        $procedure->update(['data' => ['ibi_annual_quota' => '100000.00', 'installation_cost' => '1000.00'] + $data]);
        $capped = $this->savings($procedure, '2027-01-15');
        $this->assertTrue($capped['capped']);
        $this->assertSame(330.0, $capped['annual_saving']);

        $procedure->update(['data' => ['ibi_annual_quota' => null] + $data]);
        $this->assertSame(['Cuota íntegra anual del IBI (último recibo)'], $this->savings($procedure, '2027-01-15')['missing']);

        $procedure->update(['data' => ['cadastral_use_dwelling' => false] + $data]);
        $this->assertSame('blocked', $this->savings($procedure, '2027-01-15')['status']);
    }

    public function test_requirement_deadline_counts_business_days_from_the_day_after_notification(): void
    {
        HrCalendarHoliday::create(['holiday_date' => '2026-12-08', 'name' => 'Inmaculada Concepción']);
        HrCalendarHoliday::create(['holiday_date' => '2026-12-25', 'name' => 'Navidad']);
        $procedure = $this->procedure('works_declaration', [], 'submitted', ['registry_number' => 'REG-1', 'submitted_on' => '2026-11-20']);
        $url = route('installations.municipal-procedures.transition', [$this->installation, $procedure]);

        // Notificado el viernes 4: el lunes 7 es el primer día y el martes 8 es festivo.
        $this->actingAs($this->user)->patch($url, ['action' => 'requirement', 'requirement_notified_on' => '2026-12-04', 'note' => 'Aportar la nota simple.'])
            ->assertSessionHasNoErrors();
        $procedure->refresh();
        $this->assertSame('2026-12-21', $procedure->requirement_due_on->toDateString());
        $this->assertSame(10, $procedure->requirement_business_days);

        $this->actingAs($this->user)->get(route('installations.municipal-procedures.index', $this->installation))
            ->assertInertia(fn (Assert $page) => $page
                ->where('procedures.0.requirement.calendar.due_on', '2026-12-21')
                ->where('procedures.0.requirement.calendar.holidays.0.name', 'Inmaculada Concepción')
                ->where('procedures.0.requirement.calendar.years_without_holidays', []));

        // Contestado y vuelto a requerir con la fecha que fija el propio escrito.
        $this->actingAs($this->user)->patch($url, ['action' => 'answer', 'note' => 'Aportada.'])->assertSessionHasNoErrors();
        $this->assertNull($procedure->fresh()->requirement_notified_on);
        $this->actingAs($this->user)->patch($url, ['action' => 'requirement', 'requirement_notified_on' => '2026-12-10', 'requirement_due_on' => '2027-01-15', 'note' => 'Alegaciones.'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2027-01-15', $procedure->fresh()->requirement_due_on->toDateString());
        $this->assertNull($procedure->fresh()->requirement_business_days);

        $this->actingAs($this->user)->patch($url, ['action' => 'answer', 'note' => 'Aportada.']);
        $this->actingAs($this->user)->patch($url, ['action' => 'requirement', 'note' => 'Sin fecha.'])
            ->assertSessionHasErrors('requirement_notified_on');
    }

    public function test_requirement_deadline_warns_when_a_year_has_no_holidays_loaded(): void
    {
        $result = app(AdministrativeDeadline::class)->addBusinessDays(CarbonImmutable::parse('2026-12-28'), 10);

        $this->assertSame('2027-01-11', $result['due_on']);
        $this->assertSame([2026, 2027], $result['years_without_holidays']);
    }

    public function test_requirement_answer_lists_only_documents_added_after_the_requirement(): void
    {
        $procedure = $this->procedure('works_declaration', ['filed_by_representative' => true], 'submitted', ['registry_number' => 'REG-1', 'submitted_on' => '2026-11-20']);
        $answerUrl = route('installations.municipal-procedures.requirement-answer', [$this->installation, $procedure]);
        $attach = fn (string $kind, string $name) => $this->actingAs($this->user)->post(route('installations.municipal-procedures.attachments.store', [$this->installation, $procedure]), [
            'kind' => $kind, 'file' => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n{$name}\n%%EOF"),
        ])->assertSessionHasNoErrors();

        $attach('photo', 'foto-inicial.pdf');
        $this->actingAs($this->user)->get($answerUrl)->assertNotFound();

        $this->travel(1)->minutes();
        $this->actingAs($this->user)->patch(route('installations.municipal-procedures.transition', [$this->installation, $procedure]), [
            'action' => 'requirement', 'requirement_notified_on' => '2026-12-04', 'note' => 'Aportar la nota simple registral.',
        ])->assertSessionHasNoErrors();
        $this->travel(1)->minutes();
        $attach('requirement', 'requerimiento.pdf');
        $attach('land_registry', 'nota-simple.pdf');

        $summary = app(MunicipalRequirementAnswer::class)->summary($procedure->fresh());
        $this->assertSame('Aportar la nota simple registral.', $summary['content']);
        $this->assertSame(['nota-simple.pdf'], array_column($summary['documents'], 'name'));

        $this->actingAs($this->user)->get($answerUrl)->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_client_downloads_and_returns_the_signed_forms_through_a_link(): void
    {
        $procedure = $this->procedure('ibi_bonus', ['filed_by_representative' => true]);
        $this->actingAs($this->user)->post(route('installations.municipal-procedures.signature-requests.store', [$this->installation, $procedure]), ['channel' => 'link'])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('signature_link.procedure_id', $procedure->id);
        $this->assertSame(['official_form', 'representation'], MunicipalSignatureRequest::sole()->documents);

        // Un enlace nuevo sustituye al anterior.
        ['url' => $url] = app(MunicipalSignatureRequests::class)->create($procedure->fresh(), 'link', null, $this->user);
        $this->assertSame(['superseded', 'pending'], MunicipalSignatureRequest::orderBy('id')->pluck('status')->all());
        $token = basename($url);

        auth()->logout();
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('shared/municipal-signature')
            ->where('documents.0.received', false)
            ->where('completed', false));
        $this->get(route('municipal-signatures.download', [$token, 'official_form']))->assertOk()->assertHeader('content-type', 'application/pdf');

        $upload = fn (string $kind, string $name, string $content = "%PDF-1.4\nfirmado\n%%EOF") => $this->post(route('municipal-signatures.upload', [$token, $kind]), [
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ]);
        $upload('official_form', 'modelo.jpg', 'no es un pdf')->assertSessionHasErrors('file');
        $upload('official_form', 'modelo-339-firmado.pdf')->assertSessionHasNoErrors();
        $upload('official_form', 'otra-vez.pdf', "%PDF-1.4\notra\n%%EOF")->assertSessionHasErrors('file');
        $upload('representation', 'representacion-firmada.pdf', "%PDF-1.4\nrep\n%%EOF")->assertSessionHasNoErrors();

        $signature = MunicipalSignatureRequest::latest('id')->first();
        $this->assertSame('completed', $signature->status);
        $this->assertSame(2, $procedure->attachments()->whereNull('uploaded_by')->where('signature_request_id', $signature->id)->count());
        $this->assertSame(['signature_completed', 'signed_uploaded', 'signed_uploaded', 'signature_requested', 'signature_requested'], $procedure->events()->pluck('type')->all());
        $this->get(route('municipal-signatures.download', [$token, 'official_form']))->assertNotFound();
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('completed', true));
    }

    public function test_signature_links_are_sent_by_email_revoked_and_limited_to_open_procedures(): void
    {
        Mail::fake();
        $procedure = $this->procedure('ibi_bonus', ['filed_by_representative' => false]);
        $store = route('installations.municipal-procedures.signature-requests.store', [$this->installation, $procedure]);

        $this->actingAs($this->user)->post($store, ['channel' => 'email'])->assertSessionHasErrors('recipient_email');
        $this->actingAs($this->user)->post($store, ['channel' => 'email', 'recipient_email' => 'titular@example.test'])->assertSessionHasNoErrors();
        Mail::assertSent(MunicipalSignatureRequestMail::class, fn ($mail) => $mail->hasTo('titular@example.test') && $mail->documents === ['Modelo 339 firmado']);
        $signature = MunicipalSignatureRequest::sole();
        $this->assertSame(['sent', ['official_form']], [$signature->status, $signature->documents]);

        $viewer = User::factory()->create(['role' => 'technician']);
        $this->actingAs($viewer)->post($store, ['channel' => 'link'])->assertForbidden();

        $this->actingAs($this->user)->delete(route('installations.municipal-procedures.signature-requests.destroy', [$this->installation, $procedure, $signature]))->assertSessionHasNoErrors();
        $this->assertSame('revoked', $signature->fresh()->status);

        ['url' => $url] = app(MunicipalSignatureRequests::class)->create($procedure->fresh(), 'link', null, $this->user);
        $this->travel(MunicipalSignatureRequests::EXPIRES_DAYS + 1)->days();
        auth()->logout();
        $this->get($url)->assertStatus(410)->assertInertia(fn (Assert $page) => $page->component('shared/municipal-signature')
            ->where('unavailable', 'Este enlace ha caducado o ya no está activo. Pide uno nuevo a quien te lo envió.')
            ->missing('documents'));
        $this->get($url.'/official_form')->assertStatus(410);
        $this->get(route('municipal-signatures.show', str_repeat('x', 64)))->assertNotFound();

        $submitted = $this->procedure('icio_bonus', [], 'submitted');
        $this->actingAs($this->user)->post(route('installations.municipal-procedures.signature-requests.store', [$this->installation, $submitted]), ['channel' => 'link'])
            ->assertSessionHasErrors('channel');
    }
}
