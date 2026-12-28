<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrEmploymentProfile extends Model
{
    protected $fillable = [
        'person_id',
        'department_id',
        'manager_person_id',
        'employee_number',
        'job_title',
        'professional_category',
        'employment_type',
        'status',
        'work_location',
        'work_center_id',
        'contract_municipality_code',
        'schedule_type',
        'weekly_hours',
        'annual_reference_salary',
        'collective_agreement',
        'cost_center',
        'payroll_code',
        'start_date',
        'probation_end_date',
        'end_date',
    ];

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrDepartment::class);
    }

    /** The warehouse whose holidays this person has, unless they are hired in another town. */
    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'work_center_id');
    }

    /** The town of the contract (INE code): decides the regional and local holidays. */
    public function contractMunicipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class, 'contract_municipality_code', 'code');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'manager_person_id');
    }

    protected function casts(): array
    {
        return [
            'weekly_hours' => 'decimal:2',
            'annual_reference_salary' => 'encrypted',
            'start_date' => 'date',
            'probation_end_date' => 'date',
            'end_date' => 'date',
        ];
    }
}
