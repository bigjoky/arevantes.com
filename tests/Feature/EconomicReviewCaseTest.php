<?php

namespace Tests\Feature;

use App\Models\EconomicReview;
use App\Models\EconomicReviewCase;
use App\Models\EconomicReviewCaseEvidence;
use App\Models\Installation;
use App\Models\JournalEntry;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\EconomicReview\CaseWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class EconomicReviewCaseTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/administration/economic-review/cases';

    private function admin(): User
    {
        $u = User::factory()->create(['role' => 'admin']);
        $this->actingAs($u);

        return $u;
    }

    private function movement(array $extra = []): EconomicReview
    {
        $this->post('/administration/economic-review', array_replace(['operation_key' => (string) Str::uuid(), 'type' => 'in', 'effective_date' => today()->toDateString(), 'amount' => '120.50', 'concept' => 'DEMO-CTRL04 '.Str::uuid(), 'third_party' => 'DEMO-CTRL04 tercero', 'method' => 'transfer', 'document_status' => 'pending', 'status' => 'documentation', 'needs_correction' => false], $extra))->assertSessionHasNoErrors();

        return EconomicReview::latest('id')->firstOrFail();
    }

    private function opening(array $ids): array
    {
        return ['action_key' => (string) Str::uuid(), 'kind' => 'income', 'movement_ids' => $ids, 'responsible_id' => auth()->id(), 'description' => 'DEMO-CTRL04 investigar documentación pendiente', 'pending_documents' => 'Factura y referencia contable'];
    }

    private function open(array $ids): EconomicReviewCase
    {
        $this->post(self::BASE, $this->opening($ids))->assertSessionHasNoErrors()->assertRedirect();

        return EconomicReviewCase::latest('id')->firstOrFail();
    }

    private function data(EconomicReviewCase $c, string $action, array $extra = []): array
    {
        return [...['action_key' => (string) Str::uuid(), 'version' => $c->fresh()->version, 'action' => $action, 'reason' => 'DEMO-CTRL04 decisión humana motivada'], ...$extra];
    }

    private function transition(EconomicReviewCase $c, string $target)
    {
        return $this->post(self::BASE.'/'.$c->id, $this->data($c, 'transition', ['target' => $target]));
    }

    private function propose(EconomicReviewCase $c)
    {
        return $this->post(self::BASE.'/'.$c->id, $this->data($c, 'proposal', ['proposal_action' => 'request_document', 'amount' => '120.50', 'responsible_id' => auth()->id(), 'recommendation' => 'DEMO-CTRL04 solicitar y revisar documento mediante circuito oficial']));
    }

    private function ready(EconomicReviewCase $c): void
    {
        $this->transition($c, 'analysis')->assertSessionHasNoErrors();
        $this->propose($c)->assertSessionHasNoErrors();
        $this->transition($c, 'approved')->assertSessionHasNoErrors();
        $this->transition($c, 'pending_execution')->assertSessionHasNoErrors();
    }

    private function invoice(bool $posted = true, ?int $installation = null): SalesDocument
    {
        $d = SalesDocument::withoutEvents(fn () => SalesDocument::create(['type' => 'invoice', 'number' => 'DEMO-CTRL04-'.Str::uuid(), 'status' => 'issued', 'issue_date' => today(), 'subtotal' => '120.50', 'tax_amount' => 0, 'customer_snapshot' => [], 'amount' => '120.50', 'paid_amount' => 0, 'installation_id' => $installation]));
        if ($posted) {
            JournalEntry::withoutEvents(fn () => JournalEntry::create(['number' => 'CTRL04-'.substr((string) Str::uuid(), 0, 20), 'entry_date' => today(), 'description' => 'DEMO-CTRL04 asiento sintético aislado', 'status' => 'posted', 'source_type' => $d->getMorphClass(), 'source_id' => $d->id]));
        }

        return $d;
    }

    private function evidence(EconomicReviewCase $c, EconomicReview $m, array $extra = [])
    {
        return $this->post(self::BASE.'/'.$c->id, $this->data($c, 'evidence', ['economic_review_id' => $m->id, ...$extra]));
    }

    public function test_open_relations_idempotency_listing_and_no_source_writes(): void
    {
        $this->admin();
        $a = $this->movement();
        $b = $this->movement(['type' => 'out', 'amount' => '20']);
        $before = EconomicReview::all()->toArray();
        $d = $this->opening([$a->id, $b->id]);
        $this->post(self::BASE, $d)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(self::BASE, $d)->assertSessionHasNoErrors();
        $c = EconomicReviewCase::sole();
        $this->assertMatchesRegularExpression('/^REG-CTRL-\d{4}-\d{5}$/', $c->reference);
        $this->assertDatabaseCount('economic_review_case_movements', 2);
        $this->assertDatabaseCount('economic_review_case_events', 1);
        $this->assertSame($before, EconomicReview::all()->toArray());
        $this->get(self::BASE)->assertInertia(fn ($p) => $p->has('rows.data', 1)->where('statistics.open_amount', 140.5)->etc());
        $this->get(self::BASE.'/'.$c->id)->assertInertia(fn ($p) => $p->has('movements', 2)->has('events', 1)->etc());
        $this->post(self::BASE, [...$d, 'description' => 'Otra petición con igual identificador'])->assertSessionHasErrors('action_key');
        $this->post(self::BASE, [...$this->opening([$a->id]), 'movement_ids' => [$a->id, $a->id]])->assertSessionHasErrors('movement_ids.0');
        $this->delete(self::BASE.'/'.$c->id)->assertStatus(405);
    }

    public function test_full_proposal_approval_correction_and_auditable_reopening(): void
    {
        $this->admin();
        $m = $this->movement();
        $doc = $this->invoice();
        $c = $this->open([$m->id]);
        $protected = DB::table('journal_entries')->get()->toJson();
        $this->transition($c, 'regularized')->assertSessionHasErrors('target');
        $this->propose($c)->assertSessionHasErrors('action');
        $this->ready($c);
        $this->transition($c, 'regularized')->assertSessionHasErrors('target');
        $this->evidence($c, $m, ['linked_type' => 'sale', 'linked_id' => $doc->id])->assertSessionHasNoErrors();
        $this->transition($c, 'regularized')->assertSessionHasNoErrors();
        $this->assertTrue(app(CaseWorkflow::class)->accredited($c->fresh()));
        $this->propose($c)->assertSessionHasErrors('action');
        $this->evidence($c, $m, ['linked_type' => 'sale', 'linked_id' => $doc->id])->assertSessionHasErrors('action');
        $this->transition($c, 'analysis')->assertSessionHasNoErrors();
        $this->assertNull($c->fresh()->closed_at);
        $this->assertDatabaseCount('economic_review_case_events', 8);
        $this->assertSame($protected, DB::table('journal_entries')->get()->toJson());
        $this->assertSame(1, $m->fresh()->version);
    }

    public function test_unposted_mismatched_and_changed_evidence_cannot_regularize(): void
    {
        $this->admin();
        $m = $this->movement();
        $c = $this->open([$m->id]);
        $this->ready($c);
        $doc = $this->invoice(false);
        $this->evidence($c, $m, ['linked_type' => 'sale', 'linked_id' => $doc->id])->assertSessionHasNoErrors();
        $this->transition($c, 'regularized')->assertSessionHasErrors('target');
        $posted = $this->invoice();
        $this->evidence($c, $m, ['linked_type' => 'sale', 'linked_id' => $posted->id])->assertSessionHasNoErrors();
        $posted->amount = '121';
        $posted->saveQuietly();
        $this->transition($c, 'regularized')->assertSessionHasErrors('target');
        $this->assertSame('pending_execution', $c->fresh()->status);
    }

    public function test_return_rejection_stale_forms_and_action_retry(): void
    {
        $this->admin();
        $c = $this->open([$this->movement()->id]);
        $d = $this->data($c, 'transition', ['target' => 'analysis']);
        $this->post(self::BASE.'/'.$c->id, $d)->assertSessionHasNoErrors();
        $this->post(self::BASE.'/'.$c->id, $d)->assertSessionHasNoErrors();
        $this->assertSame(2, $c->fresh()->version);
        $this->post(self::BASE.'/'.$c->id, [...$d, 'action_key' => (string) Str::uuid()])->assertSessionHasErrors('version');
        $this->propose($c)->assertSessionHasNoErrors();
        $this->transition($c, 'analysis')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('economic_review_case_proposals', 1);
        $this->propose($c)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('economic_review_case_proposals', 2);
        $this->transition($c, 'approved')->assertSessionHasNoErrors();
        EconomicReview::query()->increment('version');
        $this->transition($c, 'pending_execution')->assertSessionHasErrors('target');
    }

    public function test_private_file_no_adjustment_and_deduplicated_retry(): void
    {
        Storage::fake('local');
        $this->admin();
        $m = $this->movement();
        $c = $this->open([$m->id]);
        $this->transition($c, 'closed_no_adjustment')->assertSessionHasErrors('target');
        $d = $this->data($c, 'evidence', ['economic_review_id' => $m->id, 'attachment' => UploadedFile::fake()->image('DEMO-CTRL04.png')]);
        $this->post(self::BASE.'/'.$c->id, $d)->assertSessionHasNoErrors();
        $this->post(self::BASE.'/'.$c->id, $d)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('economic_review_case_evidence', 1);
        $e = EconomicReviewCaseEvidence::sole();
        $this->get(self::BASE.'/'.$c->id)->assertDontSee($e->path);
        $url = self::BASE.'/'.$c->id.'/evidence/'.$e->id;
        $this->get($url)->assertOk()->assertDownload('DEMO-CTRL04.png');
        $this->get('/storage/'.$e->path)->assertForbidden();
        $other = $this->open([$m->id]);
        $this->get(self::BASE.'/'.$other->id.'/evidence/'.$e->id)->assertNotFound();
        $this->transition($c, 'closed_no_adjustment')->assertSessionHasNoErrors();
        $this->transition($c, 'analysis')->assertSessionHasNoErrors();
        $this->evidence($c, $m, ['attachment' => UploadedFile::fake()->image('DEMO-CTRL04.png')])->assertSessionHasErrors('attachment');
        Storage::disk('local')->put($e->path, 'tampered');
        $this->get($url)->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'commercial']));
        $this->get($url)->assertForbidden();
    }

    public function test_permissions_payloads_commissions_and_decisions(): void
    {
        $admin = $this->admin();
        $beneficiary = User::factory()->create(['role' => 'commercial']);
        $m = $this->movement(['type' => 'out', 'economic_nature' => 'commercial_commission', 'commercial_user_id' => $beneficiary->id, 'commission_details' => []]);
        $c = $this->open([$m->id]);
        $this->get(self::BASE.'/'.$c->id)->assertInertia(fn ($p) => $p->where('commissions.'.$m->id.'.contract_valid', false)->etc());
        Gate::define('view-commercial-sensitive-amounts', fn () => false);
        $this->get(self::BASE)->assertInertia(fn ($p) => $p->has('rows.data', 0)->where('statistics.open_amount', 0)->etc());
        $this->get('/administration/economic-review')->assertInertia(fn ($p) => $p->where('cases.open_amount', 0)->etc());
        $this->get(self::BASE.'/'.$c->id)->assertForbidden();
        $this->get(self::BASE.'/create?movement_id='.$m->id)->assertForbidden();
        $this->post(self::BASE, $this->opening([$m->id]))->assertForbidden();
        $this->actingAs($beneficiary);
        foreach ([self::BASE, self::BASE.'/create', self::BASE.'/'.$c->id] as $url) {
            $this->get($url)->assertForbidden();
        }$this->post(self::BASE.'/'.$c->id, [])->assertForbidden();
        $this->actingAs($admin);
        $normal = $this->open([$this->movement()->id]);
        $this->transition($normal, 'analysis')->assertSessionHasNoErrors();
        $this->propose($normal)->assertSessionHasNoErrors();
        Gate::define('manage-accounting', fn () => false);
        $this->transition($normal, 'approved')->assertForbidden();
        Gate::define('manage-admin', fn () => false);
        $this->get(self::BASE)->assertForbidden();
    }

    public function test_distinct_totals_filters_cohorts_and_stale_closed_case(): void
    {
        $this->admin();
        $m = $this->movement();
        $a = $this->open([$m->id]);
        $b = $this->open([$m->id]);
        $old = $this->open([$this->movement(['amount' => '30'])->id]);
        $old->opened_at = now()->subMonths(3);
        $old->save();
        $this->get(self::BASE.'?age_band=91%2B&status=attention')->assertInertia(fn ($p) => $p->has('rows.data', 1)->where('statistics.open_amount', 30)->etc());
        $this->get(self::BASE.'?from='.today()->startOfMonth()->toDateString())->assertInertia(fn ($p) => $p->has('rows.data', 2)->where('statistics.open_amount', 120.5)->where('statistics.open_movements', 1)->where('statistics.monthly.0.opened', 2)->etc());
        $doc = $this->invoice();
        $this->ready($a);
        $this->evidence($a, $m, ['linked_type' => 'sale', 'linked_id' => $doc->id])->assertSessionHasNoErrors();
        $this->transition($a, 'regularized')->assertSessionHasNoErrors();
        $this->get(self::BASE)->assertInertia(fn ($p) => $p->where('statistics.open_amount', 150.5)->where('statistics.accredited_amount', 0)->etc());
        $this->get(self::BASE.'?status=attention')->assertInertia(fn ($p) => $p->has('rows.data', 2)->etc());
        $doc->amount = '121';
        $doc->saveQuietly();
        $this->get(self::BASE.'?status=attention')->assertInertia(fn ($p) => $p->has('rows.data', 3)->where('statistics.stale_closures', 1)->etc());
        $this->get(self::BASE.'?from=2026-12-31&to=2026-01-01')->assertSessionHasErrors('to');
    }

    public function test_foreign_documents_attachments_duplicates_and_responsible_rejected(): void
    {
        Storage::fake('local');
        $this->admin();
        $installation = Installation::create(['project_reference' => 'DEMO-CTRL04', 'service_type' => 'solar', 'status' => 'planned', 'site_address_line_1' => 'Sintético']);
        $m = $this->movement(['installation_id' => $installation->id]);
        $other = $this->movement(['amount' => '99', 'attachment' => UploadedFile::fake()->image('other.png')]);
        $c = $this->open([$m->id]);
        $doc = $this->invoice();
        $this->evidence($c, $m, ['linked_type' => 'sale', 'linked_id' => $doc->id])->assertSessionHasErrors('linked_id');
        $this->evidence($c, $other, ['attachment' => UploadedFile::fake()->image('no.png')])->assertSessionHasErrors('economic_review_id');
        $a = DB::table('economic_review_attachments')->sole();
        $this->evidence($c, $m, ['movement_attachment_id' => $a->id])->assertSessionHasErrors('movement_attachment_id');
        $this->evidence($c, $m, ['duplicate_of' => $other->id])->assertSessionHasErrors('attachment');
        $user = User::factory()->create(['role' => 'commercial']);
        $this->post(self::BASE, [...$this->opening([$m->id]), 'responsible_id' => $user->id])->assertSessionHasErrors('responsible_id');
        $this->assertDatabaseCount('economic_review_case_evidence', 0);
    }

    public function test_commission_without_contract_receipt_or_fiscal_evidence_stays_pending(): void
    {
        $this->admin();
        $beneficiary = User::factory()->create(['role' => 'commercial']);
        $m = $this->movement(['type' => 'out', 'method' => 'cash', 'economic_nature' => 'commercial_commission', 'commercial_user_id' => $beneficiary->id, 'commission_details' => []]);
        $c = $this->open([$m->id]);
        $entry = JournalEntry::withoutEvents(fn () => JournalEntry::create(['number' => 'CTRL04-CASH', 'entry_date' => today(), 'description' => 'DEMO-CTRL04 referencia aislada', 'status' => 'posted']));
        $this->ready($c);
        $this->evidence($c, $m, ['linked_type' => 'entry', 'linked_id' => $entry->id])->assertSessionHasNoErrors();
        $this->transition($c, 'regularized')->assertSessionHasErrors('target');
        $this->assertFalse(app(CaseWorkflow::class)->accredited($c->fresh()));
        $this->assertSame('pending_execution', $c->fresh()->status);
        $this->assertSame(1, $m->fresh()->version);
    }

    public function test_installation_filter_amounts_include_only_its_unique_movements(): void
    {
        $this->admin();
        $installation = Installation::create(['project_reference' => 'DEMO-CTRL04-FILTRO', 'service_type' => 'solar', 'status' => 'planned', 'site_address_line_1' => 'Sintético']);
        $a = $this->movement(['installation_id' => $installation->id, 'amount' => '10']);
        $b = $this->movement(['amount' => '20']);
        $this->open([$a->id, $b->id]);
        $this->open([$a->id]);
        $this->get(self::BASE.'?installation_id='.$installation->id)->assertInertia(fn ($p) => $p->has('rows.data', 2)->where('statistics.open_amount', 10)->where('statistics.open_movements', 1)->has('statistics.installations', 1)->etc());
    }
}
