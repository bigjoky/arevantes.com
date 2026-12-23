<?php

namespace App\Http\Controllers;

use App\Models\Installation;
use App\Models\OperationalVehicle;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderTemplate;
use App\Services\Operations\OperationsWorkspace;
use App\Services\Planning\WorkforceCapacityForecast;
use App\Services\Security\AssignedRecordAccess;
use App\Services\Work\TechnicianSchedule;
use App\Services\Work\VehicleAvailability;
use App\Support\Time\BusinessTime;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class OperationsWorkspaceController extends Controller
{
    public function dashboard(Request $r, OperationsWorkspace $w)
    {
        // Links saved before the calendar and the task list had their own page.
        if ($r->hasAny(['view', 'focus', 'planning_request', 'type', 'priority', 'q', 'status'])) {
            return app(OperationsController::class)->legacy($r);
        }

        return Inertia::render('operations/dashboard', $w->dashboard($r));
    }

    public function calendar(Request $r, OperationsWorkspace $w, WorkforceCapacityForecast $capacity)
    {
        return Inertia::render('operations/calendar', [...$w->calendar($r),
            // Only calculated when the panel is opened.
            'capacityForecast' => Inertia::optional(fn () => $capacity->forecast($w->range($r)[1], 6, $r->user()))]);
    }

    /** The former planning and agenda pages; both are now the calendar. */
    public function legacyCalendar(Request $r)
    {
        return to_route('operations.calendar', $r->query());
    }

    public function availability(Request $request, WorkOrder $workOrder, TechnicianSchedule $schedule)
    {
        $data = $request->validate(['scheduled_start' => ['required', 'string'], 'scheduled_end' => ['required', 'string'], 'vehicle_id' => ['nullable', 'integer', 'exists:operational_vehicles,id'], 'vehicle_required' => ['sometimes', 'boolean']]);
        $start = BusinessTime::parse($data['scheduled_start'], 'scheduled_start');
        $end = BusinessTime::parse($data['scheduled_end'], 'scheduled_end');

        $vehicles = OperationalVehicle::orderBy('name')->get(['id', 'name', 'registration', 'status'])->map(fn ($vehicle) => [...$vehicle->toArray(), ...app(VehicleAvailability::class)->decision($vehicle->id, $start, $end, $workOrder->id)]);

        return response()->json(['vehicles' => $vehicles, 'technicians' => User::whereIn('role', ['technician', 'admin'])->orderBy('name')->get(['id', 'name'])->map(fn ($user) => [
            'id' => $user->id, 'name' => $user->name,
            ...((! empty($data['vehicle_id']) || ! empty($data['vehicle_required'])) ? $schedule->vehicleAwareAvailability($user->id, $start, $end, $workOrder->id, $workOrder->required_skills ?? [], $workOrder->service_zone) : $schedule->availability($user->id, $start, $end, $workOrder->id, $workOrder->required_skills ?? [], $workOrder->service_zone)),
        ])]);
    }

    /** The former page of each person; now the calendar filtered by them. */
    public function personCalendar(Request $request, User $user)
    {
        abort_unless($request->user()->is($user) || $request->user()->hasRole('admin'), 403);

        return to_route('operations.calendar', [...$request->only(['view', 'week']), 'owner' => $user->id]);
    }

    public function orders(Request $r, OperationsWorkspace $w)
    {
        if ($r->filled('work_order')) {
            return to_route('work-orders.show', ['workOrder' => $r->integer('work_order')]);
        }
        if ($r->boolean('create') && $r->user()->can('manage-installations')) {
            return to_route('work-orders.create');
        }

        return Inertia::render('work-orders/list', $w->listing($r));
    }

    /** The former management page; its links go to the only order page or to the list. */
    public function manage(Request $r)
    {
        return $r->filled('work_order')
            ? to_route('work-orders.show', ['workOrder' => $r->integer('work_order')])
            : to_route('work-orders.index', $r->only(['create']));
    }

    public function create(Request $r, OperationsWorkspace $w)
    {
        $filters = $r->validate(['kind' => ['nullable', Rule::in(['survey', 'installation', 'commissioning', 'maintenance', 'repair'])], 'installation' => ['nullable', 'integer', 'exists:installations,id'], 'q' => ['nullable', 'string', 'max:150']]);
        $access = app(AssignedRecordAccess::class);
        $selected = $filters['installation'] ?? null;
        if ($selected && ! $access->ownsInstallation($r->user(), $selected)) {
            $selected = null;
        }
        $installations = $access->installations(Installation::query(), $r->user())->where('status', '!=', 'cancelled')->when($selected, fn ($q, $id) => $q->whereKey($id))->when($filters['q'] ?? null, fn ($q, $search) => $q->where(fn ($s) => $s->whereSearch('project_reference', $search)->orWhereSearch('site_name', $search)))->orderByDesc('id')->limit(100)->get(['id', 'project_reference', 'site_name', 'service_type']);

        return Inertia::render('work-orders/create', [...$w->common($r), 'installations' => $installations, 'selectedInstallation' => $selected, 'selectedKind' => $filters['kind'] ?? 'installation', 'templates' => WorkOrderTemplate::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'kind', 'service_type'])]);
    }

    public function show(Request $r, WorkOrder $workOrder, OperationsWorkspace $w)
    {
        return Inertia::render('work-orders/show', $w->detail($r, $workOrder));
    }
}
