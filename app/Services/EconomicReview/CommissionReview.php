<?php

namespace App\Services\EconomicReview;

use App\Models\CommercialAgreementVersion;
use App\Models\Opportunity;
use App\Models\SalesDocument;
use App\Models\User;
use App\Services\Commercial\AgreementWorkflow;
use App\Services\Commercial\SavedAgreementSimulation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Read-only references to COM-01. A simulation is never a settlement or a payment. */
class CommissionReview
{
    public static function allowed(?User $actor): bool
    {
        return $actor && $actor->role === 'admin' && $actor->can('manage-admin') && $actor->can('view-commercial-sensitive-amounts') && $actor->can('view-other-commercial-agreements');
    }

    public function inspect(array $data): array
    {
        abort_unless(self::allowed(auth()->user()), 403);
        $detail = $data['commission_details'] ?? [];
        if (is_string($detail)) {
            $detail = json_decode($detail, true) ?? [];
        }
        $commercial = User::find($data['commercial_user_id'] ?? null);
        $version = CommercialAgreementVersion::with('agreement')->find($detail['agreement_version_id'] ?? null);
        $date = $detail['reference_date'] ?? substr((string) $data['effective_date'], 0, 10);
        $applicable = $commercial ? app(AgreementWorkflow::class)->applicable(auth()->user(), $commercial, $date) : null;
        $valid = $version && $commercial && $version->status === 'approved' && $version->agreement->commercial_user_id === $commercial->id && $applicable?->id === $version->id;
        $missing = [];
        if (! $valid) {
            $missing[] = 'Sin acuerdo aprobado y aplicable: pendiente de revisión.';
        }
        $simulation = null;
        if (! empty($detail['assignment_version_id']) && ! empty($detail['invoice_id']) && $valid) {
            $assignment = DB::table('commercial_assignment_versions as v')->join('commercial_assignment_groups as g', 'g.id', '=', 'v.group_id')->where('v.id', $detail['assignment_version_id'])->first(['g.target_type', 'g.target_id']);
            $targetValid = $assignment && (($assignment->target_type === 'installation' && (int) $assignment->target_id === (int) ($data['installation_id'] ?? 0)) || ($assignment->target_type === 'opportunity' && (int) $assignment->target_id === (int) ($detail['opportunity_id'] ?? 0)));
            if (! $targetValid) {
                $missing[] = 'El reparto no corresponde a la instalación u oportunidad registrada.';
            } elseif (! auth()->user()->can('simulate-commercial-commissions') || ! auth()->user()->can('view-finance') || ! auth()->user()->can('manage-installations') || ! auth()->user()->can($assignment->target_type === 'opportunity' ? 'manage-customers' : 'view-installations')) {
                $missing[] = 'Sin permisos para consultar la simulación.';
            } else {
                try {
                    $simulation = app(SavedAgreementSimulation::class)->calculate(auth()->user(), $commercial, (int) $detail['assignment_version_id'], (int) $detail['invoice_id'], $date);
                    if ($simulation['amount'] === null) {
                        $missing = array_merge($missing, $simulation['missing']);
                    }
                } catch (ValidationException $e) {
                    $missing[] = 'Referencia de simulación no vigente o no verificable.';
                }
            }
        }
        $amount = $simulation['amount'] ?? null;
        $difference = $amount === null ? null : round((float) $data['amount'] - (float) $amount, 2);
        $result = ['beneficiary' => $commercial?->name, 'beneficiary_id' => $commercial?->id, 'agreement' => $version ? ['id' => $version->id, 'agreement_id' => $version->agreement_id, 'version' => $version->version, 'status' => $version->status, 'from' => $version->effective_from?->format('Y-m-d'), 'until' => $version->effective_until?->format('Y-m-d')] : null, 'contract_valid' => (bool) $valid, 'reference_date' => $date, 'reference_amount' => $amount, 'reference_kind' => 'simulation_only', 'difference' => $difference, 'simulation' => $simulation ? ['amount' => $amount, 'version' => $simulation['version'], 'mode' => $simulation['commission_mode'] ?? null, 'invoice' => $simulation['invoice'] ?? null] : null, 'missing' => $missing, 'funding_source' => $detail['funding_source'] ?? null, 'receipt_reference' => $detail['receipt_reference'] ?? null, 'fiscal_reference' => $detail['fiscal_reference'] ?? null];
        $result['signature'] = hash('sha256', json_encode([(int) ($data['commercial_user_id'] ?? 0), $detail, $result]));

        return $result;
    }

    public function validate(array $data): void
    {
        if (($data['economic_nature'] ?? '') !== 'commercial_commission') {
            return;
        }
        abort_unless(self::allowed(auth()->user()), 403);
        if ($data['type'] !== 'out') {
            throw ValidationException::withMessages(['type' => 'Las comisiones comerciales son desembolsos de salida.']);
        }
        $d = $data['commission_details'] ?? [];
        if (! empty($d['opportunity_id']) && ! empty($data['installation_id']) && (int) Opportunity::find($d['opportunity_id'])?->installation_id !== (int) $data['installation_id']) {
            throw ValidationException::withMessages(['commission_details.opportunity_id' => 'La oportunidad no corresponde a esta instalación.']);
        }
        if (! empty($d['agreement_version_id'])) {
            $v = CommercialAgreementVersion::with('agreement')->find($d['agreement_version_id']);
            if (! $v || $v->status !== 'approved' || (int) $v->agreement->commercial_user_id !== (int) $data['commercial_user_id']) {
                throw ValidationException::withMessages(['commission_details.agreement_version_id' => 'Selecciona una versión aprobada del beneficiario.']);
            }
        }
        if (empty($d['assignment_version_id']) !== empty($d['invoice_id'])) {
            throw ValidationException::withMessages(['commission_details.assignment_version_id' => 'La simulación requiere reparto y factura origen.']);
        }
        if (! empty($d['assignment_version_id'])) {
            $assignment = DB::table('commercial_assignment_versions as v')->join('commercial_assignment_groups as g', 'g.id', '=', 'v.group_id')->where('v.id', $d['assignment_version_id'])->first(['g.target_type', 'g.target_id']);
            $belongs = $assignment && (($assignment->target_type === 'installation' && (int) $assignment->target_id === (int) ($data['installation_id'] ?? 0)) || ($assignment->target_type === 'opportunity' && (int) $assignment->target_id === (int) ($d['opportunity_id'] ?? 0)));
            $member = DB::table('commercial_assignment_members')->where('assignment_version_id', $d['assignment_version_id'])->where('commercial_user_id', $data['commercial_user_id'])->exists();
            if (! $belongs || ! $member) {
                throw ValidationException::withMessages(['commission_details.assignment_version_id' => 'El reparto no corresponde al beneficiario y operación registrados.']);
            }
            $invoice = SalesDocument::find($d['invoice_id']);
            $invoiceBelongs = $invoice && ($assignment->target_type === 'installation' ? (int) $invoice->installation_id === (int) $assignment->target_id : $invoice->quote()->where('opportunity_id', $assignment->target_id)->exists());
            if (! $invoiceBelongs) {
                throw ValidationException::withMessages(['commission_details.invoice_id' => 'La factura origen no corresponde a esta operación.']);
            }
        }
        if (! empty($d['reference_date']) && $d['reference_date'] > $data['effective_date']) {
            throw ValidationException::withMessages(['commission_details.reference_date' => 'La referencia no puede ser posterior a la entrega registrada.']);
        }
    }
}
