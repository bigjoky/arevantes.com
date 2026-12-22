<?php

namespace App\Models;

use App\Support\CadastralReference;
use App\Support\SupplyPointCode;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Installation extends Model
{
    protected static function booted(): void
    {
        static::saved(function (Installation $installation): void {
            if (! $installation->person_id) {
                $installation->people()->wherePivot('is_primary', true)->get()->each(
                    fn (Person $person) => $installation->people()->updateExistingPivot($person->id, ['is_primary' => false, 'role' => 'co_owner']),
                );

                return;
            }

            $installation->people()->wherePivot('is_primary', true)->get()->each(
                fn (Person $person) => $installation->people()->updateExistingPivot($person->id, ['is_primary' => false, 'role' => 'co_owner']),
            );
            $installation->people()->syncWithoutDetaching([
                $installation->person_id => ['role' => 'owner', 'is_primary' => true],
            ]);
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'person_id',
        'commercial_user_id',
        'technician_user_id',
        'service_type',
        'deye_station_id',
        'deye_station_name',
        'deye_status',
        'deye_current_power_kw',
        'deye_today_energy_kwh',
        'deye_status_message',
        'deye_data',
        'deye_synced_at',
        'huawei_station_code', 'huawei_station_name', 'huawei_status', 'huawei_current_power_kw', 'huawei_today_energy_kwh', 'huawei_status_message', 'huawei_data', 'huawei_synced_at',
        'status',
        'dossier_delivery_confirmed_at', 'dossier_delivery_confirmed_by', 'technical_validation_required', 'dossier_closed_at', 'dossier_closed_by', 'dossier_closure_reason',
        'financial_status',
        'financially_cleared_at',
        'project_reference',
        'site_name',
        'site_address_line_1',
        'site_street_number',
        'site_address_line_2',
        'site_city',
        'site_locality',
        'site_province_state',
        'site_postal_code',
        'site_country',
        'cadastral_reference',
        'cups', 'cau', 'cie_number', 'cie_date', 'commissioning_reference', 'commissioning_date',
        'site_latitude',
        'site_longitude',
        'site_geocoding_provider',
        'site_geocoding_place_id',
        'site_geocoding_osm_type',
        'site_geocoding_osm_id',
        'site_geocoding_display_name',
        'site_geocoding_data',
        'site_geocoded_at',
        'survey_date',
        'scheduled_date',
        'completed_date',
        'estimated_budget',
        'system_power_kw',
        'panel_count',
        'inverter_brand',
        'battery_capacity_kwh',
        'charger_power_kw',
        'charger_connector_type',
        'hvac_system_type',
        'electrical_scope',
        'electrical_voltage_v',
        'electrical_phase',
        'contracted_power_kw',
        'electrical_certificate_required',
        'security_system_type',
        'security_zones',
        'security_monitoring_mode',
        'security_grade',
        'site_notes',
        'technical_notes',
        'extra_details',
    ];

    public function generatedProjectReference(): string
    {
        return 'PRJ-'.now()->format('Y').'-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** Every new project is identifiable; an existing reference is never replaced. */
    public function ensureProjectReference(): void
    {
        if (blank($this->project_reference)) {
            $this->update(['project_reference' => $this->generatedProjectReference()]);
        }
    }

    protected function cadastralReference(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => CadastralReference::normalize($value));
    }

    protected function cups(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => SupplyPointCode::normalize($value));
    }

    protected function cau(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => SupplyPointCode::normalize($value));
    }

    /**
     * Datos del emplazamiento que se congelan en los documentos de venta.
     *
     * @return array<string, string|null>
     */
    public function siteSnapshot(): array
    {
        return [
            'project_reference' => $this->project_reference,
            'site_name' => $this->site_name,
            'address' => collect([
                trim(($this->site_address_line_1 ?? '').' '.($this->site_street_number ?? '')),
                $this->site_address_line_2,
                $this->site_postal_code,
                $this->site_locality && $this->site_locality !== $this->site_city ? $this->site_locality : null,
                $this->site_city,
                $this->site_province_state,
            ])->filter(fn ($part) => filled($part))->join(', ') ?: null,
            'cadastral_reference' => $this->cadastral_reference,
        ];
    }

    /**
     * Get the customer for this installation.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id')->withTrashed();
    }

    public function people(): BelongsToMany
    {
        return $this->belongsToMany(Person::class, 'installation_person')
            ->withPivot(['role', 'ownership_percentage', 'is_primary'])
            ->withTimestamps()
            ->orderByPivot('is_primary', 'desc')
            ->orderBy('people.first_name');
    }

    public function remoteStation(): HasOne
    {
        return $this->hasOne(RemoteStation::class);
    }

    public function monitoringReadings(): HasMany
    {
        return $this->hasMany(MonitoringReading::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class);
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(InstallationAsset::class);
    }

    public function maintenancePlans(): HasMany
    {
        return $this->hasMany(MaintenancePlan::class);
    }

    public function engineeringDossiers(): HasMany
    {
        return $this->hasMany(EngineeringDossier::class);
    }

    public function municipalProcedures(): HasMany
    {
        return $this->hasMany(MunicipalProcedure::class);
    }

    public function serviceTickets(): HasMany
    {
        return $this->hasMany(ServiceTicket::class);
    }

    public function materialRequirements(): HasMany
    {
        return $this->hasMany(InstallationMaterialRequirement::class);
    }

    public function purchaseDocuments(): HasMany
    {
        return $this->hasMany(PurchaseDocument::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function monitoringAlerts(): HasMany
    {
        return $this->hasMany(MonitoringAlert::class);
    }

    public function aiGenerations(): HasMany
    {
        return $this->hasMany(AiGeneration::class);
    }

    public function commercial(): BelongsTo
    {
        return $this->belongsTo(User::class, 'commercial_user_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_user_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dossier_delivery_confirmed_at' => 'datetime', 'technical_validation_required' => 'boolean', 'dossier_closed_at' => 'datetime',
            'survey_date' => 'date',
            'scheduled_date' => 'date',
            'completed_date' => 'date',
            'cie_date' => 'date', 'commissioning_date' => 'date',
            'estimated_budget' => 'decimal:2',
            'site_latitude' => 'decimal:7',
            'site_longitude' => 'decimal:7',
            'site_geocoding_data' => 'array',
            'site_geocoded_at' => 'datetime',
            'deye_current_power_kw' => 'decimal:3',
            'deye_today_energy_kwh' => 'decimal:3',
            'deye_data' => 'array',
            'deye_synced_at' => 'datetime',
            'huawei_current_power_kw' => 'decimal:3', 'huawei_today_energy_kwh' => 'decimal:3', 'huawei_data' => 'array', 'huawei_synced_at' => 'datetime',
            'system_power_kw' => 'decimal:2',
            'battery_capacity_kwh' => 'decimal:2',
            'contracted_power_kw' => 'decimal:2',
            'electrical_certificate_required' => 'boolean',
            'charger_power_kw' => 'decimal:2',
            'extra_details' => 'array',
            'financially_cleared_at' => 'datetime',
        ];
    }
}
