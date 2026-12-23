<?php

namespace App\Models\Concerns;

use App\Models\ExternalWorker;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A row about someone who works: a user, one of our staff without an account or someone from outside. */
trait BelongsToWorker
{
    public const COLUMNS = ['user' => 'user_id', 'person' => 'person_id', 'external' => 'external_worker_id'];

    /** One name for the three kinds of people, such as "user:4" or "external:2". */
    public function getKeyAttribute(): string
    {
        foreach (self::COLUMNS as $kind => $column) {
            if ($id = $this->attributes[$column] ?? null) {
                return "$kind:$id";
            }
        }

        return '';
    }

    /** Only when the person is loaded, so that showing a list never asks one by one. */
    public function getNameAttribute(): ?string
    {
        return match (true) {
            $this->relationLoaded('user') && $this->user !== null => $this->user->name,
            $this->relationLoaded('person') && $this->person !== null => self::personName($this->person),
            $this->relationLoaded('externalWorker') && $this->externalWorker !== null => $this->externalWorker->displayName(),
            default => null,
        };
    }

    public static function personName(Person $person): string
    {
        return trim($person->first_name.' '.$person->last_name) ?: (string) $person->company_name;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class)->withTrashed();
    }

    public function externalWorker(): BelongsTo
    {
        return $this->belongsTo(ExternalWorker::class);
    }
}
