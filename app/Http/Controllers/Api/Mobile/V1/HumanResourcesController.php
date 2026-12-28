<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\HrEmployeeTask;
use App\Models\HrEmploymentDocument;
use App\Models\HrLeavePolicy;
use App\Models\HrLeaveRequest;
use App\Rules\SafeUpload;
use App\Services\Holidays\HolidayCalendar;
use App\Services\HumanResources\EmployeeSelfService;
use App\Services\HumanResources\LeaveBalanceCalculator;
use App\Services\HumanResources\LeaveCalendar;
use App\Services\Security\SecurityEventRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** «Mi espacio» de RRHH en la app: solo los datos del propio empleado. */
class HumanResourcesController extends Controller
{
    public function __construct(private EmployeeSelfService $selfService) {}

    public function show(Request $request, LeaveBalanceCalculator $balances, HolidayCalendar $calendar): JsonResponse
    {
        $person = $this->selfService->employee($request->user());
        $year = now()->year;

        return response()->json(['data' => [
            'balances' => HrLeavePolicy::query()->where('is_active', true)->orderBy('name')->get()
                ->map(function (HrLeavePolicy $policy) use ($balances, $person, $year): array {
                    $balance = $balances->calculate($person, $policy, $year);

                    return [
                        'type' => $policy->type,
                        'name' => $policy->name,
                        'year' => $year,
                        // Sin devengo no hay saldo que comprobar: las cifras no limitan la solicitud.
                        'limited' => $policy->accrual_method !== 'none',
                        'entitlement' => (float) $balance['entitlement'],
                        'used' => (float) $balance['used'],
                        'pending' => (float) $balance['pending'],
                        'available' => (float) $balance['available'],
                        'requestable' => (float) $balance['requestable'],
                        'requires_attachment' => (bool) $policy->requires_attachment,
                        'day_count_method' => $policy->day_count_method,
                    ];
                })->values()->all(),
            'requests' => $person->leaveRequests()->with('reviewer:id,name')->latest('start_date')->latest('id')->limit(100)->get()
                ->map(fn (HrLeaveRequest $leave) => $this->leave($leave))->values()->all(),
            'tasks' => $person->hrTasks()->where('employee_visible', true)
                ->orderByRaw("case when status = 'completed' then 1 else 0 end")
                ->orderByRaw('case when due_date is null then 1 else 0 end')
                ->orderBy('due_date')->limit(100)->get()
                ->map(fn (HrEmployeeTask $task) => $this->task($task))->values()->all(),
            'documents' => $person->employmentDocuments()->where('visibility', 'employee')->latest()->latest('id')->get()
                ->map(fn (HrEmploymentDocument $document) => [
                    'id' => $document->id,
                    'title' => $document->title,
                    'category' => $document->category,
                    'original_name' => $document->original_name,
                    'mime_type' => $document->mime_type,
                    'size' => $document->size,
                    'expires_at' => $document->expires_at?->toDateString(),
                    'is_expired' => $document->expires_at?->isPast() ?? false,
                ])->values()->all(),
            'holidays' => $calendar->named("{$year}-01-01", ($year + 1).'-12-31', $calendar->townOf($person->id))
                ->map(fn (string $name, string $date) => ['date' => $date, 'name' => $name])
                ->values()->all(),
        ]])->header('Cache-Control', 'private, no-store');
    }

    /** Calendario laboral de un año, con los festivos del municipio de contratación y el saldo de vacaciones. */
    public function calendar(Request $request, LeaveCalendar $calendar): JsonResponse
    {
        $person = $this->selfService->employee($request->user());
        $year = $request->validate(['year' => ['nullable', 'integer', 'between:'.(now()->year - 1).','.(now()->year + 1)]])['year'] ?? null;

        return response()->json(['data' => $calendar->for($person, $year === null ? null : (int) $year, true)])->header('Cache-Control', 'private, no-store');
    }

    public function storeLeave(Request $request): JsonResponse
    {
        $this->selfService->employee($request->user());
        $data = $request->validate([
            'type' => ['required', Rule::in(['vacation', 'sick', 'personal', 'other'])],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', new SafeUpload(['pdf', 'jpg', 'jpeg', 'png'], 12288)],
        ]);

        return response()->json(['data' => $this->leave($this->selfService->submitLeave($request->user(), $data))], 201);
    }

    public function cancelLeave(Request $request, HrLeaveRequest $leave): JsonResponse
    {
        $cancelled = $this->selfService->cancelLeave($request->user(), $leave);
        $leave->refresh();
        // Un reintento sobre una solicitud ya cancelada no es un error.
        abort_unless($cancelled || $leave->status === 'cancelled', 422, __('Only pending leave requests can be cancelled.'));

        return response()->json(['data' => $this->leave($leave)]);
    }

    public function completeTask(Request $request, HrEmployeeTask $task): JsonResponse
    {
        $completed = $this->selfService->completeTask($request->user(), $task);
        $task->refresh();
        abort_unless($completed || $task->completed_by === $request->user()->id, 422, __('This task was already completed by someone else.'));

        return response()->json(['data' => $this->task($task)]);
    }

    public function downloadDocument(Request $request, HrEmploymentDocument $document, SecurityEventRecorder $events): StreamedResponse
    {
        $person = $this->selfService->employee($request->user());
        abort_unless($document->person_id === $person->id && $document->visibility === 'employee', 404);
        $disk = Storage::disk(config('filesystems.private'));
        abort_unless($disk->exists($document->path), 404);
        $events->record('hr_document_downloaded_by_employee', $request->user(), ['document_id' => $document->id, 'person_id' => $person->id]);

        return $disk->download($document->path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return array<string, mixed> */
    private function leave(HrLeaveRequest $leave): array
    {
        return [
            'id' => $leave->id,
            'type' => $leave->type,
            'start_date' => $leave->start_date->toDateString(),
            'end_date' => $leave->end_date->toDateString(),
            'requested_days' => $leave->requested_days === null ? null : (float) $leave->requested_days,
            'status' => $leave->status,
            'notes' => $leave->notes,
            'decision_notes' => $leave->decision_notes,
            'reviewer_name' => $leave->reviewer?->name,
            'can_cancel' => $leave->status === 'pending',
        ];
    }

    /** @return array<string, mixed> */
    private function task(HrEmployeeTask $task): array
    {
        return [
            'id' => $task->id,
            'title' => $task->title,
            'category' => $task->category,
            'priority' => $task->priority,
            'due_date' => $task->due_date?->toDateString(),
            'status' => $task->status,
            'employee_actionable' => $task->employee_actionable,
            'notes' => $task->notes,
            'completed_at' => $task->completed_at?->toIso8601String(),
        ];
    }
}
