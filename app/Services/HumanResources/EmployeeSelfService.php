<?php

namespace App\Services\HumanResources;

use App\Models\HrEmployeeTask;
use App\Models\HrLeaveRequest;
use App\Models\Person;
use App\Models\User;
use App\Notifications\HrTaskCompletedNotification;
use App\Notifications\LeaveRequestSubmittedNotification;
use App\Services\Security\PermissionResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Gestiones de RRHH del propio empleado, compartidas por la web («Mi espacio») y la API móvil. */
class EmployeeSelfService
{
    public function __construct(private LeaveRequestCreator $creator, private PermissionResolver $permissions) {}

    public function employee(User $user): Person
    {
        $person = $user->staffProfile;
        abort_unless($person?->category === 'staff', 403, __('Your user is not linked to an employee record.'));

        return $person;
    }

    /** @param  array{type: string, start_date: string, end_date: string, notes?: ?string, attachment?: mixed}  $data */
    public function submitLeave(User $user, array $data): HrLeaveRequest
    {
        $leave = $this->creator->create($this->employee($user), $data)->load('person');
        Notification::send($this->recipients($user), new LeaveRequestSubmittedNotification($leave));

        return $leave;
    }

    /** Devuelve false si la solicitud ya no estaba pendiente y no se ha tocado. */
    public function cancelLeave(User $user, HrLeaveRequest $leave): bool
    {
        abort_unless($leave->person_id === $this->employee($user)->id, 404);

        return DB::transaction(function () use ($leave): bool {
            $locked = HrLeaveRequest::query()->lockForUpdate()->findOrFail($leave->id);
            if ($locked->status !== 'pending') {
                return false;
            }
            $locked->update(['status' => 'cancelled', 'reviewed_by' => null, 'reviewed_at' => null]);

            return true;
        });
    }

    /** Devuelve false si la tarea ya estaba completada y no se ha tocado. */
    public function completeTask(User $user, HrEmployeeTask $task): bool
    {
        abort_unless($task->person_id === $this->employee($user)->id && $task->employee_visible, 404);
        abort_unless($task->employee_actionable, 403);

        $completed = DB::transaction(function () use ($user, $task): bool {
            $locked = HrEmployeeTask::query()->lockForUpdate()->findOrFail($task->id);
            if ($locked->status === 'completed') {
                return false;
            }
            $locked->update(['status' => 'completed', 'completed_by' => $user->id, 'completed_at' => now()]);

            return true;
        });
        if ($completed) {
            Notification::send($this->recipients($user), new HrTaskCompletedNotification($task->refresh()->load('person')));
        }

        return $completed;
    }

    /** @return Collection<int, User> */
    private function recipients(User $actor): Collection
    {
        return User::query()
            ->with(['permissionProfile.permissions', 'permissionOverrides'])
            ->whereKeyNot($actor->id)
            ->get()
            ->filter(fn (User $user) => $this->permissions->allows($user, 'manage-staff'));
    }
}
