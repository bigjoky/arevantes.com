<?php

namespace App\Http\Controllers;

use App\Models\Installation;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use App\Models\WorkOrderChecklistItem;
use App\Models\WorkOrderTemplate;
use App\Rules\SafeUpload;
use App\Services\Inventory\ProjectMaterialPlanner;
use App\Services\Operations\FinancialClearanceGuard;
use App\Services\Security\AssignedRecordAccess;
use App\Services\Work\InstallationWorkOrderSynchronizer;
use App\Services\Work\ScheduleWarningException;
use App\Services\Work\TechnicianSchedule;
use App\Services\Work\WorkOrderEvidenceRequirements;
use App\Services\Work\WorkOrderFactory;
use App\Services\Work\WorkOrderPlanningReadiness;
use App\Services\Work\WorkOrderRescheduler;
use App\Services\Work\WorkOrderSignatureWriter;
use App\Services\Work\WorkOrderStateManager;
use App\Support\Time\BusinessTime;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class WorkOrderController extends Controller
{
    public function index(Request $request, TechnicianSchedule $schedule, ProjectMaterialPlanner $materials, WorkOrderPlanningReadiness $readiness): Response
    {
        $query = WorkOrder::with(['installation:id,project_reference,site_name,status,site_postal_code,site_latitude,site_longitude', 'installation.materialRequirements:id,installation_id', 'assignedUser:id,name', 'assignedUser.fieldServiceProfile', 'stockReservations:id,work_order_id,status', 'template:id,name,allowed_transitions'])->withSum('timeEntries as duration_minutes', 'duration_minutes')->withSum('timeEntries as travel_km', 'travel_km');
        if ($request->user()->hasRole('technician')) {
            $query->where('assigned_user_id', $request->user()->id);
        }
        $orders = $query->orderByRaw("case when status = 'completed' then 1 else 0 end")->orderBy('scheduled_start')->latest('id')->get();
        $planningIssues = $schedule->planningIssues($orders);
        $orders->each(function (WorkOrder $order) use ($planningIssues): void {
            $order->setAttribute('planning_issues', $planningIssues[$order->id] ?? []);
            $order->setAttribute('has_schedule_conflict', collect($planningIssues[$order->id] ?? [])->contains('type', 'overlap'));
            $order->setAttribute('planned_minutes', $order->scheduled_start && $order->scheduled_end ? $order->scheduled_start->diffInMinutes($order->scheduled_end) : $order->estimated_duration_minutes);
            $order->setAttribute('time_variance_minutes', $order->duration_minutes !== null && $order->estimated_duration_minutes !== null ? (int) $order->duration_minutes - $order->estimated_duration_minutes : null);
        });
        $selectedId = (int) $request->integer('work_order');
        $selected = $selectedId ? WorkOrder::with(['installation', 'assignedUser:id,name', 'timeEntries.user:id,name', 'checklistItems', 'attachments.reviewer:id,name', 'attachments.publisher:id,name', 'stockReservations' => fn ($query) => $query->listed(), 'stockReservations.product:id,sku,name,track_serials', 'stockReservations.warehouse:id,code,name', 'purchaseDocuments.supplier:id,legal_name,trade_name'])->find($selectedId) : null;
        if ($selected) {
            $this->ensureAccess($request, $selected);
            $selected->setAttribute('planning_issues', $planningIssues[$selected->id] ?? []);
            $selected->setAttribute('has_schedule_conflict', collect($planningIssues[$selected->id] ?? [])->contains('type', 'overlap'));
            $selected->setAttribute('material_plan', $materials->summary($selected->installation));
            $selected->setAttribute('planning_readiness', $readiness->for($selected));
            $selected->setAttribute('completion_readiness', $this->completionReadiness($selected));
        }

        $canViewFinance = $request->user()->can('view-finance');
        if (! $canViewFinance && $selected) {
            $selected->installation->makeHidden(['estimated_budget']);
            $selected->timeEntries->each(fn ($entry) => $entry->makeHidden(['hourly_cost', 'mileage_rate', 'cost']));
            $selected->purchaseDocuments->each(fn ($document) => $document->makeHidden(['subtotal', 'tax_amount', 'shipping_cost', 'amount', 'match_variance_amount', 'paid_amount', 'supplier_snapshot']));
            $plan = $selected->material_plan;
            foreach (['planned_cost', 'actual_cost', 'variance'] as $key) {
                $plan[$key] = null;
            }
            $plan['rows'] = collect($plan['rows'])->map(function ($row) {
                foreach (['planned_cost', 'actual_cost', 'cost_variance'] as $key) {
                    $row[$key] = null;
                }

                return $row;
            })->all();
            $selected->setAttribute('material_plan', $plan);
            $planningReadiness = $selected->planning_readiness;
            $planningReadiness['rows'] = collect($planningReadiness['rows'])->map(fn ($row) => [...$row, 'planned_cost' => null, 'actual_cost' => null, 'cost_variance' => null])->all();
            $selected->setAttribute('planning_readiness', $planningReadiness);
        }

        return Inertia::render('work-orders/index', [
            'canViewFinance' => $canViewFinance,
            'workOrders' => $orders, 'selected' => $selected,
            'installations' => Installation::whereNotIn('status', ['completed', 'cancelled'])->orderBy('project_reference')->get(['id', 'project_reference', 'site_name']),
            'users' => User::with('fieldServiceProfile')->whereIn('role', ['technician', 'admin'])->orderBy('name')->get(['id', 'name', 'role']),
            'templates' => WorkOrderTemplate::where('is_active', true)->orderBy('name')->get(),
            'runningEntry' => TimeEntry::with('workOrder:id,number,title')->where('user_id', $request->user()->id)->whereNull('ended_at')->first()?->makeHidden(['hourly_cost', 'mileage_rate', 'cost']),
            'canManage' => $request->user()->can('manage-installations'), 'currentUserId' => $request->user()->id,
            'canPublishCustomerDocuments' => $request->user()->can('publish-customer-documents'),
            'defaults' => ['hourlyCost' => $canViewFinance ? config('work.default_hourly_cost') : null, 'mileageRate' => $canViewFinance ? config('work.mileage_rate') : null],
            'warehouses' => Warehouse::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'code', 'name']),
            'products' => Product::where('track_stock', true)->where('is_active', true)->orderBy('name')->get(['id', 'sku', 'name', 'track_serials']),
            'suppliers' => Supplier::where('is_active', true)->orderBy('legal_name')->get(['id', 'legal_name', 'trade_name']),
            'planningMetrics' => [
                'scheduled' => $orders->whereNotNull('scheduled_start')->whereNotIn('status', ['completed', 'cancelled'])->count(),
                'unscheduled' => $orders->whereNull('scheduled_start')->whereNotIn('status', ['completed', 'cancelled'])->count(),
                'conflicts' => collect($planningIssues)->filter(fn (array $issues) => collect($issues)->contains('type', 'overlap'))->count(),
                'planned_hours' => round($orders->whereNotIn('status', ['completed', 'cancelled'])->sum(fn (WorkOrder $order) => $order->scheduled_start && $order->scheduled_end ? $order->scheduled_start->diffInMinutes($order->scheduled_end) / 60 : 0), 1),
            ],
        ]);
    }

    public function store(Request $request, WorkOrderFactory $factory, TechnicianSchedule $schedule, InstallationWorkOrderSynchronizer $installations): RedirectResponse
    {
        $data = $this->validatedSchedule($request, true);
        $data['kind'] ??= 'installation';
        $data = $factory->prepare($data);
        $warningReason = $request->validate(['schedule_warning_reason' => ['nullable', 'string', 'max:1000']])['schedule_warning_reason'] ?? null;
        $ownerId = isset($data['assigned_user_id']) ? (int) $data['assigned_user_id'] : null;
        $order = $this->explainingWarnings(fn (): WorkOrder => DB::transaction(function () use ($schedule, $factory, $data, $request, $ownerId, $warningReason): WorkOrder {
            $query = Installation::whereKey($data['installation_id']);
            $installation = (DB::getDriverName() === 'pgsql' ? $query->lock('for no key update') : $query->lockForUpdate())->firstOrFail();
            abort_unless(app(AssignedRecordAccess::class)->ownsInstallation($request->user(), $installation), 403);
            $schedule->lockTechnicians([$ownerId]);
            $schedule->assertAvailable($ownerId, $data['scheduled_start'] ?? null, $data['scheduled_end'] ?? null, null, $data['required_skills'] ?? [], $data['service_zone'] ?? null, acceptWarnings: filled($warningReason));

            return $factory->create([...$data, 'schedule_warning_reason' => $warningReason], $request->user()->id);
        }));
        $installations->sync($order);

        return to_route('work-orders.index', ['work_order' => $order->id])->with('toast', ['type' => 'success', 'message' => __('Work order created.')]);
    }

    public function updateSchedule(Request $request, WorkOrder $workOrder, WorkOrderRescheduler $rescheduler, InstallationWorkOrderSynchronizer $installations, FinancialClearanceGuard $financialClearance): RedirectResponse
    {
        app(AssignedRecordAccess::class)->authorize($request->user(), $workOrder, 'assigned_user_id');
        $data = $this->validatedSchedule($request);
        $reason = $request->validate(['reschedule_reason' => ['required', 'string', 'max:1000']])['reschedule_reason'];
        $confirmed = $request->validate(['confirm_warnings' => ['sometimes', 'boolean']])['confirm_warnings'] ?? false;
        $this->explainingWarnings(fn () => $rescheduler->reschedule($workOrder, $data, $reason, $request->user()->id, authorizeLocked: fn (WorkOrder $locked) => app(AssignedRecordAccess::class)->authorize($request->user(), $locked, 'assigned_user_id'), confirmWarnings: (bool) $confirmed));
        $installations->sync($workOrder);

        return back()->with('toast', ['type' => 'success', 'message' => __('Work order schedule updated.')]);
    }

    public function bulkReschedule(Request $request, WorkOrderRescheduler $rescheduler): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.work_order_id' => ['required', 'distinct', 'exists:work_orders,id'],
            'items.*.assigned_user_id' => ['nullable', 'exists:users,id'],
            'items.*.vehicle_id' => ['sometimes', 'nullable', 'exists:operational_vehicles,id'],
            'items.*.vehicle_required' => ['sometimes', 'boolean'],
            'items.*.scheduled_start' => ['required', 'date'],
            'items.*.scheduled_end' => ['required', 'date', 'after:items.*.scheduled_start'],
        ]);
        $batch = $rescheduler->bulk($data['items'], $data['reason'], $request->user()->id, fn (WorkOrder $order) => app(AssignedRecordAccess::class)->authorize($request->user(), $order, 'assigned_user_id'));

        return back()->with('toast', ['type' => 'success', 'message' => __('Work orders rescheduled. Batch: :batch', ['batch' => $batch])]);
    }

    public function update(Request $request, WorkOrder $workOrder, WorkOrderStateManager $states): RedirectResponse
    {
        $this->ensureAccess($request, $workOrder);
        $data = $request->validate(['status' => ['required', Rule::in(['planned', 'in_progress', 'blocked', 'completed', 'cancelled'])], 'completion_notes' => ['nullable', 'string'], 'blocked_reason' => ['nullable', 'string', 'max:1000', 'required_if:status,blocked']], ['blocked_reason.required_if' => __('Explain why the work order is blocked.')]);
        try {
            $states->transition($workOrder, $data['status'], $data['completion_notes'] ?? null, $data['blocked_reason'] ?? null, expectedUpdatedAt: $request->validate(['expected_updated_at' => ['nullable', 'date']])['expected_updated_at'] ?? null, actorId: $request->user()->id);
        } catch (HttpResponseException $e) {
            if ($e->getResponse()->getStatusCode() !== 409) {
                throw $e;
            }
            throw ValidationException::withMessages(['expected_updated_at' => __('This work order changed on the server. Refresh it before retrying.'), 'status' => __('This work order changed on the server. Refresh it before retrying.')]);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages([...$e->errors(), 'status' => collect($e->errors())->flatten()->join(' ')]);
        } catch (HttpExceptionInterface $e) {
            if (! $request->header('X-Inertia') || $e->getStatusCode() !== 422) {
                throw $e;
            }
            throw ValidationException::withMessages(['status' => $e->getMessage()]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => __('Work order updated.')]);
    }

    public function updateDetails(Request $request, WorkOrder $workOrder, InstallationWorkOrderSynchronizer $installations): RedirectResponse
    {
        $this->ensureAccess($request, $workOrder);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::in(['survey', 'installation', 'commissioning', 'maintenance', 'repair'])],
            'estimated_duration_minutes' => ['nullable', 'integer', 'between:1,1440'],
            'required_skills' => ['nullable', 'string', 'max:2000'],
            'service_zone' => ['nullable', 'string', 'max:100'],
            'instructions' => ['nullable', 'string'],
        ]);
        $skills = collect(preg_split('/[,;\n]+/', (string) ($data['required_skills'] ?? '')))
            ->map(fn (string $skill): string => trim($skill))
            ->filter()
            ->unique(fn (string $skill): string => mb_strtolower($skill))
            ->values();
        if ($skills->count() > 20 || $skills->contains(fn (string $skill): bool => mb_strlen($skill) > 100)) {
            throw ValidationException::withMessages([
                'required_skills' => __('Enter no more than 20 skills, with a maximum of 100 characters each.'),
            ]);
        }

        unset($data['required_skills']);
        DB::transaction(function () use ($workOrder, $data, $skills): void {
            $locked = WorkOrder::query()->lockForUpdate()->findOrFail($workOrder->id);
            $locked->assertOpen();
            $locked->update([...$data, 'required_skills' => $skills->all()]);
            $locked->activities()->update([
                'type' => in_array($locked->kind, ['survey', 'maintenance', 'repair'], true) ? 'visit' : 'task',
                'title' => $locked->title,
                'priority' => $locked->kind === 'repair' ? 'high' : 'normal',
            ]);
        });
        $workOrder->refresh();
        $installations->sync($workOrder);

        return back()->with('toast', ['type' => 'success', 'message' => __('Work order details updated.')]);
    }

    public function start(Request $request, WorkOrder $workOrder, WorkOrderStateManager $states, FinancialClearanceGuard $financialClearance): RedirectResponse
    {
        $this->ensureAccess($request, $workOrder);
        $financialClearance->assertAllows($workOrder->loadMissing('installation')->installation, $workOrder->kind);
        DB::transaction(function () use ($request, $workOrder, $states): void {
            User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $locked = WorkOrder::query()->lockForUpdate()->findOrFail($workOrder->id);
            $this->ensureAccess($request, $locked);
            abort_if(TimeEntry::where('user_id', $request->user()->id)->whereNull('ended_at')->exists(), 422, __('You already have a running timer.'));
            TimeEntry::create(['work_order_id' => $locked->id, 'user_id' => $request->user()->id, 'created_by' => $request->user()->id, 'started_at' => BusinessTime::now(), 'hourly_cost' => config('work.default_hourly_cost'), 'mileage_rate' => config('work.mileage_rate')]);
            $states->transition($locked, 'in_progress');
        });

        return back()->with('toast', ['type' => 'success', 'message' => __('Timer started.')]);
    }

    public function stop(Request $request, TimeEntry $timeEntry): RedirectResponse
    {
        abort_unless($timeEntry->user_id === $request->user()->id && ! $timeEntry->ended_at, 403);
        $data = $request->validate(['travel_km' => ['nullable', 'numeric', 'min:0'], 'notes' => ['nullable', 'string']]);
        $ended = BusinessTime::now();
        $timeEntry->assertUnambiguousStart();
        $minutes = max(1, (int) round($timeEntry->started_at->diffInMinutes($ended)));
        $timeEntry->update([...$data, 'ended_at' => $ended, 'duration_minutes' => $minutes]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Timer stopped.')]);
    }

    public function storeTime(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        if (! $request->user()->can('view-finance')) {
            $request->merge(['hourly_cost' => config('work.default_hourly_cost'), 'mileage_rate' => config('work.mileage_rate')]);
        }
        $data = $request->validate(['user_id' => ['required', 'exists:users,id'], 'started_at' => ['required', 'date'], 'ended_at' => ['required', 'date', 'after:started_at'], 'hourly_cost' => ['required', 'numeric', 'min:0'], 'travel_km' => ['nullable', 'numeric', 'min:0'], 'mileage_rate' => ['required', 'numeric', 'min:0'], 'notes' => ['nullable', 'string']]);
        $start = BusinessTime::parse($data['started_at'], 'started_at');
        $end = BusinessTime::parse($data['ended_at'], 'ended_at');
        $workOrder->timeEntries()->create([...$data, 'created_by' => $request->user()->id, 'duration_minutes' => max(1, (int) round($start->diffInMinutes($end)))]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Time entry added.')]);
    }

    public function destroyTime(TimeEntry $timeEntry): RedirectResponse
    {
        abort_if(! $timeEntry->ended_at, 422);
        $timeEntry->delete();

        return back()->with('toast', ['type' => 'success', 'message' => __('Time entry deleted.')]);
    }

    public function toggleChecklist(Request $request, WorkOrder $workOrder, WorkOrderChecklistItem $item): RedirectResponse
    {
        $this->ensureAccess($request, $workOrder);
        abort_unless($item->work_order_id === $workOrder->id, 404);
        $data = $request->validate(['completed' => ['required', 'boolean'], 'notes' => ['nullable', 'string']]);
        $workOrder->assertOpen();
        $item->update(['completed_at' => $data['completed'] ? BusinessTime::now() : null, 'completed_by' => $data['completed'] ? $request->user()->id : null, 'notes' => $data['notes'] ?? $item->notes]);

        return back();
    }

    public function storeAttachments(Request $request, WorkOrder $workOrder, WorkOrderEvidenceRequirements $evidence): RedirectResponse
    {
        $this->ensureAccess($request, $workOrder);
        $data = $request->validate(['files' => ['required', 'array', 'min:1', 'max:12'], 'files.*' => ['file', new SafeUpload(['jpg', 'jpeg', 'png', 'webp', 'pdf'], 12288)], 'caption' => ['nullable', 'string', 'max:500'], 'evidence_key' => ['nullable', 'string', Rule::in($evidence->allowedKeys($workOrder))], 'submit_for_review' => ['nullable', 'boolean']]);
        foreach ($data['files'] as $file) {
            $path = $file->store("work-orders/{$workOrder->id}", config('filesystems.private'));
            $kind = str_starts_with($file->getMimeType() ?: '', 'image/') ? 'photo' : 'document';
            DB::transaction(function () use ($workOrder, $request, $data, $file, $path, $kind): void {
                // Serialize the document series even when it has no attachments yet.
                Installation::query()->whereKey($workOrder->installation_id)->lockForUpdate()->firstOrFail();
                $key = $data['evidence_key'] ?? null;
                $version = $kind === 'document' && $key
                    ? ((int) WorkOrderAttachment::query()->where('kind', 'document')->where('evidence_key', $key)->whereHas('workOrder', fn ($query) => $query->where('installation_id', $workOrder->installation_id))->max('document_version')) + 1
                    : 1;
                $workOrder->attachments()->create([
                    'uploaded_by' => $request->user()->id,
                    'kind' => $kind,
                    'original_name' => $file->getClientOriginalName(),
                    'path' => $path,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'size' => $file->getSize(),
                    'caption' => $data['caption'] ?? null,
                    'evidence_key' => $key,
                    'document_version' => $version,
                    'publication_status' => $kind === 'document' && ($data['submit_for_review'] ?? false) ? 'pending_review' : 'internal',
                    'customer_visible' => false,
                ]);
            });
        }

        return back()->with('toast', ['type' => 'success', 'message' => ($data['submit_for_review'] ?? false) ? __('Document uploaded and sent for validation.') : __('Evidence uploaded.')]);
    }

    public function updateAttachmentPublication(Request $request, WorkOrder $workOrder, WorkOrderAttachment $attachment): RedirectResponse
    {
        $this->ensureAccess($request, $workOrder);
        abort_unless($attachment->work_order_id === $workOrder->id && $attachment->kind === 'document', 404);
        abort_if($request->user()->cannot('publish-customer-documents'), 403);
        $action = $request->validate(['action' => ['required', Rule::in(['publish', 'retract'])]])['action'];

        DB::transaction(function () use ($attachment, $request, $action): void {
            Installation::query()->whereKey($attachment->workOrder->installation_id)->lockForUpdate()->firstOrFail();
            $attachment = WorkOrderAttachment::query()->lockForUpdate()->findOrFail($attachment->id);
            if ($action === 'publish') {
                abort_unless(in_array($attachment->publication_status, ['internal', 'pending_review'], true), 422, __('This document cannot be published from its current status.'));
                $published = $attachment->evidence_key
                    ? WorkOrderAttachment::query()
                        ->where('kind', 'document')
                        ->where('evidence_key', $attachment->evidence_key)
                        ->whereHas('workOrder', fn ($query) => $query->where('installation_id', $attachment->workOrder->installation_id))
                        ->where('publication_status', 'published')
                        ->where('id', '!=', $attachment->id)
                        ->lockForUpdate()
                        ->get()
                    : collect();
                foreach ($published as $previous) {
                    $previous->update(['publication_status' => 'replaced', 'customer_visible' => false]);
                }
                $attachment->update([
                    'publication_status' => 'published',
                    'customer_visible' => true,
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => BusinessTime::now(),
                    'published_by' => $request->user()->id,
                    'published_at' => BusinessTime::now(),
                    'supersedes_attachment_id' => $published->sortByDesc('document_version')->first()?->id,
                ]);

                return;
            }

            abort_unless($attachment->publication_status === 'published', 422, __('Only a published document can be withdrawn.'));
            $attachment->update([
                'publication_status' => 'pending_review',
                'customer_visible' => false,
                'published_by' => null,
                'published_at' => null,
            ]);
        });

        return back()->with('toast', ['type' => 'success', 'message' => $action === 'publish' ? __('Document published in the customer portal.') : __('Document withdrawn from the customer portal.')]);
    }

    public function downloadAttachment(Request $request, WorkOrder $workOrder, WorkOrderAttachment $attachment): StreamedResponse
    {
        $this->ensureAccess($request, $workOrder);
        abort_unless($attachment->work_order_id === $workOrder->id && Storage::disk(config('filesystems.private'))->exists($attachment->path), 404);

        return Storage::disk(config('filesystems.private'))->download($attachment->path, $attachment->original_name, ['Content-Type' => $attachment->mime_type]);
    }

    public function destroyAttachment(Request $request, WorkOrder $workOrder, WorkOrderAttachment $attachment): RedirectResponse
    {
        $this->ensureAccess($request, $workOrder);
        abort_unless($attachment->work_order_id === $workOrder->id, 404);
        abort_if(in_array($attachment->publication_status, ['published', 'replaced'], true), 422, __('Published document versions cannot be deleted.'));
        if (! $workOrder->completed_at || $attachment->created_at->lte($workOrder->completed_at)) {
            // Files added after closing, such as handover documents, can still be corrected.
            $workOrder->assertOpen();
        }
        Storage::disk(config('filesystems.private'))->delete($attachment->path);
        $attachment->delete();

        return back()->with('toast', ['type' => 'success', 'message' => __('Evidence deleted.')]);
    }

    public function sign(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->ensureAccess($request, $workOrder);
        $workOrder->assertOpen();
        $data = $request->validate(['signed_by_name' => ['required', 'string', 'max:255'], 'signature' => ['required', 'string', 'max:1500000']]);
        abort_unless(preg_match('/^data:image\/png;base64,(.+)$/', $data['signature'], $matches), 422, __('Invalid signature data.'));
        $binary = base64_decode($matches[1], true);
        abort_if($binary === false || strlen($binary) > 750000 || ! str_starts_with($binary, "\x89PNG\r\n\x1a\n"), 422, __('Invalid signature data.'));
        app(WorkOrderSignatureWriter::class)->replace($workOrder, $data['signed_by_name'], $binary, fn (WorkOrder $locked) => app(AssignedRecordAccess::class)->authorize($request->user(), $locked, 'assigned_user_id'));

        return back()->with('toast', ['type' => 'success', 'message' => __('Customer signature captured.')]);
    }

    public function signature(Request $request, WorkOrder $workOrder): StreamedResponse
    {
        $this->ensureAccess($request, $workOrder);
        abort_unless($workOrder->signature_path && Storage::disk(config('filesystems.private'))->exists($workOrder->signature_path), 404);

        return Storage::disk(config('filesystems.private'))->download($workOrder->signature_path, "{$workOrder->number}-signature.png", ['Content-Type' => 'image/png', 'Content-Disposition' => 'inline']);
    }

    /** Tells the form which rejections a person may confirm with a reason. */
    private function explainingWarnings(\Closure $action): mixed
    {
        try {
            return $action();
        } catch (ScheduleWarningException $e) {
            throw ValidationException::withMessages(['schedule_warnings' => collect($e->errors())->flatten()->join(' ')]);
        }
    }

    private function ensureAccess(Request $request, WorkOrder $workOrder): void
    {
        if ($request->user()->hasRole('technician')) {
            abort_unless($workOrder->assigned_user_id === $request->user()->id, 403);
        }
    }

    private function validatedSchedule(Request $request, bool $creating = false): array
    {
        if ($request->input('assigned_user_id') === 'none') {
            $request->merge(['assigned_user_id' => null]);
        }

        $data = $request->validate([
            'expected_updated_at' => ['nullable', 'date'],
            'installation_id' => [$creating ? 'required' : 'sometimes', 'exists:installations,id'],
            'vehicle_id' => ['sometimes', 'nullable', 'exists:operational_vehicles,id'],
            'vehicle_required' => ['sometimes', 'boolean'],
            'assigned_user_id' => ['nullable', Rule::exists('users', 'id')->where(fn ($query) => $query->whereIn('role', ['technician', 'admin']))],
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'kind' => ['sometimes', Rule::in(['survey', 'installation', 'commissioning', 'maintenance', 'repair'])],
            'work_order_template_id' => ['nullable', 'exists:work_order_templates,id'],
            'estimated_duration_minutes' => ['nullable', 'integer', 'between:1,1440'],
            'required_skills' => ['nullable', 'array', 'max:20'],
            'required_skills.*' => ['string', 'max:100'],
            'service_zone' => ['nullable', 'string', 'max:100'],
            'scheduled_start' => ['nullable', 'date', 'required_with:scheduled_end'],
            'scheduled_end' => ['nullable', 'date', 'required_with:scheduled_start', 'after:scheduled_start'],
            'instructions' => ['nullable', 'string'],
        ]);
        foreach (['scheduled_start', 'scheduled_end'] as $field) {
            if (! empty($data[$field])) {
                $data[$field] = BusinessTime::parse($data[$field], $field);
            }
        }

        return $data;
    }

    private function syncActivity(WorkOrder $order, int $createdBy): void
    {
        $order->activities()->updateOrCreate([], [
            'installation_id' => $order->installation_id,
            'person_id' => $order->installation->person_id,
            'assigned_user_id' => $order->assigned_user_id,
            'created_by' => $createdBy,
            'type' => in_array($order->kind, ['survey', 'maintenance', 'repair'], true) ? 'visit' : 'task',
            'title' => $order->title,
            'notes' => __('Linked to work order :number.', ['number' => $order->number]),
            'priority' => $order->kind === 'repair' ? 'high' : 'normal',
            'status' => 'pending',
            'starts_at' => $order->scheduled_start,
            'due_at' => $order->scheduled_end,
        ]);
    }

    /** @return array<string, bool> */
    private function completionReadiness(WorkOrder $order): array
    {
        return [
            'timer_stopped' => ! $order->timeEntries()->whereNull('ended_at')->exists(),
            'checklist_complete' => ! $order->checklistItems()->where('is_required', true)->whereNull('completed_at')->exists(),
            'has_signature' => (bool) $order->signed_at,
            'has_photo' => $order->attachments()->where('kind', 'photo')->exists(),
            'has_observations' => filled($order->completion_notes),
        ];
    }
}
