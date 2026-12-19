<?php

namespace App\Services\MunicipalProcedures;

use App\Support\MunicipalProcedures\MunicipalityCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * Datos propios de cada trámite que no existen en la instalación. Los datos del
 * titular, el emplazamiento y la instalación se leen siempre de su ficha.
 */
class MunicipalProcedureFields
{
    public const PROPERTY_KINDS = ['vivienda', 'local', 'oficina', 'nave', 'zonas_comunes', 'otros'];

    public const SOIL_CLASSES = ['urbano_no_atu', 'urbano_atu', 'rustico'];

    /** @return array<string, array<string, mixed>> */
    public function definitions(string $type): array
    {
        return match ($type) {
            MunicipalityCatalog::WORKS_DECLARATION => [
                'filed_by_representative' => ['type' => 'boolean'],
                'property_kind' => ['type' => 'select', 'options' => self::PROPERTY_KINDS],
                'soil_class' => ['type' => 'select', 'options' => self::SOIL_CLASSES],
                'protected_building' => ['type' => 'boolean'],
                'heritage_environment' => ['type' => 'boolean'],
                'archaeology_zone' => ['type' => 'boolean'],
                'safo' => ['type' => 'boolean'],
                'works_description' => ['type' => 'text'],
                'pem_amount' => ['type' => 'money'],
                'start_within_months' => ['type' => 'integer', 'min' => 1, 'max' => 6],
                'execution_months' => ['type' => 'integer', 'min' => 1, 'max' => 24],
                'technician_name' => ['type' => 'string'],
                'technician_registration' => ['type' => 'string'],
            ],
            MunicipalityCatalog::ICIO_BONUS => [
                'filed_by_representative' => ['type' => 'boolean'],
                'budget_amount' => ['type' => 'money'],
                'grid_connected' => ['type' => 'boolean'],
                'installation_mandatory' => ['type' => 'boolean'],
                'approval_body' => ['type' => 'string'],
            ],
            MunicipalityCatalog::IBI_BONUS => [
                'filed_by_representative' => ['type' => 'boolean'],
                'cadastral_use_dwelling' => ['type' => 'boolean'],
                'installation_date' => ['type' => 'date'],
                'installation_cost' => ['type' => 'money'],
                'ibi_annual_quota' => ['type' => 'money'],
                'commissioning_reference' => ['type' => 'string'],
                'shared_horizontal_property' => ['type' => 'boolean'],
                'cau' => ['type' => 'string'],
                'cups' => ['type' => 'string'],
            ],
            default => [],
        };
    }

    /** Etiquetas en castellano para el expediente en PDF. */
    public const LABELS = [
        'filed_by_representative' => 'Presenta la empresa como representante',
        'property_kind' => 'Ubicación de las obras',
        'soil_class' => 'Clase de suelo',
        'protected_building' => 'Edificio protegido',
        'heritage_environment' => 'Entorno de BIC o conjunto histórico',
        'archaeology_zone' => 'Zona de protección arqueológica',
        'safo' => 'Situación de asimilado a fuera de ordenación',
        'works_description' => 'Descripción de la actuación',
        'pem_amount' => 'Presupuesto de ejecución material (sin IVA)',
        'start_within_months' => 'Plazo de inicio (meses)',
        'execution_months' => 'Plazo de ejecución (meses)',
        'technician_name' => 'Técnico redactor y director',
        'technician_registration' => 'N.º de colegiado',
        'budget_amount' => 'Presupuesto de la instalación bonificada (sin IVA)',
        'grid_connected' => 'Conectada a la red de distribución',
        'installation_mandatory' => 'Instalación obligatoria por normativa',
        'approval_body' => 'Organismo que aprueba la instalación',
        'cadastral_use_dwelling' => 'Uso catastral principal: vivienda',
        'installation_date' => 'Fecha de la instalación',
        'installation_cost' => 'Coste total de la instalación',
        'ibi_annual_quota' => 'Cuota íntegra anual del IBI (último recibo)',
        'commissioning_reference' => 'Registro de puesta en funcionamiento (Junta de Andalucía)',
        'shared_horizontal_property' => 'Instalación compartida en propiedad horizontal',
        'cau' => 'Código de autoconsumo (CAU)',
        'cups' => 'CUPS',
    ];

    public const OPTION_LABELS = [
        'vivienda' => 'Vivienda', 'local' => 'Local', 'oficina' => 'Oficina', 'nave' => 'Nave',
        'zonas_comunes' => 'Instalaciones o zonas comunes de la edificación', 'otros' => 'Otros',
        'urbano_no_atu' => 'Urbano no sometido a actuación de transformación', 'urbano_atu' => 'Urbano sometido a actuación de transformación', 'rustico' => 'Rústico',
    ];

    public function display(string $key, mixed $value): string
    {
        $type = collect(MunicipalityCatalog::TYPES)->map(fn ($t) => $this->definitions($t)[$key]['type'] ?? null)->filter()->first();

        return match (true) {
            $value === null || $value === '' => '—',
            $type === 'boolean' => $value ? 'Sí' : 'No',
            $type === 'money' => number_format((float) $value, 2, ',', '.').' €',
            $type === 'date' => CarbonImmutable::parse($value)->format('d/m/Y'),
            $type === 'select' => self::OPTION_LABELS[$value] ?? (string) $value,
            default => (string) $value,
        };
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(string $type): array
    {
        $rules = [];
        foreach ($this->definitions($type) as $key => $field) {
            $rules['data.'.$key] = match ($field['type']) {
                'select' => ['nullable', Rule::in($field['options'])],
                'boolean' => ['nullable', 'boolean'],
                'text' => ['nullable', 'string', 'max:4000'],
                'money' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
                'integer' => ['nullable', 'integer', 'min:'.$field['min'], 'max:'.$field['max']],
                'date' => ['nullable', 'date', 'before_or_equal:today'],
                default => ['nullable', 'string', 'max:255'],
            };
        }

        return $rules;
    }

    /**
     * Normaliza los datos validados: solo las claves conocidas, cadenas vacías
     * como null y booleanos como booleanos.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function normalise(string $type, array $data): array
    {
        $clean = [];
        foreach ($this->definitions($type) as $key => $field) {
            $value = $data[$key] ?? null;
            if (is_string($value)) {
                $value = trim($value) === '' ? null : trim($value);
            }
            $clean[$key] = match (true) {
                $value === null => null,
                $field['type'] === 'boolean' => (bool) $value,
                $field['type'] === 'integer' => (int) $value,
                $field['type'] === 'money' => number_format((float) $value, 2, '.', ''),
                in_array($key, ['cau', 'cups'], true) => strtoupper(preg_replace('/\s+/', '', $value)),
                default => $value,
            };
        }

        return $clean;
    }
}
