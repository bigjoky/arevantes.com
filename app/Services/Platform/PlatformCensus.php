<?php

namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Read-only counts that the functional redesign needs before deciding what to
 * merge or retire. Every figure is a plain count from the database; nothing is
 * estimated, and a figure that cannot be read is reported as unavailable.
 */
class PlatformCensus
{
    /** @return list<array{group: string, items: list<array{label: string, value: int|null, note?: string}>}> */
    public function build(): array
    {
        $since = now()->subYear()->toDateString();

        return [
            ['group' => 'Proyectos e instalaciones', 'items' => [
                ...$this->byColumn('installations', 'status', 'Instalaciones en estado'),
                $this->count('Instalaciones con estado comercial (lead, visita reservada, presupuestada)', fn () => DB::table('installations')->whereIn('status', ['lead', 'survey_booked', 'quoted'])->count(), 'Repiten fases de la oportunidad'),
            ]],
            ['group' => 'Comercial', 'items' => [
                ...$this->byColumn('opportunities', 'stage', 'Oportunidades en fase'),
                $this->count('Oportunidades enlazadas a una instalación', fn () => DB::table('opportunities')->whereNotNull('installation_id')->count()),
            ]],
            ['group' => 'Facturas recibidas', 'items' => [
                $this->count('Gastos registrados (total)', fn () => DB::table('expenses')->count()),
                $this->count('Gastos de los últimos 12 meses', fn () => DB::table('expenses')->where('expense_date', '>=', $since)->count()),
                $this->count('Facturas de compra registradas (total)', fn () => DB::table('purchase_documents')->where('type', 'supplier_invoice')->count()),
                $this->count('Facturas de compra de los últimos 12 meses', fn () => DB::table('purchase_documents')->where('type', 'supplier_invoice')->where('created_at', '>=', $since)->count()),
                $this->count('Documentos pendientes en el buzón de compras', fn () => DB::table('purchase_inbox_documents')->whereIn('status', ['pending_review', 'ready'])->count()),
            ]],
            ['group' => 'Maestros de personas y empresas', 'items' => [
                ...$this->byColumn('people', 'category', 'Personas de tipo'),
                $this->count('Proveedores', fn () => DB::table('suppliers')->count()),
                $this->count('Entradas del directorio fiscal', fn () => DB::table('fiscal_entities')->count()),
                $this->count('NIF presentes a la vez en clientes y proveedores', fn () => $this->sharedTaxIds(['people', 'suppliers']), 'Candidatos a ficha única'),
                $this->count('NIF del directorio fiscal que ya están en clientes o proveedores', fn () => $this->directoryOverlap(), 'El directorio no está enlazado'),
            ]],
            ['group' => 'Personal y planificación', 'items' => [
                $this->count('Fichas de personal', fn () => DB::table('people')->where('category', 'staff')->count()),
                $this->count('Fichas de personal con usuario del ERP vinculado', fn () => DB::table('users')->whereIn('person_id', DB::table('people')->where('category', 'staff')->select('id'))->count()),
                $this->count('Técnicos y administradores', fn () => DB::table('users')->whereIn('role', ['technician', 'admin'])->count()),
                $this->count('Perfiles de servicio de campo con horario', fn () => DB::table('field_service_profiles')->whereNotNull('weekly_schedule')->count()),
                $this->count('Festivos cargados para los próximos 12 meses', fn () => DB::table('hr_calendar_holidays')->whereBetween('holiday_date', [now()->toDateString(), now()->addYear()->toDateString()])->count(), 'No hay pantalla para gestionarlos'),
            ]],
            ['group' => 'Planificación avanzada', 'items' => [
                $this->count('Escenarios de planificación', fn () => DB::table('planning_scenarios')->count()),
                $this->count('Solicitudes de planificación', fn () => DB::table('planning_scenario_requests')->count()),
                $this->count('Propuestas de calibración', fn () => DB::table('planning_calibration_proposals')->count()),
            ]],
        ];
    }

    /** @return list<array{label: string, value: int|null}> */
    private function byColumn(string $table, string $column, string $prefix): array
    {
        try {
            return DB::table($table)->selectRaw("{$column} as value, count(*) as total")->groupBy($column)->orderByDesc('total')->get()
                ->map(fn ($row) => ['label' => $prefix.' «'.($row->value ?? 'sin valor').'»', 'value' => (int) $row->total])->all();
        } catch (Throwable) {
            return [['label' => $prefix, 'value' => null, 'note' => 'No disponible']];
        }
    }

    /** @return array{label: string, value: int|null, note?: string} */
    private function count(string $label, callable $query, ?string $note = null): array
    {
        try {
            $value = (int) $query();
        } catch (Throwable) {
            return ['label' => $label, 'value' => null, 'note' => 'No disponible'];
        }

        return ['label' => $label, 'value' => $value] + ($note ? ['note' => $note] : []);
    }

    /** @param list<string> $tables */
    private function sharedTaxIds(array $tables): int
    {
        $sets = array_map(fn ($table) => $this->taxIds($table, 'tax_id'), $tables);

        return count(array_intersect_key(...$sets));
    }

    private function directoryOverlap(): int
    {
        $known = $this->taxIds('people', 'tax_id') + $this->taxIds('suppliers', 'tax_id');

        return count(array_intersect_key($this->taxIds('fiscal_entities', 'tax_id'), $known));
    }

    /** @return array<string, true> normalised tax ids */
    private function taxIds(string $table, string $column): array
    {
        if (! Schema::hasColumn($table, $column)) {
            return [];
        }

        return DB::table($table)->whereNotNull($column)->pluck($column)
            ->map(fn ($id) => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $id)))
            ->filter(fn ($id) => strlen($id) >= 5)->flip()->map(fn () => true)->all();
    }
}
