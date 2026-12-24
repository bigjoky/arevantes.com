<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** A day off. With a town (INE code) it is a local one and only counts there; without it, everywhere. */
class HrCalendarHoliday extends Model
{
    protected $fillable = ['holiday_date', 'name', 'municipality'];

    protected $attributes = ['municipality' => ''];

    protected function casts(): array
    {
        return ['holiday_date' => 'date'];
    }

    /** What makes it unique: its day and where it counts. */
    public function key(): string
    {
        return $this->holiday_date->toDateString().'|'.$this->municipality;
    }

    public function scopeBetween(Builder $query, string $from, string $to): void
    {
        $query->whereDate('holiday_date', '>=', $from)->whereDate('holiday_date', '<=', $to);
    }

    /** Those of a town: the common ones and its own. */
    public function scopeIn(Builder $query, string $town): void
    {
        $query->whereIn('municipality', array_unique(['', $town]));
    }

    /**
     * @param  Collection<int, HrCalendarHoliday>  $holidays
     * @param  string  $town  Where it is asked.
     * @param  string  ...$dates  As Y-m-d.
     */
    public static function among(Collection $holidays, string $town, string ...$dates): bool
    {
        return $holidays->contains(fn (self $holiday) => in_array($holiday->municipality, ['', $town], true) && in_array($holiday->holiday_date->toDateString(), $dates, true));
    }
}
