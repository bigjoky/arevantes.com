<?php

namespace App\Http\Controllers;

use App\Models\EconomicReview;
use App\Models\EconomicReviewCase;
use App\Models\EconomicReviewCaseEvidence;
use App\Models\Installation;
use App\Models\User;
use App\Rules\SafeUpload;
use App\Services\EconomicReview\CaseStatistics;
use App\Services\EconomicReview\CaseWorkflow;
use App\Services\EconomicReview\CommissionReview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class EconomicReviewCaseController extends Controller
{
    private const BASE = '/administration/economic-review/cases';

    public function __construct(private CaseWorkflow $flow) {}

    private function options(): array
    {
        return ['states' => CaseWorkflow::STATES, 'kinds' => CaseWorkflow::KINDS, 'actions' => CaseWorkflow::ACTIONS, 'canDecide' => Gate::allows('manage-accounting'), 'owners' => User::where('role', 'admin')->get()->filter(fn ($u) => Gate::forUser($u)->allows('manage-admin'))->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(), 'installations' => Installation::orderBy('id')->get(['id', 'project_reference', 'site_name'])];
    }

    public function index(Request $r)
    {
        $this->flow->authorize();
        $f = app(CaseStatistics::class)->filters($r);
        $q = app(CaseStatistics::class)->query($f);
        $stats = app(CaseStatistics::class)->build($f);
        if (($f['status'] ?? null) === 'attention') {
            $ids = (clone $q)->get()->filter(fn ($c) => ! in_array($c->status, ['closed_no_adjustment']) && ! $this->flow->accredited($c))->pluck('id');
            $q->whereIn('id', $ids);
        }$rows = $q->with('responsible:id,name')->with('movements')->orderByDesc('id')->paginate(25)->withQueryString();
        $rows->through(fn ($c) => $this->summary($c));

        return Inertia::render('economic-review/cases/index', [...$this->options(), 'filters' => $f, 'rows' => $rows, 'statistics' => $stats]);
    }

    private function summary(EconomicReviewCase $c): array
    {
        return [...$c->only('id', 'reference', 'kind', 'status', 'third_party', 'opened_at', 'responsible_id', 'installation_id'), 'responsible' => $c->responsible?->name, 'amount' => $c->movements->sum('amount'), 'movements_count' => $c->movements->count(), 'accredited' => $this->flow->accredited($c), 'age_days' => (int) $c->opened_at->diffInDays(now())];
    }

    public function create(Request $r)
    {
        $this->flow->authorize();
        $q = EconomicReview::query()->when(! CommissionReview::allowed(auth()->user()), fn ($q) => $q->where(fn ($q) => $q->whereNull('economic_nature')->orWhere('economic_nature', '!=', 'commercial_commission')));
        $r->validate(['movement_id' => 'nullable|integer|exists:economic_reviews,id']);
        if ($r->movement_id) {
            $m = EconomicReview::findOrFail($r->movement_id);
            if ($m->economic_nature === 'commercial_commission') {
                abort_unless(CommissionReview::allowed(auth()->user()), 403);
            }
        }$selected = $r->movement_id ? (clone $q)->whereKey($r->movement_id)->get() : collect();
        $movements = $q->latest('id')->limit(200)->get()->merge($selected)->unique('id')->values();

        return Inertia::render('economic-review/cases/create', [...$this->options(), 'movements' => $movements, 'selected' => $r->movement_id ? (int) $r->movement_id : null, 'actor' => auth()->id()]);
    }

    public function store(Request $r)
    {
        $this->flow->authorize();
        $d = $r->validate(['action_key' => 'required|uuid', 'kind' => ['required', Rule::in(array_keys(CaseWorkflow::KINDS))], 'movement_ids' => 'required|array|min:1|max:50', 'movement_ids.*' => 'required|integer|distinct|exists:economic_reviews,id', 'responsible_id' => 'required|integer', 'description' => 'required|string|min:10|max:10000', 'available_documents' => 'nullable|string|max:5000', 'pending_documents' => 'nullable|string|max:5000']);
        $hash = hash('sha256', json_encode($d));
        $c = DB::transaction(function () use ($d, $hash) {
            $this->flow->lockKey($d['action_key']);
            $rows = $this->flow->movements($d['movement_ids']);
            if ($old = $this->flow->retry($d['action_key'], $hash)) {
                return $old;
            }$commission = $rows->contains('economic_nature', 'commercial_commission') || $d['kind'] === 'commercial_commission';
            if ($commission) {
                abort_unless(CommissionReview::allowed(auth()->user()), 403);
            }$this->flow->owner($d['responsible_id'], $commission);
            $installations = $rows->pluck('installation_id')->unique();
            $c = EconomicReviewCase::create(['operation_key' => $d['action_key'], 'opening_fingerprint' => $hash, 'kind' => $d['kind'], 'has_commission' => $commission, 'installation_id' => $installations->count() === 1 ? $installations->first() : null, 'third_party' => Str::limit($rows->pluck('third_party')->unique()->implode(' · '), 250), 'responsible_id' => $d['responsible_id'], 'created_by' => auth()->id(), 'description' => $d['description'], 'available_documents' => $d['available_documents'] ?? null, 'pending_documents' => $d['pending_documents'] ?? null, 'opened_at' => now()]);
            $c->reference = 'REG-CTRL-'.now()->year.'-'.str_pad((string) $c->id, 5, '0', STR_PAD_LEFT);
            $c->save();
            foreach ($rows as $m) {
                $c->movements()->attach($m->id, ['opening_snapshot' => json_encode($m->attributesToArray())]);
            }$this->flow->record($c, $d['action_key'], $hash, 'opened', $d['description']);

            return $c;
        });

        return redirect(self::BASE.'/'.$c->id);
    }

    public function show(EconomicReviewCase $economicReviewCase)
    {
        $c = $economicReviewCase;
        $this->flow->authorize($c);
        $movements = $c->movements()->get();
        $evidence = $c->evidence()->get()->map(fn ($e) => [...$e->only('id', 'economic_review_id', 'linked_type', 'linked_id', 'movement_attachment_id', 'duplicate_of', 'name', 'note', 'created_at', 'created_by', 'document_snapshot'), 'valid' => $this->flow->evidenceValid($e, false), 'correction_valid' => $this->flow->evidenceValid($e, true), 'download' => $e->path ? self::BASE.'/'.$c->id.'/evidence/'.$e->id : null]);

        return Inertia::render('economic-review/cases/show', [...$this->options(), 'case' => $c, 'movements' => $movements, 'proposals' => $c->proposals()->orderByDesc('id')->get(), 'evidence' => $evidence, 'events' => DB::table('economic_review_case_events as e')->join('users as u', 'u.id', '=', 'e.user_id')->where('case_id', $c->id)->orderByDesc('e.id')->get(['e.id', 'e.action', 'e.reason', 'e.created_at', 'u.name', 'e.before_snapshot', 'e.after_snapshot'])->map(fn ($e) => ['id' => $e->id, 'action' => $e->action, 'reason' => $e->reason, 'created_at' => $e->created_at, 'name' => $e->name, 'from' => json_decode($e->before_snapshot ?? '{}', true)['status'] ?? null, 'to' => json_decode($e->after_snapshot, true)['status'] ?? null]), 'commissions' => $movements->where('economic_nature', 'commercial_commission')->mapWithKeys(fn ($m) => [$m->id => app(CommissionReview::class)->inspect($m->attributesToArray())]), 'accredited' => $this->flow->accredited($c), 'attachments' => DB::table('economic_review_attachments')->whereIn('economic_review_id', $movements->pluck('id'))->get(['id', 'economic_review_id', 'name'])]);
    }

    public function action(Request $r, EconomicReviewCase $economicReviewCase)
    {
        $this->flow->authorize($economicReviewCase);
        $d = $r->validate(['action_key' => 'required|uuid', 'version' => 'required|integer|min:1', 'action' => ['required', Rule::in(['transition', 'proposal', 'evidence'])], 'reason' => 'required|string|min:10|max:5000', 'target' => ['required_if:action,transition', 'nullable', Rule::in(array_keys(CaseWorkflow::STATES))], 'proposal_action' => ['required_if:action,proposal', 'nullable', Rule::in(array_keys(CaseWorkflow::ACTIONS))], 'recommendation' => 'required_if:action,proposal|nullable|string|min:10|max:10000', 'responsible_id' => 'required_if:action,proposal|nullable|integer', 'amount' => 'required_if:action,proposal|nullable|numeric|min:0|max:999999999999.99', 'affected_documents' => 'nullable|array|max:50', 'affected_documents.*.economic_review_id' => 'required|integer', 'affected_documents.*.type' => ['required', Rule::in(array_keys(EconomicReviewController::LINKS))], 'affected_documents.*.id' => 'required|integer', 'economic_review_id' => 'required_if:action,evidence|nullable|integer', 'linked_type' => ['nullable', Rule::in(array_keys(EconomicReviewController::LINKS))], 'linked_id' => 'required_with:linked_type|nullable|integer', 'movement_attachment_id' => 'nullable|integer', 'duplicate_of' => 'nullable|integer', 'attachment' => ['nullable', 'file', new SafeUpload(['pdf', 'jpg', 'jpeg', 'png']), 'max:5120']]);
        $file = $r->file('attachment');
        $hashData = $d;
        unset($hashData['attachment']);
        $hashData['file_hash'] = $file ? hash_file('sha256', $file->getRealPath()) : null;
        $hash = hash('sha256', json_encode($hashData));
        $stored = null;
        try {
            $c = DB::transaction(function () use ($economicReviewCase, $d, $hash, $file, &$stored) {
                $this->flow->lockKey($d['action_key']);
                $c = EconomicReviewCase::whereKey($economicReviewCase->id)->lockForUpdate()->firstOrFail();
                $this->flow->authorize($c);
                if ($old = $this->flow->retry($d['action_key'], $hash, $c)) {
                    return $old;
                }$this->flow->movements($c->movements()->pluck('economic_reviews.id')->all());
                $this->flow->checkVersion($c, $d['version']);
                $before = $c->attributesToArray();
                $closed = in_array($c->status, ['regularized', 'closed_no_adjustment']);
                if ($closed && $d['action'] !== 'transition') {
                    $this->flow->fail('action', 'Expediente cerrado: solicita reapertura motivada antes de rectificar.');
                }if ($d['action'] === 'transition') {
                    $this->flow->transition($c, $d);
                }
                if ($d['action'] === 'proposal') {
                    if (! in_array($c->status, ['analysis', 'proposed'])) {
                        $this->flow->fail('action', 'La propuesta requiere análisis abierto.');
                    }$this->flow->owner($d['responsible_id'], $c->has_commission);
                    $documents = [];
                    foreach ($d['affected_documents'] ?? [] as $doc) {
                        $m = $c->movements()->find($doc['economic_review_id']);
                        if (! $m) {
                            $this->flow->fail('affected_documents', 'Documento de movimiento ajeno.');
                        }$documents[] = ['economic_review_id' => $m->id, ...$this->flow->doc($m, $doc['type'], $doc['id'])];
                    }$c->proposals()->create(['action' => $d['proposal_action'], 'reason' => $d['reason'], 'recommendation' => $d['recommendation'], 'amount' => $d['amount'], 'responsible_id' => $d['responsible_id'], 'affected_documents' => $documents, 'created_by' => auth()->id()]);
                    $c->status = 'proposed';
                }
                if ($d['action'] === 'evidence') {
                    $m = $c->movements()->find($d['economic_review_id']);
                    if (! $m) {
                        $this->flow->fail('economic_review_id', 'La evidencia debe corresponder a un movimiento del expediente.');
                    }$doc = isset($d['linked_type']) ? $this->flow->doc($m, $d['linked_type'], $d['linked_id']) : null;
                    $source = null;
                    if (! empty($d['movement_attachment_id'])) {
                        $source = DB::table('economic_review_attachments')->where('id', $d['movement_attachment_id'])->where('economic_review_id', $m->id)->first();
                        if (! $source) {
                            $this->flow->fail('movement_attachment_id', 'Adjunto de otro movimiento.');
                        }
                    }if (! empty($d['duplicate_of'])) {
                        $this->flow->movements([$d['duplicate_of']]);
                    }if (! $doc && ! $source && ! $file && empty($d['duplicate_of'])) {
                        $this->flow->fail('attachment', 'Aporta un documento, adjunto privado o duplicado verificable.');
                    }$identity = hash('sha256', json_encode([$m->id, $doc['type'] ?? null, $doc['id'] ?? null, $doc['signature'] ?? null, $source?->id, $d['duplicate_of'] ?? null, $file ? hash_file('sha256', $file->getRealPath()) : null]));
                    if ($c->evidence()->where('identity', $identity)->exists()) {
                        $this->flow->fail('attachment', 'Esta evidencia ya está registrada.');
                    }if ($file) {
                        $stored = $file->store('ctrl01/cases/'.$c->id, 'local');
                    }$e = $c->evidence()->create(['economic_review_id' => $m->id, 'identity' => $identity, 'linked_type' => $doc['type'] ?? null, 'linked_id' => $doc['id'] ?? null, 'document_snapshot' => $doc, 'movement_attachment_id' => $source?->id, 'duplicate_of' => $d['duplicate_of'] ?? null, 'path' => $stored, 'name' => $file?->getClientOriginalName(), 'sha256' => $file ? hash_file('sha256', $file->getRealPath()) : null, 'note' => $d['reason'], 'created_by' => auth()->id()]);
                    if (! $this->flow->evidenceValid($e, false)) {
                        $this->flow->fail('attachment', 'Evidencia incompatible o no disponible.');
                    }
                }
                $c->version++;
                $c->save();
                $this->flow->record($c, $d['action_key'], $hash, $d['action'], $d['reason'], $before);

                return $c;
            });
        } catch (\Throwable $e) {
            if ($stored) {
                Storage::disk('local')->delete($stored);
            }throw $e;
        }

        return redirect(self::BASE.'/'.$c->id);
    }

    public function download(EconomicReviewCase $economicReviewCase, EconomicReviewCaseEvidence $evidence)
    {
        $this->flow->authorize($economicReviewCase);
        abort_unless($evidence->case_id === $economicReviewCase->id && $evidence->path, 404);
        abort_unless($this->flow->evidenceValid($evidence, false), 404);

        return Storage::disk('local')->download($evidence->path, $evidence->name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
