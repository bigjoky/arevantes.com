<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FiscalCalendarDeadline extends Model
{
    protected $fillable = ['calendar_year', 'model', 'fiscal_year', 'period', 'periodicity', 'deadline_kind', 'starts_on',
        'ends_on', 'condition', 'source_url', 'source_updated_on', 'source_consulted_on', 'source_hash', 'catalog_version',
        'status', 'valid_from', 'valid_to', 'superseded_by_id'];

    protected function casts(): array
    {
        return ['calendar_year' => 'integer', 'fiscal_year' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date',
            'source_updated_on' => 'date', 'source_consulted_on' => 'date', 'valid_from' => 'datetime', 'valid_to' => 'datetime'];
    }
}
