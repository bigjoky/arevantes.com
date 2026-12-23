<?php

namespace App\Services\Projects;

use App\Models\Installation;
use App\Models\WorkOrder;
use App\Models\WorkOrderTemplate;
use App\Services\Work\TechnicianSchedule;
use App\Services\Work\WorkOrderFactory;
use App\Services\Work\WorkOrderTemplateResolver;
use App\Support\Time\BusinessTime;
use Illuminate\Support\Carbon;

/** The optional first visit planned while registering a project. */
class ProjectSurvey
{
    public function __construct(private TechnicianSchedule $schedule, private WorkOrderTemplateResolver $templates, private WorkOrderFactory $orders) {}

    /**
     * Checks the technician before anything is written.
     *
     * @return array{start: Carbon, end: Carbon, technician: ?int, template: ?WorkOrderTemplate, warningReason: ?string}|null
     */
    public function plan(?string $scheduledAt, string $serviceType, int|string|null $technicianId, ?string $warningReason = null): ?array
    {
        if (blank($scheduledAt)) {
            return null;
        }
        $technician = filled($technicianId) ? (int) $technicianId : null;
        $start = BusinessTime::parse($scheduledAt, 'scheduled_at');
        $template = $this->templates->resolveForServiceType($serviceType, 'survey');
        $end = $start->copy()->addMinutes($template?->estimated_duration_minutes ?? 120);
        $this->schedule->assertAvailable($technician, $start, $end, null, $template?->required_skills ?? [], acceptWarnings: filled($warningReason));

        return compact('start', 'end', 'technician', 'template', 'warningReason');
    }

    /** @param  array{start: Carbon, end: Carbon, technician: ?int, template: ?WorkOrderTemplate, warningReason: ?string}  $plan */
    public function create(Installation $installation, array $plan, string $instructions, int $createdBy): WorkOrder
    {
        return $this->orders->create([
            'installation_id' => $installation->id,
            'work_order_template_id' => $plan['template']?->id,
            'assigned_user_id' => $plan['technician'],
            'title' => __('Initial technical survey'),
            'kind' => 'survey',
            'scheduled_start' => $plan['start'],
            'scheduled_end' => $plan['end'],
            'instructions' => $instructions,
            'schedule_warning_reason' => $plan['warningReason'],
        ], $createdBy);
    }
}
