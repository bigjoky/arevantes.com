<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\MunicipalProcedure;
use App\Models\User;
use App\Services\MunicipalProcedures\MunicipalProcedureChecklist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MunicipalProcedureAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private MunicipalProcedure $procedure;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.private'));
        $this->user = User::factory()->create(['role' => 'admin']);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'active', 'site_address_line_1' => 'Calle Larios', 'site_city' => 'Málaga']);
        $this->procedure = $installation->municipalProcedures()->create(['municipality' => 'malaga', 'type' => 'works_declaration', 'status' => 'draft', 'data' => []]);
    }

    private function pdf(string $name = 'nota.pdf', string $content = 'uno'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n{$content}\n%%EOF");
    }

    private function upload(string $kind, UploadedFile $file)
    {
        return $this->actingAs($this->user)->post(route('installations.municipal-procedures.attachments.store', [$this->procedure->installation_id, $this->procedure]), compact('kind', 'file'));
    }

    private function check(string $key): array
    {
        return collect(app(MunicipalProcedureChecklist::class)->for($this->procedure->fresh()))->firstWhere('key', $key);
    }

    public function test_attached_document_completes_its_requirement_and_is_logged(): void
    {
        $this->assertSame('manual', $this->check('land_registry')['status']);

        $this->upload('land_registry', $this->pdf())->assertSessionHasNoErrors();

        $this->assertSame('ok', $this->check('land_registry')['status']);
        $this->assertStringContainsString('nota.pdf', $this->check('land_registry')['detail']);
        $attachment = $this->procedure->attachments()->sole();
        Storage::disk(config('filesystems.private'))->assertExists($attachment->path);
        $this->assertSame('attached', $this->procedure->events()->first()->type);

        $this->get(route('installations.municipal-procedures.attachments.show', [$this->procedure->installation_id, $this->procedure, $attachment]))
            ->assertOk()->assertDownload('nota.pdf');

        $this->delete(route('installations.municipal-procedures.attachments.destroy', [$this->procedure->installation_id, $this->procedure, $attachment]))->assertSessionHasNoErrors();
        Storage::disk(config('filesystems.private'))->assertMissing($attachment->path);
        $this->assertSame('manual', $this->check('land_registry')['status']);
        $this->assertSame('detached', $this->procedure->events()->first()->type);
    }

    public function test_duplicates_wrong_kinds_and_unsafe_files_are_rejected_without_leaving_files(): void
    {
        $this->upload('land_registry', $this->pdf());
        $this->upload('photo', $this->pdf('copia.pdf'))->assertSessionHasErrors('file');
        $this->upload('sharing_agreement', $this->pdf('otro.pdf', 'dos'))->assertSessionHasErrors('kind');
        $this->upload('photo', UploadedFile::fake()->createWithContent('script.php', '<?php'))->assertSessionHasErrors('file');

        $this->assertSame(1, $this->procedure->attachments()->count());
        $this->assertCount(1, Storage::disk(config('filesystems.private'))->allFiles());
    }

    public function test_archived_procedures_keep_their_documents_unchanged(): void
    {
        $this->upload('land_registry', $this->pdf());
        $this->procedure->update(['status' => 'archived']);
        $attachment = $this->procedure->attachments()->sole();

        $this->upload('photo', $this->pdf('foto.pdf', 'dos'))->assertSessionHasErrors('file');
        $this->delete(route('installations.municipal-procedures.attachments.destroy', [$this->procedure->installation_id, $this->procedure, $attachment]))->assertSessionHasErrors('file');
        Storage::disk(config('filesystems.private'))->assertExists($attachment->path);
    }

    public function test_access_is_limited_to_managers_and_the_owning_procedure(): void
    {
        $this->upload('land_registry', $this->pdf());
        $attachment = $this->procedure->attachments()->sole();
        $other = $this->procedure->installation->municipalProcedures()->create(['municipality' => 'malaga', 'type' => 'icio_bonus', 'status' => 'draft', 'data' => []]);

        $this->get(route('installations.municipal-procedures.attachments.show', [$this->procedure->installation_id, $other, $attachment]))->assertNotFound();

        $viewer = User::factory()->create(['role' => 'technician']);
        $this->assertFalse($viewer->can('manage-installations'));
        $this->actingAs($viewer)->get(route('installations.municipal-procedures.attachments.show', [$this->procedure->installation_id, $this->procedure, $attachment]))->assertForbidden();
    }

    public function test_a_project_with_municipal_procedures_is_not_deleted_and_keeps_its_files(): void
    {
        $this->upload('land_registry', $this->pdf());

        $this->withExceptionHandling()->actingAs($this->user)
            ->delete(route('installations.destroy', $this->procedure->installation_id))->assertSessionHasErrors('project');

        $this->assertModelExists($this->procedure);
        $this->assertDatabaseCount('municipal_procedure_attachments', 1);
        $this->assertCount(1, Storage::disk(config('filesystems.private'))->allFiles());
    }
}
