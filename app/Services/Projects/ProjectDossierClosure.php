<?php

namespace App\Services\Projects;

use App\Models\AuditLog;
use App\Models\Installation;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectDossierClosure
{
    /**
     * The checks of record() for the close action, readable before deciding. Only «economic» admits an exception.
     *
     * @return list<array{key: string, label: string, done: bool, detail: string, href: string|null, action: string|null}>
     */
    public function requirements(Installation $installation, User $user): array
    {
        $orders = $installation->workOrders()->whereIn('kind', ['installation', 'commissioning'])->get(['id', 'status']);
        $completed = $orders->where('status', 'completed')->count();
        $open = $orders->whereNotIn('status', ['completed', 'cancelled'])->count();
        $quote = $installation->quotes()->where('status', 'accepted')->latest('id')->first();
        $pendingTasks = $installation->activities()->where('required_for_closure', true)->where('status', '!=', 'completed')->count();
        ['invoiced' => $invoiced, 'collected' => $collected, 'drafts' => $drafts] = app(ProjectBilling::class)->for($installation);
        $amount = round((float) $quote?->amount, 2);
        $euros = fn (float $value) => number_format($value, 2, ',', '.').' €';
        $quotes = $user->can('manage-quotes');

        return [
            ['key' => 'execution', 'label' => 'Trabajos terminados', 'done' => $completed > 0 && $open === 0,
                'detail' => $orders->isEmpty() ? 'Todavía no hay órdenes de instalación o puesta en marcha.' : $completed.' terminadas · '.$open.' pendientes.',
                'href' => $user->can('manage-operations') ? '/work-orders?installation='.$installation->id : null, 'action' => 'Ver órdenes'],
            ['key' => 'quote', 'label' => 'Presupuesto aceptado', 'done' => (bool) $quote, 'detail' => $quote ? $quote->number : 'No hay ningún presupuesto aceptado.',
                'href' => $quotes ? '/quotes'.($quote ? '/'.$quote->id : '') : null, 'action' => $quote ? 'Ver presupuesto' : 'Ver presupuestos'],
            ['key' => 'tasks', 'label' => 'Tareas obligatorias resueltas', 'done' => $pendingTasks === 0, 'detail' => $pendingTasks ? $pendingTasks.' pendientes.' : 'No queda ninguna pendiente.',
                'href' => $user->can('manage-operations') ? '/operations/activities?installation='.$installation->id : null, 'action' => 'Ver tareas'],
            ['key' => 'delivery', 'label' => 'Entrega de documentación confirmada', 'done' => (bool) $installation->dossier_delivery_confirmed_at,
                'detail' => $installation->dossier_delivery_confirmed_at ? 'Confirmada el '.$installation->dossier_delivery_confirmed_at->format('d/m/Y').'.' : 'Confírmala cuando hayas revisado y entregado la documentación.', 'href' => null, 'action' => null],
            ['key' => 'economic', 'label' => 'Facturado y cobrado', 'done' => $quote && $invoiced >= $amount && $collected >= $amount && $drafts->isEmpty(),
                'detail' => $user->can('view-finance') ? 'Facturado '.$euros($invoiced).' y cobrado '.$euros($collected).($quote ? ' de '.$euros($amount) : '').($drafts->isNotEmpty() ? ' · '.$drafts->count().' facturas en borrador' : '').'.' : 'Sin permiso para consultar importes.',
                'href' => $quote && $quotes ? '/quotes/'.$quote->id.'?tab=billing' : null, 'action' => 'Ver cobros y facturas'],
        ];
    }

    public function record(Installation $installation, User $actor, array $data): void
    {
        abort_unless($actor->can('manage-admin'), 403);
        $data['reason'] ??= null;
        DB::transaction(function () use ($installation, $actor, $data) {
            Quote::where('installation_id', $installation->id)->orderBy('id')->lockForUpdate()->get(['id']);
            $locked = Installation::lockForUpdate()->findOrFail($installation->id);
            if ((int) $locked->dossier_revision !== (int) $data['expected_revision'] || $locked->updated_at->toISOString() !== Carbon::parse($data['expected_updated_at'])->toISOString()) {
                throw ValidationException::withMessages(['expected_updated_at' => 'El expediente ha cambiado. Recarga antes de registrar la decisión.']);
            }
            $basis = [];
            $before = $locked->only(['technical_validation_required', 'dossier_closed_at', 'dossier_closed_by', 'dossier_closure_reason', 'dossier_delivery_confirmed_at', 'dossier_delivery_confirmed_by']);
            if ($data['action'] === 'set_required_tasks') {
                abort_if($locked->dossier_closed_at, 422, 'Reabre el expediente para cambiar requisitos.');
                $ids = $data['required_activity_ids'] ?? [];
                $activities = $locked->activities()->whereNull('work_order_id')->lockForUpdate()->get();
                abort_unless(collect($ids)->diff($activities->pluck('id'))->isEmpty(), 422, 'Las tareas deben pertenecer a este expediente.');
                $before['required_activity_ids'] = $activities->where('required_for_closure', true)->pluck('id')->all();
                foreach ($activities as $activity) {
                    $activity->update(['required_for_closure' => in_array($activity->id, $ids)]);
                }
                $locked->update(['dossier_delivery_confirmed_at' => null, 'dossier_delivery_confirmed_by' => null]);
            } elseif ($data['action'] === 'confirm_delivery') {
                abort_if($locked->dossier_closed_at, 422, 'El expediente ya está cerrado.');
                if ($locked->activities()->where('required_for_closure', true)->where('status', '!=', 'completed')->exists()) {
                    throw ValidationException::withMessages(['action' => 'Completa las tareas documentales obligatorias antes de confirmar la entrega.']);
                }
                $locked->update(['dossier_delivery_confirmed_at' => now(), 'dossier_delivery_confirmed_by' => $actor->id]);
            } elseif (in_array($data['action'], ['require_technical', 'waive_technical'], true)) {
                abort_if($locked->dossier_closed_at, 422, 'Reabre el expediente para cambiar sus requisitos.');
                $locked->update(['technical_validation_required' => $data['action'] === 'require_technical']);
            } elseif ($data['action'] === 'reopen') {
                if (! $locked->dossier_closed_at) {
                    return;
                }
                $locked->update(['dossier_closed_at' => null, 'dossier_closed_by' => null, 'dossier_closure_reason' => null, 'dossier_delivery_confirmed_at' => null, 'dossier_delivery_confirmed_by' => null]);
            } else {
                if ($locked->dossier_closed_at) {
                    return;
                }
                $orders = $locked->workOrders()->whereIn('kind', ['installation', 'commissioning'])->lockForUpdate()->get();
                if (! $orders->contains('status', 'completed') || $orders->whereNotIn('status', ['completed', 'cancelled'])->isNotEmpty()) {
                    throw ValidationException::withMessages(['action' => 'Completa las órdenes de instalación y puesta en marcha pendientes antes del cierre administrativo.']);
                }
                if (! $locked->dossier_delivery_confirmed_at || $locked->activities()->where('required_for_closure', true)->where('status', '!=', 'completed')->exists()) {
                    throw ValidationException::withMessages(['action' => 'Revisa los requisitos documentales y confirma expresamente la entrega antes de cerrar.']);
                }
                $quote = $locked->quotes()->where('status', 'accepted')->latest('id')->first();
                ['invoiced' => $invoiced, 'collected' => $collected, 'drafts' => $drafts] = app(ProjectBilling::class)->for($locked, lock: true);
                if (! $quote) {
                    throw ValidationException::withMessages(['action' => 'Se requiere un presupuesto aceptado para cerrar el expediente.']);
                }
                $economicPending = $invoiced < round((float) $quote->amount, 2) || $collected < round((float) $quote->amount, 2) || $drafts->isNotEmpty();
                if ($economicPending && ! ($data['economic_exception'] ?? false)) {
                    throw ValidationException::withMessages(['action' => 'Hay cobros o facturas pendientes. Resuélvelos o autoriza expresamente una excepción económica con motivo como administrador.']);
                }
                $basis = ['economic_exception' => $economicPending, 'economic_exception_reason' => $economicPending ? $data['reason'] : null, 'draft_invoice_ids' => $drafts->pluck('id')->all(), 'quote_id' => $quote->id, 'quote_version' => $quote->version, 'contract_amount' => $quote->amount, 'invoiced_amount' => $invoiced, 'collected_amount' => $collected, 'completed_order_ids' => $orders->where('status', 'completed')->pluck('id')->all()];
                $locked->update(['dossier_closed_at' => now(), 'dossier_closed_by' => $actor->id, 'dossier_closure_reason' => $data['reason']]);
            }
            $locked->increment('dossier_revision');
            AuditLog::create(['user_id' => $actor->id, 'event' => 'project_dossier_'.$data['action'], 'auditable_type' => $locked->getMorphClass(), 'auditable_id' => $locked->id, 'old_values' => $before, 'new_values' => [...$locked->only(array_keys($before)), 'required_activity_ids' => $locked->activities()->where('required_for_closure', true)->pluck('id')->all(), 'dossier_revision' => $locked->dossier_revision, 'closure_basis' => $basis, 'reason' => $data['reason']]]);
        });
    }
}
