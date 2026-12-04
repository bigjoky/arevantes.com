<?php

namespace Tests\Feature;

use App\Models\EconomicReview;
use App\Models\Installation;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\EconomicReview\DocumentReview;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class EconomicReviewTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $extra = []): array
    {
        return array_merge(['operation_key' => (string) Str::uuid(), 'type' => 'in', 'effective_date' => '2026-01-02', 'amount' => '120.50', 'concept' => 'DEMO-CTRL01 entrada', 'third_party' => 'DEMO-CTRL01 tercero', 'method' => 'cash', 'document_status' => 'pending', 'status' => 'documentation', 'needs_correction' => false, 'installation_id' => null, 'linked_type' => null, 'linked_id' => null, 'document_reference' => null, 'notes' => null, 'review_reason' => null], $extra);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_can_register_view_filter_and_review_with_history(): void
    {
        $this->actingAs($this->admin());
        $installation = Installation::create(['project_reference' => 'DEMO-CTRL01', 'service_type' => 'solar', 'status' => 'planned', 'site_address_line_1' => 'DEMO-CTRL01 calle ficticia']);
        $data = $this->payload(['installation_id' => $installation->id]);
        $this->post('/administration/economic-review', $data)->assertRedirect();
        $m = EconomicReview::firstOrFail();
        $this->get('/administration/economic-review')->assertOk();
        $this->get('/administration/economic-review/'.$m->id)->assertOk();
        $this->post('/administration/economic-review/'.$m->id, [...$data, 'version' => 1, 'status' => 'accounting', 'needs_correction' => true, 'review_reason' => 'DEMO-CTRL01 revisar tratamiento'])->assertRedirect();
        $this->assertDatabaseHas('economic_reviews', ['id' => $m->id, 'status' => 'accounting', 'version' => 2, 'reviewed_by' => auth()->id()]);
        $this->assertDatabaseCount('economic_review_events', 2);
        $this->post('/administration/economic-review/'.$m->id, [...$data, 'version' => 1, 'review_reason' => 'Edición antigua'])->assertSessionHasErrors('version');
        $this->get('/administration/economic-review?type=out')->assertOk();
    }

    public function test_regularization_discard_and_link_require_evidence(): void
    {
        $this->actingAs($this->admin());
        $this->post('/administration/economic-review', $this->payload(['status' => 'regularized']))->assertSessionHasErrors('review_reason');
        $this->post('/administration/economic-review', $this->payload(['status' => 'discarded']))->assertSessionHasErrors('review_reason');
        $this->post('/administration/economic-review', $this->payload(['linked_type' => 'expense', 'linked_id' => 999999]))->assertSessionHasErrors('linked_id');
        $this->post('/administration/economic-review', $this->payload(['status' => 'regularized', 'review_reason' => 'DEMO-CTRL01 decisión documentada: corregir por circuito oficial']))->assertSessionHasErrors('review_reason');
        $this->assertDatabaseCount('economic_reviews', 0);
    }

    public function test_duplicate_and_resubmit_do_not_create_extra_records(): void
    {
        $this->actingAs($this->admin());
        $data = $this->payload();
        $this->post('/administration/economic-review', $data)->assertRedirect();
        $this->post('/administration/economic-review', $data)->assertRedirect();
        $this->post('/administration/economic-review', [...$data, 'operation_key' => (string) Str::uuid()])->assertSessionHasErrors('concept');
        $this->assertDatabaseCount('economic_reviews', 1);
        $this->assertDatabaseCount('economic_review_events', 1);
    }

    public function test_all_routes_are_admin_only_and_delete_is_unavailable(): void
    {
        $this->actingAs($this->admin());
        $this->post('/administration/economic-review', $this->payload())->assertRedirect();
        $id = EconomicReview::firstOrFail()->id;
        $this->actingAs(User::factory()->create(['role' => 'commercial']));
        foreach (['/administration/economic-review', '/administration/economic-review/create', "/administration/economic-review/$id", "/administration/economic-review/$id/attachments/1"] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/administration/economic-review', $this->payload())->assertForbidden();
        $this->post('/administration/economic-review/'.$id, $this->payload())->assertForbidden();
        $this->delete('/administration/economic-review/'.$id)->assertStatus(405);
    }

    public function test_private_attachment_and_validation(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin());
        $this->post('/administration/economic-review', $this->payload(['amount' => '-1', 'effective_date' => '2999-01-01']))->assertSessionHasErrors(['amount', 'effective_date']);
        $this->post('/administration/economic-review', $this->payload(['attachment' => UploadedFile::fake()->image('DEMO-CTRL01.png')]))->assertRedirect();
        $a = DB::table('economic_review_attachments')->first();
        Storage::disk('local')->assertExists($a->path);
        $this->get('/administration/economic-review/'.$a->economic_review_id.'/attachments/'.$a->id)->assertOk();
        $this->get('/administration/economic-review/'.$a->economic_review_id.'/attachments/9999')->assertNotFound();
    }

    public function test_pdf_attachment_update_is_private_scoped_and_safe_to_retry(): void
    {
        // Real PDF bytes and authenticated HTTP-kernel requests; isolated database/disk.
        $this->assertSame(storage_path('app/private'), config('filesystems.disks.local.root'));
        Storage::fake('local');
        $admin = $this->admin();
        $this->actingAs($admin);
        $data = $this->payload();
        $this->post('/administration/economic-review', $data)->assertRedirect();
        $movement = EconomicReview::firstOrFail();
        $pdf = new Dompdf;
        $pdf->loadHtml('<h1>DEMO-CTRL01</h1><p>Justificante sintetico. Sin valor fiscal.</p>');
        $pdf->render();
        $bytes = $pdf->output();
        $upload = fn () => UploadedFile::fake()->createWithContent('DEMO-CTRL01-prueba.pdf', $bytes);
        $review = [...$data, 'version' => 1, 'review_reason' => 'DEMO-CTRL01 prueba de adjunto privado'];
        $url = '/administration/economic-review/'.$movement->id;
        $this->post($url, [...$review, 'attachment' => $upload()])->assertSessionHasNoErrors()->assertRedirect($url);
        $a = DB::table('economic_review_attachments')->sole();
        $this->assertSame($movement->id, $a->economic_review_id);
        $this->assertSame(hash('sha256', $bytes), $a->sha256);
        $this->assertSame($bytes, Storage::disk('local')->get($a->path));
        $download = $url.'/attachments/'.$a->id;
        $this->get($download)->assertOk()->assertDownload('DEMO-CTRL01-prueba.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/storage/'.$a->path)->assertForbidden();
        $this->get('/storage/private/'.$a->path)->assertForbidden();
        $this->post($url, [...$review, 'attachment' => $upload()])->assertSessionHasErrors('version');
        $this->assertDatabaseCount('economic_review_attachments', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('economic_review_events', 2);
        $this->post('/administration/economic-review', $this->payload(['concept' => 'DEMO-CTRL01 otro movimiento']))->assertRedirect();
        $other = EconomicReview::latest('id')->firstOrFail();
        $this->get('/administration/economic-review/'.$other->id.'/attachments/'.$a->id)->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'commercial']));
        $this->get($download)->assertForbidden();
        $this->post($url, [...$review, 'version' => 2, 'attachment' => $upload()])->assertForbidden();
        $this->assertDatabaseCount('economic_review_attachments', 1);
    }

    private function invoice($installation = null, string $amount = '120.50')
    {
        return SalesDocument::withoutEvents(fn () => SalesDocument::create(['type' => 'invoice', 'number' => 'DEMO-CTRL02-'.Str::uuid(), 'status' => 'issued', 'issue_date' => '2026-01-02', 'subtotal' => $amount, 'tax_amount' => 0, 'customer_snapshot' => [], 'amount' => $amount, 'paid_amount' => 0, 'installation_id' => $installation]));
    }

    public function test_verified_flow_dashboard_and_document_change_invalidation(): void
    {
        $this->actingAs($this->admin());
        $invoice = $this->invoice();
        $data = $this->payload(['linked_type' => 'sale', 'linked_id' => $invoice->id, 'document_status' => 'invoice', 'review_reason' => 'DEMO-CTRL02 tercero e importe revisados']);
        $official = DB::table('journal_entries')->count();
        $this->post('/administration/economic-review', $data)->assertSessionHasNoErrors()->assertRedirect();
        $m = EconomicReview::firstOrFail();
        $url = '/administration/economic-review/'.$m->id;
        $this->assertFalse(app(DocumentReview::class)->inspect($m)['reconciliation']);
        $this->post($url, [...$data, 'version' => 1, 'confirm_stage' => 'reconciliation'])->assertSessionHasErrors('confirm_stage');
        foreach (['documentation', 'reconciliation', 'accounting', 'regularization'] as $i => $stage) {
            $this->post($url, [...$data, 'version' => $i + 1, 'confirm_stage' => $stage, 'status' => $stage === 'regularization' ? 'regularized' : 'accounting'])->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->assertTrue(app(DocumentReview::class)->inspect($m->fresh())['regularization']);
        $this->get('/administration/economic-review?bucket=accredited')->assertInertia(fn ($page) => $page->component('economic-review/index')->where('dashboard.stages.4.count', 1)->where('dashboard.stages.4.total', 1)->has('rows.data', 1)->etc());
        $this->assertSame($official, DB::table('journal_entries')->count());
        $this->assertSame('120.50', $invoice->fresh()->amount);
        $invoice->update(['amount' => '121.50']);
        $this->assertFalse(app(DocumentReview::class)->inspect($m->fresh())['regularization']);
        $this->get('/administration/economic-review?bucket=discrepancy')->assertInertia(fn ($page) => $page->where('dashboard.stages.4.count', 0)->has('rows.data', 1)->etc());
    }

    public function test_incompatible_documents_differences_and_period_filter(): void
    {
        $this->actingAs($this->admin());
        $installation = Installation::create(['project_reference' => 'DEMO-CTRL02', 'service_type' => 'solar', 'status' => 'planned', 'site_address_line_1' => 'Prueba']);
        $invoice = $this->invoice();
        $this->post('/administration/economic-review', $this->payload(['installation_id' => $installation->id, 'linked_type' => 'sale', 'linked_id' => $invoice->id]))->assertSessionHasErrors('linked_id');
        $this->post('/administration/economic-review', $this->payload(['type' => 'out', 'linked_type' => 'sale', 'linked_id' => $invoice->id]))->assertSessionHasErrors('linked_id');
        $data = $this->payload(['document_status' => 'invoice', 'amount' => '125.00', 'linked_type' => 'sale', 'linked_id' => $invoice->id, 'review_reason' => 'DEMO-CTRL02 diferencia pendiente']);
        $this->post('/administration/economic-review', $data)->assertSessionHasNoErrors()->assertRedirect();
        $m = EconomicReview::firstOrFail();
        $url = '/administration/economic-review/'.$m->id;
        $this->get($url)->assertInertia(fn ($page) => $page->where('verification.document.difference', 4.5)->etc());
        $this->post($url, [...$data, 'version' => 1, 'confirm_stage' => 'documentation'])->assertSessionHasNoErrors();
        $this->post($url, [...$data, 'version' => 2, 'confirm_stage' => 'reconciliation'])->assertSessionHasErrors('confirm_stage');
        $this->get('/administration/economic-review?from=2026-02-01')->assertInertia(fn ($page) => $page->where('dashboard.stages.0.total', 0)->where('summary.count', 0)->etc());
        $this->actingAs(User::factory()->create(['role' => 'commercial']));
        $this->get('/administration/economic-review')->assertForbidden()->assertDontSee('dashboard.stages')->assertDontSee('DEMO-CTRL02');
        $response = $this->get('/administration/economic-review', ['X-Inertia' => 'true']);
        $this->assertContains($response->status(), [403, 409]);
        $response->assertDontSee('dashboard.stages')->assertDontSee('DEMO-CTRL02');
    }
}
