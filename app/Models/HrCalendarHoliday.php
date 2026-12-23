<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class HrCalendarHoliday extends Model
{
    protected $fillable = ['holiday_date', 'name'];

    protected function casts(): array
    {
        return ['holiday_date' => 'date'];
    }

    /**
     * @param  Collection<int, HrCalendarHoliday>  $holidays
     * @param  string  ...$dates  As Y-m-d.
     */
    public static function among(Collection $holidays, string ...$dates): bool
    {
        return $holidays->contains(fn (self $holiday) => in_array($holiday->holiday_date->toDateString(), $dates, true));
    }
}
