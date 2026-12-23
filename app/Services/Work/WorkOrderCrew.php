<?php

namespace App\Services\Work;

use App\Jobs\SendWorkOrderPush;
use App\Models\AuditLog;
use App\Models\Installation;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Who goes to a work order besides the person in charge, and what each one does there. */
class WorkOrderCrew
{
    /** Functions in a photovoltaic installation; most also serve for the other kinds of work. */
    public const ROLES = [
        'electrician' => 'Electricista',
        'structure' => 'Montaje de estructura',
        'panels' => 'Montaje de placas',
        'inverter' => 'Inversor y baterías',
        'commissioning' => 'Puesta en marcha',
        'safety' => 'Seguridad y trabajos en altura',
        'assistant' => 'Ayudante',
    ];

    public function __construct(private TechnicianSchedule $schedule) {}

    /** @return array<int, array{value:string,label:string}> */
    public static function options(): array
    {
        return array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys(self::ROLES), self::ROLES);
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'crew' => ['sometimes', 'array', 'max:20'],
            'crew.*.user_id' => ['required', 'integer', 'distinct', Rule::exists('users', 'id')->where(fn ($query) => $query->whereIn('role', ['technician', 'admin']))],
            'crew.*.roles' => ['sometimes', 'array'],
            'crew.*.roles.*' => ['string', Rule::in(array_keys(self::ROLES))],
        ];
    }

    /**
     * Replaces the whole team. Only the people added now are checked against their schedule, so
     * changing a function never depends on what happened to the others since they were planned.
     *
     * @param  array<int, array{user_id:int|string, roles?:array<int, string>}>  $members
     */
    public function save(WorkOrder $order, array $members, ?string $warningReason, ?int $actorId, ?string $expectedUpdatedAt = null): void
    {
        DB::transaction(function () use ($order, $members, $warningReason, $actorId, $expectedUpdatedAt): void {
            Installation::whereKey($order->installation_id)->lockForUpdate()->firstOrFail();
            $locked = WorkOrder::query()->with('crew.user:id,name')->lockForUpdate()->findOrFail($order->id);
            $locked->assertOpen();
            if ($expectedUpdatedAt !== null && ! $locked->updated_at->equalTo(Carbon::parse($expectedUpdatedAt))) {
                throw ValidationException::withMessages(['expected_updated_at' => __('This work order changed on the server. Refresh it before retrying.')]);
            }
            $wanted = collect($members)->mapWithKeys(fn (array $member): array => [
                (int) $member['user_id'] => array_values(array_intersect(array_keys(self::ROLES), $member['roles'] ?? [])),
            ])->reject(fn (array $roles, int $userId): bool => $userId === $locked->assigned_user_id && $roles === []);
            $current = $locked->crew->mapWithKeys(fn ($member): array => [$member->user_id => $member->roles ?? []]);
            if ($wanted->all() == $current->all()) {
                return;
            }
            $added = $wanted->keys()->diff($current->keys())->reject(fn (int $id): bool => $id === $locked->assigned_user_id)->values()->all();
            $removed = $current->keys()->diff($wanted->keys())->reject(fn (int $id): bool => $id === $locked->assigned_user_id)->values()->all();
            $running = TimeEntry::where('work_order_id', $locked->id)->whereIn('user_id', $removed)->whereNull('ended_at')->with('user:id,name')->first();
            if ($running) {
                throw ValidationException::withMessages(['crew' => __(':name has a running timer in this work order. Stop it before removing them.', ['name' => $running->user?->name])]);
            }
            $this->schedule->lockTechnicians($added);
            $warnings = $this->schedule->assertTeamAvailable(null, $added, $locked->scheduled_start, $locked->scheduled_end, $locked->id, [], $locked->service_zone, filled($warningReason));

            $before = $this->describe($current->all());
            $locked->crew()->whereNotIn('user_id', $wanted->keys())->delete();
            foreach ($wanted as $userId => $roles) {
                $member = $locked->crew()->firstOrNew(['user_id' => $userId]);
                $member->roles = $roles;
                $member->created_by ??= $actorId;
                $member->save();
            }
            AuditLog::create(['user_id' => $actorId, 'event' => 'crew_changed', 'auditable_type' => $locked->getMorphClass(), 'auditable_id' => $locked->id,
                'old_values' => ['people' => $before], 'new_values' => ['people' => $this->describe($wanted->all())]]);
            $this->schedule->recordConfirmedWarnings($locked, $warnings, (string) $warningReason, $actorId);
            // Devices only download what changed since their last visit.
            $locked->touch();
            $this->notify($locked, $added, 'Nueva orden asignada');
        });
        $order->refresh();
    }

    /** Someone else takes the place and the functions of a person in the team. */
    public function replace(WorkOrder $order, int $from, int $to, ?int $actorId): void
    {
        $order->load('crew');
        if (in_array($to, $order->people(), true)) {
            throw ValidationException::withMessages(['substitute_person_id' => __('The substitute already goes to :number. Change that team first.', ['number' => $order->number])]);
        }
        $this->save($order, $order->crew->map(fn ($member): array => ['user_id' => $member->user_id === $from ? $to : $member->user_id, 'roles' => $member->roles ?? []])->all(), null, $actorId);
    }

    /** The new person in charge takes the functions of the previous one, who no longer goes. */
    public function changeResponsible(WorkOrder $order, ?int $from, ?int $to): void
    {
        $previous = $from ? $order->crew()->where('user_id', $from)->first() : null;
        if (! $previous) {
            return;
        }
        if ($to && ! $order->crew()->where('user_id', $to)->exists()) {
            $previous->update(['user_id' => $to]);
        } else {
            $previous->delete();
        }
        $order->unsetRelation('crew');
    }

    /** @param array<int, int> $userIds */
    public function notify(WorkOrder $order, array $userIds, string $title): void
    {
        if (! config('automation.approved.push', false)) {
            return;
        }
        foreach ($userIds as $userId) {
            SendWorkOrderPush::dispatch($userId, $order->id, $title, "{$order->number} · {$order->title}")->afterCommit();
        }
    }

    /**
     * @param  array<int, array<int, string>>  $people
     * @return array<int, array{name:string,roles:array<int, string>}>
     */
    private function describe(array $people): array
    {
        $names = User::whereKey(array_keys($people))->pluck('name', 'id');

        return array_values(array_map(fn (int $id, array $roles): array => ['name' => (string) $names->get($id), 'roles' => array_map(fn (string $role): string => self::ROLES[$role] ?? $role, $roles)], array_keys($people), $people));
    }
}
