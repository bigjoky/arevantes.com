<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Someone from outside the company who goes to jobs, such as a subcontractor or a helper. */
class ExternalWorker extends Model
{
    protected $fillable = ['name', 'company', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function displayName(): string
    {
        return $this->company ? "{$this->name} · {$this->company}" : $this->name;
    }

    /** The same person written again, whatever the capitals or spaces. */
    public static function named(string $name, ?string $company, ?int $except = null): ?self
    {
        $plain = fn (?string $text): string => mb_strtolower((string) str($text ?? '')->squish());

        return static::query()->when($except, fn ($query) => $query->whereKeyNot($except))->orderBy('id')->get()
            ->first(fn (self $worker): bool => $plain($worker->name) === $plain($name) && $plain($worker->company) === $plain($company));
    }
}
