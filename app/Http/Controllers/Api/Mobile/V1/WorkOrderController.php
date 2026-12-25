<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\Installation;
use App\Models\Product;
use App\Models\StockReservation;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use App\Models\WorkOrderChecklistItem;
use App\Models\WorkOrderCrewMember;
use App\Rules\SafeUpload;
use App\Services\Inventory\StockAvailability;
use App\Services\Inventory\WorkOrderMaterialConsumer;
use App\Services\Inventory\WorkOrderMaterialRemover;
use App\Services\Mobile\CustomerContact;
use App\Services\Mobile\MobileInstallationAccess;
use App\Services\Operations\FinancialClearanceGuard;
use App\Services\Work\WorkOrderEvidenceRequirements;
use App\Services\Work\WorkOrderPlanningReadiness;
use App\Services\Work\WorkOrderSignatureWriter;
use App\Services\Work\WorkOrderStateManager;
use App\Services\Work\WorkOrderWorkflow;
use App\Support\Time\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'updated_after' => ['nullable', 'date'],
            'status' => ['nullable', 'in:planned,in_progress,blocked,completed,cancelled'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'sync' => ['nullable', 'boolean'],
            'cursor' => ['nullable', 'string', 'max:2048'],
            'snapshot_at' => ['nullable', 'date', 'before_or_equal:now'],
        ]);
        $updatedAfter = isset($validated['updated_after'])
            ? CarbonImmutable::parse($validated['updated_after'])->setTimezone(config('app.timezone'))
            : null;
        $query = $this->accessible($request)
            ->with([...WorkOrderCrewMember::NAMES, 'installation.'.CustomerContact::COLUMNS, 'installation:id,person_id,project_reference,service_type,site_name,site_address_line_1,site_city,site_postal_code,site_latitude,site_longitude,cadastral_reference', 'assignedUser:id,name', 'vehicle:id,name,registration', 'checklistItems', 'attachments:id,work_order_id,evidence_key', 'activities:id,work_order_id,blocked_reason,priority', 'serviceTicket.serviceCycleCommitment:id,service_ticket_id,maintenance_plan_version,period_starts_on,period_ends_on,status,schedule_status,schedule_confirmed_at,completion_snapshot,completed_at', 'serviceTicket.maintenancePlan.coveredAssets:id,installation_id,asset_tag,name,category'])
            ->when($updatedAfter, fn (Builder $query, CarbonImmutable $date) => $query->where('updated_at', '>', $date))
            ->when($validated['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status));
        $perPage = $validated['per_page'] ?? 30;

        if ($validated['sync'] ?? false) {
            $snapshotAt = isset($validated['snapshot_at'])
                ? CarbonImmutable::parse($validated['snapshot_at'])->setTimezone(config('app.timezone'))
                : BusinessTime::now();
            $orders = $query
                ->where('updated_at', '<=', $snapshotAt)
                ->orderBy('updated_at')
                ->orderBy('id')
                ->cursorPaginate($perPage);
            $orders->appends([
                'sync' => 1,
                'per_page' => $perPage,
                'updated_after' => $validated['updated_after'] ?? null,
                'status' => $validated['status'] ?? null,
                'snapshot_at' => $snapshotAt->toISOString(),
            ]);

            return response()->json([
                'data' => collect($orders->items())->map(fn (WorkOrder $order) => $this->summary($order)),
                'meta' => [
                    'per_page' => $orders->perPage(),
                    'next_cursor' => $orders->nextCursor()?->encode(),
                    'next_page_url' => $orders->nextPageUrl(),
                    'snapshot_at' => $snapshotAt->toISOString(),
                ],
                'running_time_entry' => $this->runningTimeEntry($request),
            ]);
        }

        $orders = $query
            ->orderByRaw("case when status = 'completed' then 1 else 0 end")
            ->orderBy('scheduled_start')
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json([
            'data' => collect($orders->items())->map(fn (WorkOrder $order) => $this->summary($order)),
            'meta' => ['current_page' => $orders->currentPage(), 'last_page' => $orders->lastPage(), 'per_page' => $orders->perPage(), 'total' => $orders->total()],
            'running_time_entry' => $this->runningTimeEntry($request),
        ]);
    }

    public function show(Request $request, WorkOrder $workOrder, WorkOrderPlanningReadiness $readiness): JsonResponse
    {
        $this->ensureAccess($request, $workOrder);
        $workOrder->load(['installation', 'assignedUser:id,name', 'timeEntries.user:id,name', 'checklistItems', 'attachments', 'stockReservations' => fn ($query) => $query->listed()->orderBy('id'), 'stockReservations.product:id,sku,name,track_serials', 'stockReservations.warehouse:id,code,name', 'activities:id,work_order_id,blocked_reason,priority', 'serviceTicket.serviceCycleCommitment:id,service_ticket_id,maintenance_plan_version,period_starts_on,period_ends_on,status,schedule_status,schedule_confirmed_at,completion_snapshot,completed_at', 'serviceTicket.maintenancePlan.coveredAssets:id,installation_id,asset_tag,name,category']);

        return response()->json(['data' => [...$this->summary($workOrder),
            'instructions' => $workOrder->instructions,
            'completion_notes' => $workOrder->completion_notes,
            'signed_by_name' => $workOrder->signed_by_name,
            'signed_at' => $workOrder->signed_at?->toISOString(),
            'checklist' => $workOrder->checklistItems->map(fn ($item) => [
                'id' => $item->id, 'position' => $item->position, 'label' => $item->label,
                'is_required' => $item->is_required, 'completed_at' => $item->completed_at?->toISOString(), 'notes' => $item->notes,
            ]),
            'time_entries' => $workOrder->timeEntries->map(fn ($entry) => [
                'id' => $entry->id, 'client_uuid' => $entry->client_uuid, 'started_at' => $entry->started_at->toISOString(), 'ended_at' => $entry->ended_at?->toISOString(),
                'duration_minutes' => $entry->duration_minutes, 'travel_km' => (float) $entry->travel_km, 'notes' => $entry->notes,
            ]),
            'attachments' => $workOrder->attachments->map(fn ($attachment) => [
                'id' => $attachment->id, 'kind' => $attachment->kind, 'original_name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type, 'size' => $attachment->size, 'caption' => $attachment->caption,
                'evidence_key' => $attachment->evidence_key,
            ]),
            'materials' => $workOrder->stockReservations->map(fn (StockReservation $reservation) => $this->material($reservation, $workOrder)),
            'planning_readiness' => $readiness->for($workOrder),
        ]]);
    }

    public function startTimer(Request $request, WorkOrder $workOrder, WorkOrderStateManager $states): JsonResponse
    {
        $this->ensureAccess($request, $workOrder);
        $data = $request->validate([
            'client_uuid' => ['nullable', 'uuid', Rule::unique('time_entries', 'client_uuid')],
            'started_at' => ['nullable', 'date', 'before_or_equal:now', 'after_or_equal:'.BusinessTime::now()->subDays(7)->toISOString()],
            'expected_updated_at' => ['nullable', 'date'],
        ]);
        $startedAt = isset($data['started_at']) ? BusinessTime::parse($data['started_at'], 'started_at') : BusinessTime::now();
        [$entry, $updatedAt] = DB::transaction(function () use ($request, $workOrder, $states, $data, $startedAt): array {
            Installation::query()->whereKey($workOrder->installation_id)->lockForUpdate()->firstOrFail();
            $locked = WorkOrder::query()->lockForUpdate()->findOrFail($workOrder->id);
            User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $this->ensureAccess($request, $locked);
            abort_if(TimeEntry::where('user_id', $request->user()->id)->whereNull('ended_at')->exists(), 422, __('You already have a running timer.'));
            $states->transition($locked, 'in_progress', expectedUpdatedAt: $data['expected_updated_at'] ?? null);
            $entry = TimeEntry::create(['client_uuid' => $data['client_uuid'] ?? null, 'work_order_id' => $locked->id, 'user_id' => $request->user()->id, 'created_by' => $request->user()->id, 'started_at' => $startedAt, 'hourly_cost' => config('work.default_hourly_cost'), 'mileage_rate' => config('work.mileage_rate')]);

            return [$entry, $locked->refresh()->updated_at->toISOString()];
        });

        return response()->json(['data' => ['id' => $entry->id, 'client_uuid' => $entry->client_uuid, 'started_at' => $entry->started_at->toISOString(), 'work_order_updated_at' => $updatedAt]], 201);
    }

    public function complete(Request $request, WorkOrder $workOrder, WorkOrderStateManager $states): JsonResponse
    {
        $this->ensureLeads($request, $workOrder);
        $data = $request->validate([
            'completion_notes' => ['required', 'string', 'max:5000'],
            'expected_updated_at' => ['nullable', 'date'],
        ]);
        $updated = $states->transition($workOrder, 'completed', $data['completion_notes'], expectedUpdatedAt: $data['expected_updated_at'] ?? null, actorId: $request->user()->id, authorizeLocked: fn (WorkOrder $locked) => $this->ensureLeads($request, $locked));
        $updated->load(['installation', 'assignedUser:id,name', 'checklistItems']);

        return response()->json(['data' => [
            ...$this->summary($updated),
            'completion_notes' => $updated->completion_notes,
            'completed_at' => $updated->completed_at?->toISOString(),
        ]]);
    }

    public function changeStatus(Request $request, WorkOrder $workOrder, WorkOrderStateManager $states): JsonResponse
    {
        $this->ensureLeads($request, $workOrder);
        $data = $request->validate([
            'status' => ['required', Rule::in(['blocked', 'planned', 'in_progress'])],
            'blocked_reason' => ['nullable', 'string', 'max:1000', 'required_if:status,blocked'],
            'expected_updated_at' => ['nullable', 'date'],
        ]);
        if ($data['status'] === 'blocked') {
            abort_if(TimeEntry::where('work_order_id', $workOrder->id)->where('user_id', $request->user()->id)->whereNull('ended_at')->exists(), 422, __('Stop the running timer before blocking the work order.'));
        }
        $updated = $states->transition(
            $workOrder,
            $data['status'],
            blockedReason: $data['blocked_reason'] ?? null,
            expectedUpdatedAt: $data['expected_updated_at'] ?? null,
            authorizeLocked: fn (WorkOrder $locked) => $this->ensureLeads($request, $locked),
        );
        $updated->load(['installation', 'assignedUser:id,name', 'checklistItems', 'activities:id,work_order_id,blocked_reason,priority']);

        return response()->json(['data' => $this->summary($updated)]);
    }

    public function consumeMaterial(Request $request, WorkOrder $workOrder, StockReservation $reservation, WorkOrderMaterialConsumer $consumer): JsonResponse
    {
        $this->ensureLeads($request, $workOrder);
        abort_unless($reservation->work_order_id === $workOrder->id, 404);
        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0'],
            'serials' => ['nullable', 'string', 'max:10000'],
        ]);
        $updated = DB::transaction(function () use ($request, $workOrder, $reservation, $consumer, $data): StockReservation {
            $installation = Installation::query()->whereKey($workOrder->installation_id);
            (DB::getDriverName() === 'pgsql' ? $installation->lock('for no key update') : $installation->lockForUpdate())->firstOrFail();
            Warehouse::query()->whereKey($reservation->warehouse_id)->lockForUpdate()->firstOrFail();
            $query = WorkOrder::query();
            $locked = (DB::getDriverName() === 'pgsql' ? $query->lock('for no key update') : $query->lockForUpdate())->findOrFail($workOrder->id);
            abort_unless($locked->installation_id === $workOrder->installation_id, 409);
            $this->ensureLeads($request, $locked);

            return $consumer->consume($locked, $reservation, (float) $data['quantity'], $data['serials'] ?? null, $request->user()->id);
        });

        return response()->json(['data' => $this->material($updated, $workOrder)]);
    }

    public function releaseMaterial(Request $request, WorkOrder $workOrder, StockReservation $reservation, WorkOrderMaterialRemover $remover): JsonResponse
    {
        $this->ensureLeads($request, $workOrder);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $updated = $remover->release($workOrder, $reservation, $data['reason'] ?? null, fn (WorkOrder $order) => $this->ensureLeads($request, $order));

        return response()->json(['data' => $this->material($updated, $workOrder)]);
    }

    public function returnMaterial(Request $request, WorkOrder $workOrder, StockReservation $reservation, WorkOrderMaterialRemover $remover): JsonResponse
    {
        $this->ensureLeads($request, $workOrder);
        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'serials' => ['nullable', 'string', 'max:10000'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $updated = $remover->giveBack($workOrder, $reservation, (float) $data['quantity'], $data['serials'] ?? null, $data['reason'] ?? null, $request->user()->id, fn (WorkOrder $order) => $this->ensureLeads($request, $order));

        return response()->json(['data' => $this->material($updated, $workOrder)]);
    }

    /** Material no reservado: reserva y consume en una sola operación, con las mismas comprobaciones que la web. */
    public function consumeUnplannedMaterial(Request $request, WorkOrder $workOrder, StockAvailability $availability, WorkOrderMaterialConsumer $consumer, FinancialClearanceGuard $financialClearance): JsonResponse
    {
        $this->ensureLeads($request, $workOrder);
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_usable', true)->where('is_active', true)],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('track_stock', true)->where('is_active', true)],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'serials' => ['nullable', 'string', 'max:10000'],
        ]);

        $reservation = DB::transaction(function () use ($data, $workOrder, $availability, $consumer, $financialClearance, $request): StockReservation {
            $installation = Installation::query()->whereKey($workOrder->installation_id);
            (DB::getDriverName() === 'pgsql' ? $installation->lock('for no key update') : $installation->lockForUpdate())->firstOrFail();
            Warehouse::query()->whereKey($data['warehouse_id'])->lockForUpdate()->firstOrFail();
            $query = WorkOrder::query();
            $locked = (DB::getDriverName() === 'pgsql' ? $query->lock('for no key update') : $query->lockForUpdate())->findOrFail($workOrder->id);
            abort_unless($locked->installation_id === $workOrder->installation_id, 409);
            $this->ensureLeads($request, $locked);
            // En una orden cerrada ya no se podría devolver.
            WorkOrderMaterialRemover::assertOpen($locked);
            $financialClearance->assertAllows($locked->loadMissing('installation')->installation, 'reserve');
            $product = Product::findOrFail($data['product_id']);
            $quantity = (float) $data['quantity'];
            if ($product->track_serials && floor($quantity) !== $quantity) {
                throw ValidationException::withMessages(['quantity' => __('Serialized products must be reserved in whole units.')]);
            }
            if ($availability->available((int) $data['warehouse_id'], (int) $data['product_id']) < $quantity) {
                throw ValidationException::withMessages(['quantity' => __('The requested quantity is not available.')]);
            }
            $reservation = StockReservation::create([
                'warehouse_id' => $data['warehouse_id'],
                'product_id' => $data['product_id'],
                'quantity' => $quantity,
                'installation_id' => $locked->installation_id,
                'work_order_id' => $locked->id,
                'consumed_quantity' => 0,
                'status' => 'active',
            ]);

            return $consumer->consume($locked, $reservation, $quantity, $data['serials'] ?? null, $request->user()->id);
        });

        return response()->json(['data' => $this->material($reservation, $workOrder)], 201);
    }

    public function stopTimer(Request $request, TimeEntry $timeEntry): JsonResponse
    {
        return $this->stop($request, $timeEntry);
    }

    public function stopTimerByClient(Request $request, string $clientUuid): JsonResponse
    {
        $timeEntry = TimeEntry::where('user_id', $request->user()->id)->where('client_uuid', $clientUuid)->firstOrFail();

        return $this->stop($request, $timeEntry);
    }

    private function stop(Request $request, TimeEntry $timeEntry): JsonResponse
    {
        $timeEntry = DB::transaction(function () use ($request, $timeEntry): TimeEntry {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($timeEntry->work_order_id);
            $this->ensureAccess($request, $order);
            $locked = TimeEntry::query()->lockForUpdate()->findOrFail($timeEntry->id);
            abort_unless($locked->work_order_id === $order->id && $locked->user_id === $request->user()->id && ! $locked->ended_at, 403);
            $data = $request->validate([
                'ended_at' => ['nullable', 'date', 'before_or_equal:now', 'after_or_equal:'.$locked->started_at->toISOString()],
                'travel_km' => ['nullable', 'numeric', 'min:0'],
                'notes' => ['nullable', 'string'],
            ]);
            $endedAt = isset($data['ended_at']) ? BusinessTime::parse($data['ended_at'], 'ended_at') : BusinessTime::now();
            $locked->assertUnambiguousStart();
            $locked->update([...$data, 'ended_at' => $endedAt, 'duration_minutes' => max(1, (int) round($locked->started_at->diffInMinutes($endedAt)))]);

            return $locked;
        });

        return response()->json(['data' => ['id' => $timeEntry->id, 'client_uuid' => $timeEntry->client_uuid, 'ended_at' => $timeEntry->ended_at->toISOString(), 'duration_minutes' => $timeEntry->duration_minutes]]);
    }

    public function updateChecklist(Request $request, WorkOrder $workOrder, WorkOrderChecklistItem $item): JsonResponse
    {
        $this->ensureAccess($request, $workOrder);
        abort_unless($item->work_order_id === $workOrder->id, 404);
        $data = $request->validate(['completed' => ['required', 'boolean'], 'notes' => ['nullable', 'string']]);
        $item = DB::transaction(function () use ($request, $workOrder, $item, $data): WorkOrderChecklistItem {
            $lockedOrder = WorkOrder::query()->lockForUpdate()->findOrFail($workOrder->id);
            $this->ensureAccess($request, $lockedOrder);
            $lockedItem = WorkOrderChecklistItem::query()->lockForUpdate()->findOrFail($item->id);
            abort_unless($lockedItem->work_order_id === $lockedOrder->id, 404);
            // A queued retry that changes nothing must still succeed after the order is closed.
            if ((bool) $data['completed'] !== (bool) $lockedItem->completed_at || ($data['notes'] ?? $lockedItem->notes) !== $lockedItem->notes) {
                $lockedOrder->assertOpen();
            }
            $lockedItem->update(['completed_at' => $data['completed'] ? BusinessTime::now() : null, 'completed_by' => $data['completed'] ? $request->user()->id : null, 'notes' => $data['notes'] ?? $lockedItem->notes]);

            return $lockedItem;
        });

        return response()->json(['data' => ['id' => $item->id, 'completed_at' => $item->completed_at?->toISOString(), 'notes' => $item->notes]]);
    }

    public function uploadAttachment(Request $request, WorkOrder $workOrder, WorkOrderEvidenceRequirements $evidence): JsonResponse
    {
        $this->ensureAccess($request, $workOrder);
        $data = $request->validate([
            'file' => ['required', 'file', new SafeUpload(['jpg', 'jpeg', 'png', 'webp', 'pdf'], 12288)],
            'caption' => ['nullable', 'string', 'max:500'],
            'evidence_key' => ['nullable', 'string', Rule::in($evidence->allowedKeys($workOrder))],
        ]);
        $file = $data['file'];
        $path = null;
        try {
            $attachment = DB::transaction(function () use ($request, $workOrder, $evidence, $data, $file, &$path): WorkOrderAttachment {
                Installation::query()->whereKey($workOrder->installation_id)->lockForUpdate()->firstOrFail();
                $locked = WorkOrder::query()->lockForUpdate()->findOrFail($workOrder->id);
                abort_unless($locked->installation_id === $workOrder->installation_id, 409);
                $this->ensureAccess($request, $locked);
                $request->validate(['evidence_key' => ['nullable', 'string', Rule::in($evidence->allowedKeys($locked))]]);
                $kind = str_starts_with($file->getMimeType() ?: '', 'image/') ? 'photo' : 'document';
                $key = $data['evidence_key'] ?? null;
                $version = $kind === 'document' && $key
                    ? ((int) WorkOrderAttachment::query()->where('kind', 'document')->where('evidence_key', $key)->whereHas('workOrder', fn ($query) => $query->where('installation_id', $locked->installation_id))->max('document_version')) + 1
                    : 1;
                $directory = "work-orders/{$locked->id}";
                $path = $directory.'/'.$file->hashName();
                if (Storage::disk(config('filesystems.private'))->putFileAs($directory, $file, basename($path)) === false) {
                    throw new \RuntimeException('Could not store work order attachment.');
                }

                return $locked->attachments()->create([
                    'uploaded_by' => $request->user()->id,
                    'kind' => $kind,
                    'original_name' => $file->getClientOriginalName(),
                    'path' => $path,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'size' => $file->getSize(),
                    'caption' => $data['caption'] ?? null,
                    'evidence_key' => $key,
                    'document_version' => $version,
                ]);
            });
        } catch (\Throwable $exception) {
            if (is_string($path)) {
                Storage::disk(config('filesystems.private'))->delete($path);
            }
            throw $exception;
        }

        return response()->json(['data' => [
            'id' => $attachment->id,
            'kind' => $attachment->kind,
            'original_name' => $attachment->original_name,
            'mime_type' => $attachment->mime_type,
            'size' => $attachment->size,
            'caption' => $attachment->caption,
            'evidence_key' => $attachment->evidence_key,
        ]], 201);
    }

    public function uploadSignature(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->ensureLeads($request, $workOrder);
        $data = $request->validate([
            'signed_by_name' => ['required', 'string', 'max:255'],
            'signature' => ['required', 'file', new SafeUpload(['png'], 750)],
        ]);
        $workOrder->assertOpen();
        $binary = $data['signature']->get();
        abort_unless(str_starts_with($binary, "\x89PNG\r\n\x1a\n"), 422, __('Invalid signature data.'));

        $workOrder = app(WorkOrderSignatureWriter::class)->replace($workOrder, $data['signed_by_name'], $binary, fn (WorkOrder $locked) => $this->ensureLeads($request, $locked));

        return response()->json(['data' => [
            'signed_by_name' => $workOrder->signed_by_name,
            'signed_at' => $workOrder->signed_at->toISOString(),
        ]], 201);
    }

    public function recordArrival(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $this->ensureAccess($request, $workOrder);
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_meters' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'arrived_at' => ['required', 'date', 'before_or_equal:now'],
        ]);
        $visit = DB::transaction(function () use ($request, $workOrder, $data) {
            $locked = WorkOrder::query()->lockForUpdate()->findOrFail($workOrder->id);
            $this->ensureAccess($request, $locked);

            return $locked->visits()->create([...$data, 'user_id' => $request->user()->id]);
        });

        return response()->json(['data' => [
            'id' => $visit->id,
            'latitude' => (float) $visit->latitude,
            'longitude' => (float) $visit->longitude,
            'accuracy_meters' => $visit->accuracy_meters !== null ? (float) $visit->accuracy_meters : null,
            'arrived_at' => $visit->arrived_at->toISOString(),
        ]], 201);
    }

    private function accessible(Request $request): Builder
    {
        return MobileInstallationAccess::withConfirmedSchedule(WorkOrder::query())
            ->when(! $request->user()->hasRole('admin'), fn (Builder $query) => $query->involving($request->user()->id));
    }

    private function ensureAccess(Request $request, WorkOrder $workOrder): void
    {
        abort_unless($this->accessible($request)->whereKey($workOrder->id)->exists(), 403);
    }

    private function leads(Request $request, WorkOrder $workOrder): bool
    {
        return $request->user()->hasRole('admin') || $workOrder->assigned_user_id === $request->user()->id;
    }

    private function ensureLeads(Request $request, WorkOrder $workOrder): void
    {
        $this->ensureAccess($request, $workOrder);
        abort_unless($this->leads($request, $workOrder), 403, __('Only the person in charge of this work order can do this.'));
    }

    /** @return array<string, mixed>|null */
    private function runningTimeEntry(Request $request): ?array
    {
        $entry = TimeEntry::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('ended_at')
            ->whereIn('work_order_id', $this->accessible($request)->select('id'))
            ->first();

        return $entry ? [
            'id' => $entry->id,
            'client_uuid' => $entry->client_uuid,
            'started_at' => $entry->started_at->toISOString(),
            'work_order_id' => $entry->work_order_id,
        ] : null;
    }

    /** @return array<string, mixed> */
    private function summary(WorkOrder $order): array
    {
        $evidence = app(WorkOrderEvidenceRequirements::class);
        $leads = $this->leads(request(), $order);
        $order->loadMissing(WorkOrderCrewMember::NAMES);

        return ['id' => $order->id, 'number' => $order->number, 'title' => $order->title, 'status' => $order->status,
            // The rest of the team works on the order; its state is changed by the person in charge.
            'allowed_transitions' => $leads ? ($order->allowed_transitions_snapshot ?: WorkOrderWorkflow::DEFAULT_TRANSITIONS)[$order->status] ?? [] : [],
            'can_lead' => $leads,
            'crew' => $order->crew->map(fn (WorkOrderCrewMember $member) => ['key' => $member->key, 'id' => $member->user_id, 'name' => $member->name, 'roles' => $member->roles ?? []])->values(),
            'scheduled_start' => $order->scheduled_start?->toISOString(), 'scheduled_end' => $order->scheduled_end?->toISOString(),
            'updated_at' => $order->updated_at->toISOString(), 'assigned_user' => $order->assignedUser?->only(['id', 'name']),
            'vehicle' => $order->vehicle?->only(['id', 'name', 'registration']),
            'priority' => $order->relationLoaded('activities') ? ($order->activities->first()?->priority ?? ($order->kind === 'repair' ? 'high' : 'normal')) : ($order->kind === 'repair' ? 'high' : 'normal'),
            'signed_by_name' => $order->signed_by_name, 'signed_at' => $order->signed_at?->toISOString(),
            'required_evidence' => $order->required_evidence ?? [], 'evidence_progress' => $evidence->progress($order),
            'handover_documents' => $order->handover_documents ?? [],
            'blocked_reason' => $order->relationLoaded('activities') ? $order->activities->first()?->blocked_reason : null,
            'service_plan' => $this->servicePlan($order),
            'service_cycle' => $this->serviceCycle($order),
            'installation' => $order->installation ? ['id' => $order->installation->id, 'project_reference' => $order->installation->project_reference,
                'site_name' => $order->installation->site_name, 'address' => $order->installation->site_address_line_1,
                'service_type' => $order->installation->service_type,
                'city' => $order->installation->site_city, 'postal_code' => $order->installation->site_postal_code,
                'cadastral_reference' => $order->installation->cadastral_reference,
                'latitude' => $order->installation->site_latitude !== null ? (float) $order->installation->site_latitude : null,
                'longitude' => $order->installation->site_longitude !== null ? (float) $order->installation->site_longitude : null,
                ...CustomerContact::forInstallation($order->installation)] : null,
            'checklist' => $order->relationLoaded('checklistItems') ? $order->checklistItems->map(fn ($item) => [
                'id' => $item->id, 'position' => $item->position, 'label' => $item->label, 'is_required' => $item->is_required,
                'completed_at' => $item->completed_at?->toISOString(), 'notes' => $item->notes,
            ])->values() : [],
        ];
    }

    /** @return array<string, mixed>|null */
    private function serviceCycle(WorkOrder $order): ?array
    {
        $commitment = $order->serviceTicket?->serviceCycleCommitment;
        if (! $commitment) {
            return null;
        }

        return [
            'id' => $commitment->id,
            'plan_version' => $commitment->maintenance_plan_version,
            'period_starts_on' => $commitment->period_starts_on->toDateString(),
            'period_ends_on' => $commitment->period_ends_on->toDateString(),
            'schedule_status' => $commitment->schedule_status,
            'schedule_confirmed_at' => $commitment->schedule_confirmed_at?->toISOString(),
            'status' => $commitment->status,
            'completed_at' => $commitment->completed_at?->toISOString(),
            'completion' => $commitment->completion_snapshot ? [
                'checklist_completed' => $commitment->completion_snapshot['checklist']['completed'] ?? 0,
                'evidence_total' => $commitment->completion_snapshot['evidence']['total'] ?? 0,
                'consumed_quantity' => $commitment->completion_snapshot['materials']['consumed_quantity'] ?? 0,
                'minutes' => $commitment->completion_snapshot['time']['minutes'] ?? 0,
                'travel_km' => $commitment->completion_snapshot['time']['travel_km'] ?? 0,
                'assets_serviced' => $commitment->completion_snapshot['assets']['serviced'] ?? 0,
                'next_due_on' => $commitment->completion_snapshot['continuity']['next_due_on_after'] ?? null,
            ] : null,
        ];
    }

    /** @return array<string, mixed>|null */
    private function servicePlan(WorkOrder $order): ?array
    {
        if (! $order->relationLoaded('serviceTicket') || ! $order->serviceTicket?->maintenancePlan) {
            return null;
        }

        $plan = $order->serviceTicket->maintenancePlan;

        return [
            'id' => $plan->id,
            'name' => $plan->name,
            'version' => $order->serviceTicket->maintenance_plan_version ?: $plan->version,
            'service_level' => $plan->service_level,
            'coverage_type' => $plan->coverage_type,
            'included_visits' => $plan->included_visits,
            'response_minutes' => $plan->response_minutes,
            'resolution_minutes' => $plan->resolution_minutes,
            'scope' => $plan->scope,
            'covered_assets' => $plan->coveredAssets->map->only(['id', 'asset_tag', 'name', 'category'])->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function material(StockReservation $reservation, WorkOrder $order): array
    {
        $leads = $this->leads(request(), $order);

        return [
            'id' => $reservation->id,
            'status' => $reservation->status,
            'quantity' => (float) $reservation->quantity,
            'consumed_quantity' => (float) $reservation->consumed_quantity,
            'remaining_quantity' => $reservation->status === 'active' ? max(0, round((float) $reservation->quantity - (float) $reservation->consumed_quantity, 3)) : 0,
            'consumed_serials' => app(WorkOrderMaterialRemover::class)->consumedSerials($order, $reservation),
            'can_release' => $leads && WorkOrderMaterialRemover::canRelease($order, $reservation),
            'can_return' => $leads && WorkOrderMaterialRemover::canReturn($order, $reservation),
            'product' => $reservation->product?->only(['id', 'sku', 'name', 'track_serials']),
            'warehouse' => $reservation->warehouse?->only(['id', 'code', 'name']),
        ];
    }
}
