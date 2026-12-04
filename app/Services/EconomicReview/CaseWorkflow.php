<?php

namespace App\Services\EconomicReview;

use App\Http\Controllers\EconomicReviewController;
use App\Models\EconomicReview;
use App\Models\EconomicReviewCase;
use App\Models\EconomicReviewCaseEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CaseWorkflow
{
    public const STATES = ['open' => 'Abierto', 'analysis' => 'En análisis', 'proposed' => 'Propuesta preparada', 'approved' => 'Aprobado para regularización', 'pending_execution' => 'Pendiente de ejecución o acreditación', 'regularized' => 'Regularizado', 'closed_no_adjustment' => 'Cerrado sin ajuste'];

    public const KINDS = ['income' => 'Ingresos', 'purchases' => 'Compras', 'expenses' => 'Gastos', 'treasury' => 'Tesorería', 'commercial_commission' => 'Comisión comercial', 'other' => 'Otra'];

    public const ACTIONS = ['request_document' => 'Solicitar factura o justificante', 'link_receipt' => 'Relacionar cobro con factura existente', 'review_income' => 'Revisar ingreso pendiente de facturación', 'classify_expense' => 'Corregir clasificación de gasto', 'review_purchase' => 'Revisar tratamiento de compra', 'investigate_treasury' => 'Investigar diferencia de tesorería', 'review_commission' => 'Revisar pago de comisión', 'specialist_review' => 'Solicitar revisión fiscal o contable especializada'];

    public function lockKey(string $key): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ctrl04:'.$key]);
        }
    }

    public function authorize(?EconomicReviewCase $case = null): void
    {
        abort_unless(auth()->user()?->role === 'admin' && Gate::allows('manage-admin'), 403);
        if ($case && ($case->has_commission || $case->movements()->where('economic_nature', 'commercial_commission')->exists())) {
            abort_unless(CommissionReview::allowed(auth()->user()), 403);
        }
    }

    public function visible()
    {
        $this->authorize();

        return EconomicReviewCase::query()->when(! CommissionReview::allowed(auth()->user()), fn ($q) => $q->where('has_commission', false)->whereDoesntHave('movements', fn ($q) => $q->where('economic_nature', 'commercial_commission')));
    }

    public function movements(array $ids)
    {
        $rows = EconomicReview::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($rows->count() !== count(array_unique($ids))) {
            $this->fail('movement_ids', 'Selecciona movimientos existentes y únicos.');
        }if ($rows->contains('economic_nature', 'commercial_commission')) {
            abort_unless(CommissionReview::allowed(auth()->user()), 403);
        }

        return $rows;
    }

    public function owner(int $id, bool $commission = false): void
    {
        $owner = User::find($id);
        if (! $owner || $owner->role !== 'admin' || ! Gate::forUser($owner)->allows('manage-admin') || ($commission && ! CommissionReview::allowed($owner))) {
            $this->fail('responsible_id', 'El responsable debe ser administrador autorizado para este expediente.');
        }
    }

    public function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }

    public function proof(EconomicReviewCase $case): array
    {
        return $case->movements()->orderBy('economic_reviews.id')->get()->map(fn ($m) => ['id' => $m->id, 'version' => $m->version, 'amount' => $m->amount, 'type' => $m->type, 'date' => $m->effective_date->format('Y-m-d'), 'installation_id' => $m->installation_id, 'third_party' => $m->third_party, 'nature' => $m->economic_nature, 'commission_details' => $m->commission_details])->all();
    }

    public function checkVersion(EconomicReviewCase $case, int $version): void
    {
        if ($case->version !== $version) {
            $this->fail('version', 'Formulario obsoleto: recarga el expediente.');
        }
    }

    public function retry(string $key, string $hash, ?EconomicReviewCase $case = null): ?EconomicReviewCase
    {
        $event = DB::table('economic_review_case_events')->where('action_key', $key)->first();
        if (! $event) {
            return null;
        }if ($event->request_hash !== $hash || ($case && $event->case_id !== $case->id)) {
            $this->fail('action_key', 'La clave de solicitud ya se utilizó para otra acción.');
        }$found = EconomicReviewCase::findOrFail($event->case_id);
        $this->authorize($found);

        return $found;
    }

    public function record(EconomicReviewCase $case, string $key, string $hash, string $action, string $reason, ?array $before = null): void
    {
        DB::table('economic_review_case_events')->insert(['case_id' => $case->id, 'action_key' => $key, 'request_hash' => $hash, 'action' => $action, 'reason' => $reason, 'user_id' => auth()->id(), 'before_snapshot' => $before ? json_encode($before) : null, 'after_snapshot' => json_encode([...$case->fresh()->attributesToArray(), 'proposal_ids' => $case->proposals()->orderBy('id')->pluck('id')->all(), 'evidence_ids' => $case->evidence()->orderBy('id')->pluck('id')->all()]), 'created_at' => now()]);
    }

    public function doc(EconomicReview $movement, string $type, int $id): array
    {
        if (! isset(EconomicReviewController::LINKS[$type])) {
            $this->fail('linked_type', 'Tipo documental no admitido.');
        }$data = $movement->attributesToArray();
        $data['linked_type'] = $type;
        $data['linked_id'] = $id;

        return app(DocumentReview::class)->resolve($data) ?? throw new \RuntimeException('Documento no resuelto.');
    }

    public function evidenceValid(EconomicReviewCaseEvidence $e, bool $correction): bool
    {
        $m = EconomicReview::find($e->economic_review_id);
        if (! $m) {
            return false;
        }
        if ($e->path) {
            if (! Storage::disk('local')->exists($e->path) || ! hash_equals($e->sha256, hash_file('sha256', Storage::disk('local')->path($e->path)))) {
                return false;
            }
        }
        if ($e->movement_attachment_id) {
            $a = DB::table('economic_review_attachments')->where('id', $e->movement_attachment_id)->where('economic_review_id', $m->id)->first();
            if (! $a || ! Storage::disk('local')->exists($a->path) || ! hash_equals($a->sha256, hash_file('sha256', Storage::disk('local')->path($a->path)))) {
                return false;
            }
        }
        if ($e->linked_type) {
            try {
                $doc = $this->doc($m, $e->linked_type, $e->linked_id);
            } catch (ValidationException) {
                return false;
            }if (($e->document_snapshot['signature'] ?? null) !== $doc['signature']) {
                return false;
            }if ($correction && (! $doc['official_posted'] || ($doc['difference'] !== null && abs($doc['difference']) >= 0.01))) {
                return false;
            }

            return true;
        }
        if ($correction) {
            return false;
        }
        if ($e->duplicate_of) {
            $other = EconomicReview::find($e->duplicate_of);

            return $other && $other->id !== $m->id && $other->type === $m->type && $other->amount === $m->amount && $other->effective_date->equalTo($m->effective_date) && $other->third_party === $m->third_party;
        }

        return (bool) ($e->path || $e->movement_attachment_id);
    }

    public function resolutionReady(EconomicReviewCase $case, bool $correction): bool
    {
        $evidence = $case->evidence()->get();
        foreach ($case->movements()->get() as $m) {
            if (! $evidence->where('economic_review_id', $m->id)->contains(fn ($e) => $this->evidenceValid($e, $correction))) {
                return false;
            }
            if ($correction && $m->economic_nature === 'commercial_commission') {
                $c = app(CommissionReview::class)->inspect($m->attributesToArray());
                $files = $evidence->where('economic_review_id', $m->id)->contains(fn ($e) => ($e->path || $e->movement_attachment_id) && $this->evidenceValid($e, false));
                if (! $c['contract_valid'] || $c['missing'] || empty($c['fiscal_reference']) || ($c['difference'] !== null && abs($c['difference']) >= 0.01) || ($m->method === 'cash' && (! $files || empty($c['receipt_reference'])))) {
                    return false;
                }if (! $evidence->where('economic_review_id', $m->id)->whereIn('linked_type', ['expense', 'payment', 'entry'])->contains(fn ($e) => $this->evidenceValid($e, true))) {
                    return false;
                }
            }
        }

        return $case->movements()->exists();
    }

    public function accredited(EconomicReviewCase $case): bool
    {
        return $case->status === 'regularized' && ($case->closure_snapshot['movements'] ?? null) === $this->proof($case) && $this->resolutionReady($case, true);
    }

    public function transition(EconomicReviewCase $case, array $data): void
    {
        $target = $data['target'];
        $from = $case->status;
        $closed = in_array($from, ['regularized', 'closed_no_adjustment']);
        $allowed = ['open' => ['analysis', 'closed_no_adjustment'], 'analysis' => ['closed_no_adjustment'], 'proposed' => ['analysis', 'approved', 'closed_no_adjustment'], 'approved' => ['analysis', 'pending_execution'], 'pending_execution' => ['analysis', 'regularized'], 'regularized' => ['analysis'], 'closed_no_adjustment' => ['analysis']];
        if (! in_array($target, $allowed[$from] ?? [], true)) {
            $this->fail('target', 'Transición no permitida; respeta la revisión y aprobación previas.');
        }
        if ($closed || in_array($target, ['approved', 'regularized', 'closed_no_adjustment'])) {
            abort_unless(Gate::allows('manage-accounting'), 403);
        }
        if ($target === 'approved') {
            $proposal = $case->proposals()->latest('id')->first();
            if (! $proposal) {
                $this->fail('target', 'Falta propuesta preparada.');
            }$case->approved_proposal_id = $proposal->id;
            $case->approval_snapshot = ['movements' => $this->proof($case), 'proposal_id' => $proposal->id];
        }
        if (in_array($target, ['pending_execution', 'regularized']) && (($case->approval_snapshot['movements'] ?? null) !== $this->proof($case) || ! $case->approved_proposal_id)) {
            $this->fail('target', 'Los movimientos cambiaron desde la aprobación; devuelve a análisis.');
        }
        if ($target === 'regularized' && ! $this->resolutionReady($case, true)) {
            $this->fail('target', 'Falta corrección acreditada: cada movimiento requiere documento oficial compatible, asiento vigente, importe comprobado y evidencias de comisión cuando proceda.');
        }
        if ($target === 'closed_no_adjustment' && ! $this->resolutionReady($case, false)) {
            $this->fail('target', 'El cierre sin ajuste requiere evidencia válida de cada movimiento y motivo documentado.');
        }
        if (in_array($target, ['regularized', 'closed_no_adjustment'])) {
            $case->resolution = $data['reason'];
            $case->resolved_at = now();
            $case->closed_at = now();
            $case->closure_snapshot = ['movements' => $this->proof($case), 'evidence_ids' => $case->evidence()->pluck('id')->all()];
        }
        if ($target === 'analysis') {
            $case->approved_proposal_id = null;
            $case->approval_snapshot = null;
            $case->closed_at = null;
            $case->resolved_at = null;
            $case->resolution = null;
            $case->closure_snapshot = null;
        }
        $case->status = $target;
    }
}
