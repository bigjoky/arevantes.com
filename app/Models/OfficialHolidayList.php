<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Holidays published for a year, as read by the program: the national list of the BOE, or the local
 * ones of a town. The BOE list has no days when it was found but could not be understood.
 */
class OfficialHolidayList extends Model
{
    public const NATIONAL = '';

    protected $fillable = ['year', 'municipality', 'reference', 'days'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'days' => 'array'];
    }

    public function url(): ?string
    {
        return $this->reference ? 'https://www.boe.es/diario_boe/txt.php?id='.$this->reference : null;
    }
}
