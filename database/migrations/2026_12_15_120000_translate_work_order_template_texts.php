<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nombres y títulos de las plantillas de serie y los textos de fotos y documentos de entrega, en español.
 * Mismo criterio que las listas de comprobación: solo textos idénticos a los originales, nunca las claves,
 * las órdenes cerradas o firmadas se quedan como están y updated_at no cambia.
 */
return new class extends Migration
{
    private const NAMES = [
        'Solar · Technical survey' => 'Fotovoltaica · Estudio técnico',
        'Solar · Installation' => 'Fotovoltaica · Instalación',
        'Solar · Commissioning' => 'Fotovoltaica · Puesta en marcha',
        'HVAC · Technical survey' => 'Climatización · Estudio técnico',
        'HVAC · Installation' => 'Climatización · Instalación',
        'HVAC · Commissioning' => 'Climatización · Puesta en marcha',
        'EV charging · Technical survey' => 'Punto de recarga · Estudio técnico',
        'EV charging · Installation' => 'Punto de recarga · Instalación',
        'EV charging · Commissioning' => 'Punto de recarga · Puesta en marcha',
        'Electrical · Technical survey' => 'Electricidad · Estudio técnico',
        'Electrical · Installation' => 'Electricidad · Instalación',
        'Electrical · Commissioning' => 'Electricidad · Puesta en marcha',
        'Security · Technical survey' => 'Seguridad · Estudio técnico',
        'Security · Installation' => 'Seguridad · Instalación',
        'Security · Commissioning' => 'Seguridad · Puesta en marcha',
    ];

    private const TITLES = [
        'Solar technical survey' => 'Estudio técnico fotovoltaico',
        'Solar installation' => 'Instalación fotovoltaica',
        'Solar commissioning and handover' => 'Puesta en marcha y entrega de la instalación fotovoltaica',
        'HVAC technical survey' => 'Estudio técnico de climatización',
        'HVAC installation' => 'Instalación de climatización',
        'HVAC commissioning and handover' => 'Puesta en marcha y entrega de la climatización',
        'EV charging technical survey' => 'Estudio técnico del punto de recarga',
        'EV charging installation' => 'Instalación del punto de recarga',
        'EV charging commissioning and handover' => 'Puesta en marcha y entrega del punto de recarga',
        'Electrical technical survey' => 'Estudio técnico eléctrico',
        'Electrical installation' => 'Instalación eléctrica',
        'Electrical commissioning and handover' => 'Puesta en marcha y entrega de la instalación eléctrica',
        'Security system technical survey' => 'Estudio técnico del sistema de seguridad',
        'Alarm and security system installation' => 'Instalación de alarma y sistema de seguridad',
        'Security system commissioning and handover' => 'Puesta en marcha y entrega del sistema de seguridad',
        'Survey' => 'Estudio técnico',
        'Installation' => 'Instalación',
        'Commissioning' => 'Puesta en marcha',
        'Maintenance' => 'Mantenimiento',
        'Repair' => 'Reparación',
    ];

    private const LABELS = [
        'Commissioning and production test report' => 'Informe de puesta en marcha y prueba de producción',
        'Electrical certificate when applicable' => 'Certificado eléctrico, si corresponde',
        'Monitoring access and user guide' => 'Acceso a la monitorización y guía de uso',
        'Commissioning and operating test report' => 'Informe de puesta en marcha y prueba de funcionamiento',
        'Refrigerant and leak-test record' => 'Registro de refrigerante y prueba de fugas',
        'Maintenance plan and user guide' => 'Plan de mantenimiento y guía de uso',
        'Protection and charging test report' => 'Informe de pruebas de protecciones y de carga',
        'Charging access and user guide' => 'Acceso al punto de recarga y guía de uso',
        'Signed work report' => 'Parte de trabajo firmado',
        'Equipment manuals and warranties' => 'Manuales y garantías de los equipos',
        'Equipment manuals' => 'Manuales de los equipos',
        'Electrical test report' => 'Informe de pruebas eléctricas',
        'As-built circuit schedule' => 'Esquema final de circuitos',
        'Device and zone schedule' => 'Relación de dispositivos y zonas',
        'Privacy and recording configuration' => 'Configuración de privacidad y grabación',
        'Monitoring connection document when applicable' => 'Documento de conexión a la central receptora, si corresponde',
        'Commissioning and functional test report' => 'Informe de puesta en marcha y pruebas de funcionamiento',
        'Customer user guide' => 'Guía de uso para el cliente',
        'Site and work-area overview' => 'Vista general del lugar y la zona de trabajo',
        'Existing services and installation constraints' => 'Instalaciones existentes y condicionantes',
        'Area before work' => 'Zona antes del trabajo',
        'Finished installation' => 'Instalación terminada',
        'Functional test result' => 'Resultado de la prueba de funcionamiento',
        'Installation ready for customer handover' => 'Instalación lista para entregar al cliente',
        'Existing panel and protections' => 'Cuadro y protecciones existentes',
        'Supply point and meter' => 'Punto de suministro y contador',
        'Installed protections and labels' => 'Protecciones instaladas y etiquetas',
        'Finished electrical installation' => 'Instalación eléctrica terminada',
        'Recorded test results' => 'Resultados de las pruebas anotados',
        'Energised panel and final labels' => 'Cuadro en tensión y etiquetas finales',
        'Completed installation at handover' => 'Instalación terminada en la entrega',
        'Site overview' => 'Vista general del lugar',
        'Entrances and access points' => 'Entradas y puntos de acceso',
        'Coverage and installation constraints' => 'Cobertura y condicionantes de la instalación',
        'Control panel and communication equipment' => 'Central y equipos de comunicación',
        'Installed detectors, cameras or access devices' => 'Detectores, cámaras o dispositivos de acceso instalados',
        'Final device installation' => 'Instalación final de los dispositivos',
        'System ready for customer handover' => 'Sistema listo para entregar al cliente',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $taken = DB::table('work_order_templates')->pluck('name')->flip();
            foreach (DB::table('work_order_templates')->get(['id', 'name', 'title', 'required_evidence', 'handover_documents']) as $template) {
                $changes = $this->texts($template);
                $name = self::NAMES[$template->name] ?? null;
                // El nombre es único: si la oficina ya usa el nombre en español, se deja el original.
                if ($name !== null && ! $taken->has($name)) {
                    $changes['name'] = $name;
                    $taken->put($name, true);
                }
                if ($changes !== []) {
                    DB::table('work_order_templates')->where('id', $template->id)->update($changes);
                }
            }

            $open = DB::table('work_orders')->whereNotIn('status', ['completed', 'cancelled'])->whereNull('signed_at')->get(['id', 'title', 'required_evidence', 'handover_documents']);
            foreach ($open as $order) {
                if (($changes = $this->texts($order)) !== []) {
                    DB::table('work_orders')->where('id', $order->id)->update($changes);
                }
            }

            $cycles = DB::table('service_cycle_commitments')->whereNull('work_order_id')->whereNotNull('technical_snapshot')->get(['id', 'technical_snapshot']);
            foreach ($cycles as $cycle) {
                $snapshot = json_decode($cycle->technical_snapshot, true);
                $template = $snapshot['template'] ?? null;
                if (! is_array($template)) {
                    continue;
                }
                $translated = [
                    ...$template,
                    'name' => is_string($template['name'] ?? null) ? (self::NAMES[$template['name']] ?? $template['name']) : ($template['name'] ?? null),
                    'title' => is_string($template['title'] ?? null) ? (self::TITLES[$template['title']] ?? $template['title']) : ($template['title'] ?? null),
                    'required_evidence' => $this->labels($template['required_evidence'] ?? null),
                    'handover_documents' => $this->labels($template['handover_documents'] ?? null),
                ];
                $translated = array_intersect_key($translated, $template);
                if ($translated !== $template) {
                    $snapshot['template'] = $translated;
                    DB::table('service_cycle_commitments')->where('id', $cycle->id)->update(['technical_snapshot' => $this->encode($snapshot)]);
                }
            }
        });
    }

    public function down(): void
    {
        // Los textos en inglés no se recuperan: ya no se distinguen de los escritos a mano en español.
    }

    /** @return array<string, string> */
    private function texts(object $row): array
    {
        $changes = [];
        if (isset(self::TITLES[$row->title])) {
            $changes['title'] = self::TITLES[$row->title];
        }
        foreach (['required_evidence', 'handover_documents'] as $column) {
            $original = $row->{$column} === null ? null : json_decode($row->{$column}, true);
            $translated = $this->labels($original);
            if ($translated !== $original) {
                $changes[$column] = $this->encode($translated);
            }
        }

        return $changes;
    }

    private function labels(mixed $items): mixed
    {
        if (! is_array($items)) {
            return $items;
        }

        return array_map(fn (mixed $item): mixed => is_array($item) && is_string($item['label'] ?? null)
            ? [...$item, 'label' => self::LABELS[$item['label']] ?? $item['label']]
            : $item, $items);
    }

    private function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }
};
