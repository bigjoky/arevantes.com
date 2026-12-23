<?php

namespace App\Services\Work;

use App\Jobs\SendWorkOrderPush;
use App\Models\AuditLog;
use App\Models\ExternalWorker;
use App\Models\Installation;
use App\Models\Person;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderCrewMember;
use App\Notifications\WorkOrderAssignmentNotification;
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

    /**
     * Who can be added to a team: users who do field work, staff without such an account and
     * people from outside.
     *
     * @return array<int, array{key:string,name:string,kind:string}>
     */
    public static function candidates(): array
    {
        $users = User::whereIn('role', ['technician', 'admin'])->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $user): array => ['key' => "user:$user->id", 'name' => $user->name, 'kind' => 'user']);
        $staff = Person::where('category', 'staff')
            ->whereDoesntHave('user', fn ($query) => $query->whereIn('role', ['technician', 'admin']))
            ->whereDoesntHave('employmentProfile', fn ($query) => $query->where('status', '!=', 'active'))
            ->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name', 'company_name'])
            ->map(fn (Person $person): array => ['key' => "person:$person->id", 'name' => WorkOrderCrewMember::personName($person), 'kind' => 'person']);
        $external = ExternalWorker::where('is_active', true)->orderBy('name')->get()
            ->map(fn (ExternalWorker $worker): array => ['key' => "external:$worker->id", 'name' => $worker->displayName(), 'kind' => 'external']);

        return [...$users, ...$staff, ...$external];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'crew' => ['sometimes', 'array', 'max:20'],
            // "new:…" is someone from outside written for the first time, with their name and company.
            'crew.*.key' => ['required', 'string', 'max:600', 'distinct', 'regex:/^(?:(?:user|person|external):[1-9][0-9]{0,17}|new:.+)$/u'],
            'crew.*.name' => ['nullable', 'string', 'max:255'],
            'crew.*.company' => ['nullable', 'string', 'max:255'],
            'crew.*.roles' => ['sometimes', 'array'],
            'crew.*.roles.*' => ['string', Rule::in(array_keys(self::ROLES))],
        ];
    }

    /**
     * The key and the functions of each one, after checking that they can be chosen. Whoever was
     * already in the team can stay. Must run inside the transaction that saves the team, since it
     * registers those written for the first time.
     *
     * @param  array<int, array{key:string, name?:string|null, company?:string|null, roles?:array<int, string>}>  $members
     * @param  array<int, string>  $already
     * @return array<string, array<int, string>>
     */
    public function resolve(array $members, array $already = [], ?int $actorId = null): array
    {
        if ($members === []) {
            return [];
        }
        $allowed = [...array_column(self::candidates(), 'key'), ...$already];
        $people = [];
        foreach ($members as $index => $member) {
            $key = $member['key'];
            if (str_starts_with($key, 'new:')) {
                $key = 'external:'.$this->external((string) ($member['name'] ?? ''), $member['company'] ?? null, $index, $actorId)->id;
            } elseif (! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages(["crew.$index.key" => __('This person cannot be added to the team.')]);
            }
            $people[$key] = array_values(array_intersect(array_keys(self::ROLES), [...$people[$key] ?? [], ...$member['roles'] ?? []]));
        }

        return $people;
    }

    private function external(string $name, ?string $company, int $index, ?int $actorId): ExternalWorker
    {
        $name = (string) str($name)->squish();
        $company = (string) str($company ?? '')->squish() ?: null;
        if ($name === '') {
            throw ValidationException::withMessages(["crew.$index.name" => __('Write the name of the person from outside.')]);
        }
        $worker = ExternalWorker::named($name, $company) ?? ExternalWorker::create(['name' => $name, 'company' => $company, 'created_by' => $actorId]);
        if (! $worker->is_active) {
            $worker->update(['is_active' => true]);
        }

        return $worker;
    }

    /** @return array<int, int> The users among these keys. */
    public static function userIds(array $keys): array
    {
        return array_values(array_map(fn (string $key): int => (int) substr($key, 5), array_filter($keys, fn (string $key): bool => str_starts_with($key, 'user:'))));
    }

    /** @return array<int, string> Those among these keys who have no account. */
    public static function outsiders(array $keys): array
    {
        return array_values(array_filter($keys, fn (string $key): bool => ! str_starts_with($key, 'user:')));
    }

    /**
     * Replaces the whole team. Only the people added now are checked against their schedule, so
     * changing a function never depends on what happened to the others since they were planned.
     *
     * @param  array<int, array{key:string, name?:string|null, company?:string|null, roles?:array<int, string>}>  $members
     */
    public function save(WorkOrder $order, array $members, ?string $warningReason, ?int $actorId, ?string $expectedUpdatedAt = null): void
    {
        DB::transaction(function () use ($order, $members, $warningReason, $actorId, $expectedUpdatedAt): void {
            Installation::whereKey($order->installation_id)->lockForUpdate()->firstOrFail();
            $locked = WorkOrder::query()->with(WorkOrderCrewMember::NAMES)->lockForUpdate()->findOrFail($order->id);
            $locked->assertOpen();
            if ($expectedUpdatedAt !== null && ! $locked->updated_at->equalTo(Carbon::parse($expectedUpdatedAt))) {
                throw ValidationException::withMessages(['expected_updated_at' => __('This work order changed on the server. Refresh it before retrying.')]);
            }
            $responsible = $locked->assigned_user_id ? "user:$locked->assigned_user_id" : null;
            $current = $locked->crew->mapWithKeys(fn (WorkOrderCrewMember $member): array => [$member->key => $member->roles ?? []]);
            $wanted = collect($this->resolve($members, $current->keys()->all(), $actorId))->reject(fn (array $roles, string $key): bool => $key === $responsible && $roles === []);
            if ($wanted->all() == $current->all()) {
                return;
            }
            $added = $wanted->keys()->diff($current->keys())->reject(fn (string $key): bool => $key === $responsible)->values()->all();
            $removed = $current->keys()->diff($wanted->keys())->reject(fn (string $key): bool => $key === $responsible)->values()->all();
            $running = TimeEntry::where('work_order_id', $locked->id)->whereIn('user_id', self::userIds($removed))->whereNull('ended_at')->with('user:id,name')->first();
            if ($running) {
                throw ValidationException::withMessages(['crew' => __(':name has a running timer in this work order. Stop it before removing them.', ['name' => $running->user?->name])]);
            }
            $this->schedule->lockTechnicians(self::userIds($added));
            $this->schedule->lockOutsiders(self::outsiders($added));
            $warnings = $this->schedule->assertTeamAvailable(null, self::userIds($added), $locked->scheduled_start, $locked->scheduled_end, $locked->id, [], $locked->service_zone, filled($warningReason), outsiders: self::outsiders($added));

            $before = $this->describe($current->all());
            // A plain collection: the one of models would look for row ids instead of these keys.
            $rows = $locked->crew->toBase()->keyBy('key');
            $locked->crew()->whereKey($rows->except($wanted->keys()->all())->pluck('id'))->delete();
            foreach ($wanted as $key => $roles) {
                [$kind, $id] = explode(':', $key);
                $member = $rows->get($key) ?? $locked->crew()->make([WorkOrderCrewMember::COLUMNS[$kind] => (int) $id, 'created_by' => $actorId]);
                $member->roles = $roles;
                $member->save();
            }
            AuditLog::create(['user_id' => $actorId, 'event' => 'crew_changed', 'auditable_type' => $locked->getMorphClass(), 'auditable_id' => $locked->id,
                'old_values' => ['people' => $before], 'new_values' => ['people' => $this->describe($wanted->all())]]);
            $this->schedule->recordConfirmedWarnings($locked, $warnings, (string) $warningReason, $actorId);
            // Devices only download what changed since their last visit.
            $locked->touch();
            $this->notify($locked, self::userIds($added), 'Nueva orden asignada');
            $this->store($locked, self::userIds($added), 'assigned');
        });
        $order->refresh();
    }

    /**
     * Another user takes the place and the functions of a person in the team.
     *
     * @param  array<int, string>  $from  The keys that person may have in it.
     */
    public function replace(WorkOrder $order, array $from, int $to, ?int $actorId): void
    {
        $order->load('crew');
        if (in_array($to, $order->people(), true)) {
            throw ValidationException::withMessages(['substitute_person_id' => __('The substitute already goes to :number. Change that team first.', ['number' => $order->number])]);
        }
        $this->save($order, $order->crew->map(fn (WorkOrderCrewMember $member): array => ['key' => in_array($member->key, $from, true) ? "user:$to" : $member->key, 'roles' => $member->roles ?? []])->all(), null, $actorId);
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
     * Inbox of the app and the web; it does not depend on push being approved nor tells people
     * about what they did themselves.
     *
     * @param  array<int, int>  $userIds
     */
    public function store(WorkOrder $order, array $userIds, string $event): void
    {
        User::whereKey(array_diff($userIds, [auth()->id()]))->get()
            ->each(fn (User $user) => $user->notify(new WorkOrderAssignmentNotification($order, $event)));
    }

    /**
     * @param  array<string, array<int, string>>  $people
     * @return array<int, array{name:string,roles:array<int, string>}>
     */
    private function describe(array $people): array
    {
        $keys = array_keys($people);
        $names = User::whereKey(self::userIds($keys))->pluck('name', 'id')->mapWithKeys(fn (string $name, int $id): array => ["user:$id" => $name])
            ->union(app(OutsiderSchedule::class)->names(self::outsiders($keys)));

        return array_map(fn (string $key, array $roles): array => ['name' => (string) $names->get($key), 'roles' => array_map(fn (string $role): string => self::ROLES[$role] ?? $role, $roles)], $keys, $people);
    }
}
