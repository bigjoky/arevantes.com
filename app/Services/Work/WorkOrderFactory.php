<?php

namespace App\Services\Work;

use App\Models\CrmActivity;
use App\Models\Installation;
use App\Models\WorkOrder;
use App\Models\WorkOrderTemplate;
use App\Services\Inventory\WorkOrderKitAllocator;
use App\Services\Operations\FinancialClearanceGuard;
use Illuminate\Support\Facades\DB;

class WorkOrderFactory
{
    public const DEFAULT_TITLES = [
        'survey' => 'Estudio técnico',
        'installation' => 'Instalación',
        'commissioning' => 'Puesta en marcha',
        'maintenance' => 'Mantenimiento',
        'repair' => 'Reparación',
    ];

    public function __construct(
        private ChecklistTemplate $checklists,
        private WorkOrderWorkflow $workflow,
        private FinancialClearanceGuard $financialClearance,
        private WorkOrderTemplateResolver $templates,
        private WorkOrderKitAllocator $kits,
    ) {}

    /** @param array<string, mixed> $data */
    public function prepare(array $data): array
    {
        return $this->templates->applyDefaults($data);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data, ?int $createdBy = null): WorkOrder
    {
        return DB::transaction(function () use ($data, $createdBy): WorkOrder {
            $data = ($data['frozen_technical_contract'] ?? false) ? $data : $this->prepare($data);
            $query = Installation::query();
            $installation = (DB::getDriverName() === 'pgsql' ? $query->lock('for no key update') : $query->lockForUpdate())->findOrFail($data['installation_id']);
            if (filled($data['activity_id'] ?? null)) {
                $sourceActivity = CrmActivity::whereKey($data['activity_id'])->lockForUpdate()->firstOrFail();
                abort_unless($sourceActivity->installation_id === $installation->id, 422);
                $data['vehicle_id'] ??= $sourceActivity->vehicle_id;
                if (! array_key_exists('vehicle_required', $data)) {
                    $data['vehicle_required'] = $sourceActivity->vehicle_required;
                }
                if ($sourceActivity->work_order_id) {
                    return WorkOrder::findOrFail($sourceActivity->work_order_id);
                }
            }
            $template = filled($data['work_order_template_id'] ?? null)
                ? WorkOrderTemplate::where('is_active', true)->findOrFail($data['work_order_template_id'])
                : null;
            $warningReason = $data['schedule_warning_reason'] ?? null;
            $crew = $data['crew'] ?? [];
            unset($data['schedule_warning_reason'], $data['crew']);
            $warnings = [];
            $kind = $data['kind'] ?? $template?->kind ?? 'installation';
            if (isset($data['assigned_user_id'])) {
                $schedule = app(TechnicianSchedule::class);
                $owner = isset($data['assigned_user_id']) ? (int) $data['assigned_user_id'] : null;
                $schedule->lockTechnicians([$owner]);
                $warnings = $schedule->assertAvailable($owner, $data['scheduled_start'] ?? null, $data['scheduled_end'] ?? null, null, $data['required_skills'] ?? $template?->required_skills ?? [], $data['service_zone'] ?? $installation->site_postal_code, exceptActivityId: isset($data['activity_id']) ? (int) $data['activity_id'] : null, acceptWarnings: filled($warningReason));
            }
            $vehicleId = $data['vehicle_id'] ?? null;
            $vehicles = app(VehicleAvailability::class);
            $vehicles->lockVehicles([$vehicleId]);
            if (($vehicleId || ($data['vehicle_required'] ?? false)) && ($data['scheduled_start'] ?? null) && ($data['scheduled_end'] ?? null)) {
                $warnings = [...$warnings, ...app(TechnicianSchedule::class)->assertStaffRecord(isset($data['assigned_user_id']) ? (int) $data['assigned_user_id'] : null, filled($warningReason))];
            }
            if ($vehicleId || ($data['scheduled_start'] ?? null) || ($data['scheduled_end'] ?? null)) {
                $vehicles->assertAvailable($vehicleId ? (int) $vehicleId : null, $data['scheduled_start'] ?? null, $data['scheduled_end'] ?? null, required: (bool) ($data['vehicle_required'] ?? false), exceptActivityId: isset($data['activity_id']) ? (int) $data['activity_id'] : null);
            }
            if (in_array($kind, ['installation', 'commissioning'], true)) {
                app(TechnicalExecutionGuard::class)->assertCanPrepare($installation);
            }
            $order = WorkOrder::create([
                ...$data,
                'created_by' => $createdBy,
                'number' => 'TMP-'.str()->uuid(),
                'title' => $data['title'] ?? $template?->title ?? (self::DEFAULT_TITLES[$kind] ?? ucfirst($kind)),
                'kind' => $kind,
                'status' => 'planned',
                'estimated_duration_minutes' => $data['estimated_duration_minutes'] ?? $template?->estimated_duration_minutes,
                'required_skills' => $data['required_skills'] ?? $template?->required_skills,
                'required_evidence' => $data['required_evidence'] ?? $template?->required_evidence,
                'handover_documents' => $data['handover_documents'] ?? $template?->handover_documents,
                'service_zone' => $data['service_zone'] ?? $installation->site_postal_code,
                'allowed_transitions_snapshot' => ($data['allowed_transitions_snapshot'] ?? null) ?: $template?->allowed_transitions ?: $this->workflow->defaultTransitions(),
            ]);
            if ($vehicleId || ($data['vehicle_required'] ?? false)) {
                $order->vehicleHistory()->create([
                    'old_vehicle_id' => null, 'new_vehicle_id' => $vehicleId,
                    'old_assignee_id' => null, 'new_assignee_id' => $order->assigned_user_id,
                    'old_start_utc' => null, 'old_end_utc' => null,
                    'new_start_utc' => $order->scheduled_start?->copy()->utc(),
                    'new_end_utc' => $order->scheduled_end?->copy()->utc(),
                    'old_required' => false, 'new_required' => (bool) ($data['vehicle_required'] ?? false),
                    'reason' => __('Vehicle assigned when creating the work order.'), 'changed_by' => $createdBy,
                ]);
            }
            $order->update(['number' => 'WO-'.now()->format('Y').'-'.str_pad((string) $order->id, 5, '0', STR_PAD_LEFT)]);
            app(TechnicianSchedule::class)->recordConfirmedWarnings($order, $warnings, (string) $warningReason, $createdBy);
            if ($crew !== []) {
                app(WorkOrderCrew::class)->save($order, $crew, $warningReason, $createdBy);
            }
            $items = array_key_exists('checklist', $data)
                ? $data['checklist']
                : ($template?->checklist ?: $this->checklists->for($installation->service_type, $kind));
            $order->checklistItems()->createMany(collect($items)->map(function ($item, $position): array {
                return is_array($item)
                    ? [...$item, 'position' => $position + 1]
                    : ['label' => $item, 'is_required' => true, 'position' => $position + 1];
            })->all());
            $activity = filled($data['activity_id'] ?? null) ? CrmActivity::findOrFail($data['activity_id']) : new CrmActivity;
            $activity->fill([
                'installation_id' => $installation->id,
                'work_order_id' => $order->id,
                'vehicle_id' => $order->vehicle_id,
                'vehicle_required' => $order->vehicle_required ?? false,
                'person_id' => $installation->person_id,
                'assigned_user_id' => $order->assigned_user_id,
                'created_by' => $createdBy,
                'type' => in_array($kind, ['survey', 'maintenance', 'repair'], true) ? 'visit' : 'task',
                'title' => $order->title,
                'notes' => __('Linked to work order :number.', ['number' => $order->number]),
                'priority' => $kind === 'repair' ? 'high' : 'normal',
                'status' => 'pending',
                'starts_at' => $order->scheduled_start,
                'due_at' => $order->scheduled_end,
            ])->save();
            if (! in_array($installation->financial_status, ['pending', 'partial'], true)) {
                $this->kits->reserveAvailable($order->loadMissing('installation'));
            }

            return $order->load('installation');
        });
    }
}
