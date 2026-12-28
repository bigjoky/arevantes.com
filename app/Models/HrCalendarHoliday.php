<?php

namespace App\Models;

use App\Services\Holidays\HolidayProposals;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** A day off. With a town (INE code) it only counts there; with regions, in them; without either, everywhere. */
class HrCalendarHoliday extends Model
{
    protected $fillable = ['holiday_date', 'name', 'municipality', 'regions'];

    protected $attributes = ['municipality' => ''];

    protected function casts(): array
    {
        return ['holiday_date' => 'date', 'regions' => 'array'];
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

    /** Those of a town: the common ones, those of its region and its own. An unknown town has every common one. */
    public function scopeIn(Builder $query, string $town): void
    {
        $region = HolidayProposals::region($town);
        $query->whereIn('municipality', array_unique(['', $town]))
            ->when($region, fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('regions')->orWhereJsonContains('regions', $region)));
    }

    public function appliesIn(string $town): bool
    {
        $region = HolidayProposals::region($town);

        return in_array($this->municipality, ['', $town], true) && ($this->regions === null || $region === null || in_array($region, $this->regions, true));
    }

    /**
     * @param  Collection<int, HrCalendarHoliday>  $holidays
     * @param  string  $town  Where it is asked.
     * @param  string  ...$dates  As Y-m-d.
     */
    public static function among(Collection $holidays, string $town, string ...$dates): bool
    {
        return $holidays->contains(fn (self $holiday) => $holiday->appliesIn($town) && in_array($holiday->holiday_date->toDateString(), $dates, true));
    }
}
