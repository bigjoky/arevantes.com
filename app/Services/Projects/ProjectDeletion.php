<?php

namespace App\Services\Projects;

use App\Models\Installation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Un proyecto solo se elimina si no tiene ningún registro de trabajo, dinero o material. */
class ProjectDeletion
{
    /** Tablas con datos propios que se perderían o quedarían sin proyecto. */
    public const RECORDS = [
        'quotes' => 'presupuestos',
        'sales_documents' => 'facturas y documentos de venta',
        'purchase_documents' => 'compras',
        'expenses' => 'gastos',
        'expense_claims' => 'notas de gasto',
        'work_orders' => 'órdenes de trabajo',
        'crm_activities' => 'actividades',
        'service_tickets' => 'incidencias',
        'maintenance_plans' => 'planes de mantenimiento',
        'installation_assets' => 'equipos instalados',
        'installation_material_requirements' => 'necesidades de material',
        'stock_reservations' => 'reservas de material',
        'stock_movements' => 'movimientos de almacén',
        'municipal_procedures' => 'trámites municipales',
        'economic_reviews' => 'revisiones económicas',
        'economic_review_cases' => 'casos de revisión económica',
        'stock_write_offs' => 'mermas de almacén',
        'material_requests' => 'solicitudes de material',
        'serial_numbers' => 'números de serie',
        'serial_number_events' => 'historial de números de serie',
        'opportunities' => 'oportunidades',
        'engineering_dossiers' => 'expedientes técnicos',
        'financial_forecast_items' => 'previsiones financieras',
        'customer_satisfaction_surveys' => 'encuestas de satisfacción',
        'monitoring_readings' => 'lecturas de monitorización',
        'monitoring_alerts' => 'avisos de monitorización',
        'portfolio_projects' => 'proyectos publicados en la web',
    ];

    /** Vínculos y textos auxiliares sin valor propio: no impiden eliminar. El suministro es del cliente y solo pierde el vínculo. */
    public const AUXILIARY = ['installation_person', 'remote_stations', 'ai_generations', 'ai_action_proposals', 'supply_points'];

    /** @return list<string> */
    public function blockers(Installation $installation): array
    {
        // Some modules are not installed in every copy; a missing table holds no records.
        $records = array_intersect_key(self::RECORDS, array_flip(Schema::getTableListing(schemaQualified: false)));
        $query = DB::query();
        foreach (array_keys($records) as $table) {
            $query->selectRaw('exists(select 1 from '.$table.' where installation_id = ?) as '.$table, [$installation->id]);
        }
        $found = (array) $query->first();

        return array_values(array_filter($records, fn ($label, $table) => (bool) $found[$table], ARRAY_FILTER_USE_BOTH));
    }

    public function delete(Installation $installation): void
    {
        DB::transaction(function () use ($installation): void {
            $locked = Installation::lockForUpdate()->findOrFail($installation->id);
            if ($blockers = $this->blockers($locked)) {
                throw ValidationException::withMessages(['project' => 'No se puede eliminar: el proyecto tiene '.implode(', ', $blockers).'. Si no sigue adelante, cambia su estado a Cancelado.']);
            }
            $locked->delete();
        });
    }
}
