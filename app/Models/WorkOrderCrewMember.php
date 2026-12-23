<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorker;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone who goes to a work order: a user, one of our staff without an account or someone from
 * outside. The person in charge only has a row to hold their functions.
 */
class WorkOrderCrewMember extends Model
{
    use BelongsToWorker;

    /** What has to be loaded to show who each one is. */
    public const NAMES = ['crew.user:id,name', 'crew.person:id,first_name,last_name,company_name', 'crew.externalWorker:id,name,company'];

    protected $table = 'work_order_crew';

    protected $fillable = ['work_order_id', 'user_id', 'person_id', 'external_worker_id', 'roles', 'created_by'];

    protected $appends = ['key', 'name'];

    protected $hidden = ['person', 'externalWorker'];

    protected function casts(): array
    {
        return ['roles' => 'array'];
    }

    /** When someone of our staff gets an account, their place in each team goes with it. */
    public static function giveToUser(User $user): void
    {
        foreach (self::with('workOrder')->where('person_id', $user->person_id)->get() as $member) {
            self::where('work_order_id', $member->work_order_id)->where('user_id', $user->id)->exists()
                ? $member->delete()
                : $member->update(['user_id' => $user->id, 'person_id' => null]);
            $member->workOrder?->touch();
        }
    }

    /** Removing an account keeps the person in the teams they were in. */
    public static function giveToPerson(User $user): void
    {
        foreach (self::where('user_id', $user->id)->get() as $member) {
            if (! self::where('work_order_id', $member->work_order_id)->where('person_id', $user->person_id)->exists()) {
                $member->update(['user_id' => null, 'person_id' => $user->person_id]);
            }
        }
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }
}
