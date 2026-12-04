<?php

namespace App\Services\Commercial;

use App\Models\JournalEntry;
use App\Models\SalesDocument;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Read-only preview based on a confirmed allocation and a locked issued invoice. */
final class SavedAgreementSimulation
{
    public function calculate(User $actor, User $commercial, int $assignmentId, int $invoiceId, string $date): array
    {
        abort_unless($actor->can('simulate-commercial-commissions') && $actor->can('view-finance') && $actor->can('manage-installations'), 403);
        $allocation = DB::table('commercial_assignment_versions as v')->join('commercial_assignment_groups as g', 'g.id', '=', 'v.group_id')->join('commercial_assignment_members as m', 'm.assignment_version_id', '=', 'v.id')->where('v.id', $assignmentId)->where('v.status', 'confirmed')->where('m.commercial_user_id', $commercial->id)->whereDate('v.effective_from', '<=', $date)->first(['v.group_id', 'v.effective_from', 'v.commission_mode', 'v.pool_commercial_user_id', 'g.target_type', 'g.target_id', 'm.share', 'm.agreement_version_id']);
        if (! $allocation || DB::table('commercial_assignment_versions')->where('group_id', $allocation->group_id)->where('status', 'confirmed')->whereDate('effective_from', '>', $allocation->effective_from)->whereDate('effective_from', '<=', $date)->exists()) {
            throw ValidationException::withMessages(['simulation' => __('El reparto no está confirmado o no está vigente.')]);
        }
        if ($allocation->target_type === 'opportunity') {
            abort_unless($actor->can('manage-customers'), 403);
        } else {
            abort_unless($actor->can('view-installations'), 403);
        }
        if (! in_array($allocation->commission_mode, ['pool', 'individual'], true)) {
            return ['amount' => null, 'missing' => [__('Este reparto histórico requiere una nueva versión con modalidad de comisión explícita.')], 'version' => null, 'share' => (string) $allocation->share];
        }
        $agreementOwner = $allocation->commission_mode === 'pool' ? User::findOrFail($allocation->pool_commercial_user_id) : $commercial;
        $version = app(AgreementWorkflow::class)->applicable($actor, $agreementOwner, $date);
        $versionBinding = $allocation->commission_mode === 'pool' ? DB::table('commercial_assignment_members')->where('assignment_version_id', $assignmentId)->where('commercial_user_id', $agreementOwner->id)->value('agreement_version_id') : $allocation->agreement_version_id;
        if (! $version || ($versionBinding && (int) $versionBinding !== (int) $version->id)) {
            return ['amount' => null, 'missing' => [__('No hay una versión de acuerdo aplicable al reparto.')], 'version' => null, 'share' => (string) $allocation->share];
        }
        $invoice = SalesDocument::query()->whereKey($invoiceId)->where('type', 'invoice')->whereIn('status', ['issued', 'partial', 'paid', 'overdue'])->whereNotNull('locked_at')->whereNotNull('issued_at')->whereDate('issue_date', '<=', $date)->whereDate('issued_at', '<=', $date)->first();
        $belongs = $invoice && ($allocation->target_type === 'installation'
            ? (int) $invoice->installation_id === (int) $allocation->target_id
            : $invoice->quote()->where('opportunity_id', $allocation->target_id)->exists());
        if (! $belongs) {
            return ['amount' => null, 'missing' => [__('No hay una factura emitida y vinculada a la operación.')], 'version' => $version->version, 'share' => (string) $allocation->share];
        }
        $posted = JournalEntry::whereMorphedTo('source', $invoice)->where('status', 'posted')->where('event', 'document')->with('lines')->get();
        if ($posted->count() !== 1 || $posted->first()->reversal()->exists() || $posted->first()->corrections()->exists()) {
            return ['amount' => null, 'missing' => [__('La factura emitida no tiene un asiento contabilizado verificable.')], 'version' => $version->version, 'share' => (string) $allocation->share];
        }
        if (SalesDocument::query()->where('source_document_id', $invoice->id)->where('type', 'credit_note')->whereNotIn('status', ['draft', 'cancelled'])->exists()) {
            return ['amount' => null, 'missing' => [__('La factura tiene rectificaciones que requieren revisión.')], 'version' => $version->version, 'share' => (string) $allocation->share];
        }
        if (! Schema::hasTable('commercial_agreement_exceptions')) {
            return ['amount' => null, 'missing' => ['La comprobación de excepciones comerciales todavía no está disponible.'], 'version' => $version->version, 'share' => (string) $allocation->share];
        }
        $exception = app(ExceptionWorkflow::class)->applicable($version, $allocation->target_type, (int) $allocation->target_id, $date);
        $exceptionDetails = $exception ? ['id' => $exception->id, 'scope' => $exception->scope_type, 'priority' => $exception->priority, 'reason' => $exception->reason] : null;
        $conditions = $exception?->conditions ?? $version->conditions;
        if (($conditions['type'] ?? '') !== 'fixed' && ($conditions['base'] ?? null) !== 'issued_invoice_net') {
            return ['amount' => null, 'missing' => [__('El acuerdo no define una base económica verificable.')], 'version' => $version->version, 'share' => (string) $allocation->share, 'exception' => $exceptionDetails];
        }
        if ($invoice->subtotal === null || $invoice->discount_amount === null || $invoice->tax_amount === null || $invoice->amount === null) {
            return ['amount' => null, 'missing' => [__('La factura no tiene un desglose económico completo.')], 'version' => $version->version, 'share' => (string) $allocation->share];
        }
        $postedDebit = $posted->first()->lines->reduce(fn ($sum, $line) => $sum->plus((string) $line->debit), BigDecimal::zero());
        if (! $postedDebit->isEqualTo((string) $invoice->amount)) {
            return ['amount' => null, 'missing' => [__('La factura emitida no tiene un asiento contabilizado verificable.')], 'version' => $version->version, 'share' => (string) $allocation->share];
        }
        $base = BigDecimal::of((string) $invoice->subtotal)->minus((string) $invoice->discount_amount);
        if ($base->isNegative()) {
            return ['amount' => null, 'missing' => [__('La base neta es negativa y requiere revisión.')], 'version' => $version->version, 'share' => (string) $allocation->share];
        }
        if (! $base->plus((string) $invoice->tax_amount)->isEqualTo((string) $invoice->amount)) {
            return ['amount' => null, 'missing' => [__('La factura no tiene un desglose económico completo.')], 'version' => $version->version, 'share' => (string) $allocation->share];
        }
        $result = app(AgreementSimulation::class)->explain($conditions, (string) $base, null, null, '100');
        $members = DB::table('commercial_assignment_members as m')->join('users as u', 'u.id', '=', 'm.commercial_user_id')->where('m.assignment_version_id', $assignmentId)->orderBy('u.id')->get(['u.id', 'u.name', 'm.share', 'm.agreement_version_id']);
        $details = [];
        $total = null;
        if ($result['amount'] !== null && $allocation->commission_mode === 'pool') {
            $shares = [];
            foreach ($members as $member) {
                $shares[(int) $member->id] = (string) $member->share;
            }
            $split = app(CommissionAllocator::class)->allocate($result['amount'], $shares);
            $total = $split['total'];
            $result['amount'] = $split['amounts'][$commercial->id];
            if ($actor->can('view-other-commercial-agreements')) {
                foreach ($members as $member) {
                    $details[] = ['id' => $member->id, 'name' => $member->name, 'share' => (string) $member->share, 'amount' => $split['amounts'][$member->id]];
                }
            }
        } elseif ($allocation->commission_mode === 'individual' && $actor->can('view-other-commercial-agreements')) {
            $aggregate = BigDecimal::zero();
            foreach ($members as $member) {
                $person = User::findOrFail($member->id);
                $memberVersion = app(AgreementWorkflow::class)->applicable($actor, $person, $date);
                $memberException = $memberVersion ? app(ExceptionWorkflow::class)->applicable($memberVersion, $allocation->target_type, (int) $allocation->target_id, $date) : null;
                $rule = $memberException?->conditions ?? $memberVersion?->conditions;
                $valid = $memberVersion && (! $member->agreement_version_id || (int) $member->agreement_version_id === (int) $memberVersion->id) && $rule && (($rule['type'] ?? '') === 'fixed' || ($rule['base'] ?? '') === 'issued_invoice_net');
                $memberResult = $valid ? app(AgreementSimulation::class)->explain($rule, (string) $base, null, null, '100') : null;
                $amount = $memberResult['amount'] ?? null;
                if ($amount === null) {
                    $aggregate = null;
                } elseif ($aggregate !== null) {
                    $aggregate = $aggregate->plus($amount);
                }
                $details[] = ['id' => $member->id, 'name' => $member->name, 'share' => (string) $member->share, 'amount' => $amount, 'version' => $memberVersion?->version, 'rule' => $rule['type'] ?? null];
            }
            $total = $aggregate === null ? null : (string) $aggregate->toScale(2);
        }

        return ['amount' => $result['amount'], 'missing' => $result['missing'], 'version' => $version->version, 'share' => (string) $allocation->share, 'base' => (string) $base, 'invoice' => $invoice->number, 'rule' => $conditions['type'], 'components' => $result['components'], 'exception' => $exceptionDetails, 'commission_mode' => $allocation->commission_mode, 'total' => $total, 'participants' => $details];
    }
}
