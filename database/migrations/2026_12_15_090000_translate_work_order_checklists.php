<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Las listas de comprobación de serie se guardaron en inglés. Se traducen solo los textos idénticos a los
 * originales. No cambia updated_at: la app lo usa para detectar conflictos con lo guardado sin cobertura.
 */
return new class extends Migration
{
    private const LABELS = [
        'Confirm customer requirements and scope' => 'Confirmar las necesidades del cliente y el alcance',
        'Inspect existing services and access' => 'Revisar las instalaciones existentes y los accesos',
        'Record measurements and constraints' => 'Anotar mediciones y condicionantes',
        'Confirm permits and documentation required' => 'Confirmar los permisos y la documentación necesarios',
        'Confirm approved scope and safe working conditions' => 'Confirmar el alcance aprobado y que se puede trabajar con seguridad',
        'Record equipment and serial numbers' => 'Registrar los equipos y sus números de serie',
        'Complete functional and safety tests' => 'Hacer las pruebas de funcionamiento y seguridad',
        'Explain operation and maintenance to the customer' => 'Explicar al cliente el uso y el mantenimiento',
        'Confirm the complete handover package' => 'Comprobar que la documentación de entrega está completa',
        'Confirm supply and contracted power' => 'Confirmar el suministro y la potencia contratada',
        'Inspect service entrance, panel and protections' => 'Revisar la acometida, el cuadro y las protecciones',
        'Record voltage, phase and earthing constraints' => 'Anotar tensión, fases y condicionantes de la toma de tierra',
        'Measure routes and identify affected circuits' => 'Medir los recorridos e identificar los circuitos afectados',
        'Confirm certificate and permit requirements' => 'Confirmar los certificados y permisos necesarios',
        'Confirm isolation and lockout' => 'Confirmar el corte de tensión y el bloqueo',
        'Verify conductor sizing and routing' => 'Comprobar la sección y el recorrido de los conductores',
        'Install and label protections and circuits' => 'Instalar y etiquetar las protecciones y los circuitos',
        'Test earthing, insulation and continuity' => 'Comprobar la toma de tierra, el aislamiento y la continuidad',
        'Record final measurements and as-built changes' => 'Anotar las mediciones finales y los cambios respecto al proyecto',
        'Verify installation documentation' => 'Comprobar la documentación de la instalación',
        'Record protection and circuit test results' => 'Anotar los resultados de las pruebas de protecciones y circuitos',
        'Complete energisation and functional tests' => 'Poner en tensión y hacer las pruebas de funcionamiento',
        'Explain operation and safe isolation to customer' => 'Explicar al cliente el uso y cómo cortar la tensión con seguridad',
        'Confirm handover documentation' => 'Comprobar la documentación de entrega',
        'Confirm risks, users and operating expectations' => 'Confirmar los riesgos, los usuarios y el uso previsto',
        'Map entrances, detection zones and camera coverage' => 'Situar en el plano los accesos, las zonas de detección y la cobertura de las cámaras',
        'Review network, power and communication paths' => 'Revisar la red, la alimentación y las vías de comunicación',
        'Identify privacy-sensitive areas and retention needs' => 'Identificar las zonas sensibles para la privacidad y el plazo de conservación necesario',
        'Confirm monitoring and handover requirements' => 'Confirmar los requisitos de supervisión y de entrega',
        'Confirm approved coverage and privacy zones' => 'Confirmar la cobertura aprobada y las zonas de privacidad',
        'Install and label panel, detectors, cameras and access devices' => 'Instalar y etiquetar la central, los detectores, las cámaras y los dispositivos de acceso',
        'Record equipment serial numbers and locations' => 'Registrar los números de serie y la ubicación de los equipos',
        'Test power-loss, tamper and communication alerts' => 'Probar los avisos de corte de corriente, sabotaje y comunicación',
        'Configure authorised users with least privilege' => 'Configurar los usuarios autorizados con los permisos mínimos',
        'Test every zone, detector, camera and access point' => 'Probar cada zona, detector, cámara y punto de acceso',
        'Verify tamper, outage and communications behaviour' => 'Comprobar la respuesta ante sabotaje, corte de corriente y fallo de comunicación',
        'Confirm recording, privacy masks and authorised access' => 'Comprobar la grabación, las máscaras de privacidad y los accesos autorizados',
        'Train customer on arming, alerts and user management' => 'Enseñar al cliente a conectar la alarma, atender avisos y gestionar usuarios',
        'Confirm handover documents and support contacts' => 'Comprobar los documentos de entrega y los contactos de asistencia',
        'Confirm work area is safe and isolated' => 'Confirmar que la zona de trabajo es segura y está aislada',
        'Photograph completed work' => 'Fotografiar el trabajo terminado',
        'Clean work area and remove waste' => 'Limpiar la zona de trabajo y retirar los residuos',
        'Explain outcome to customer' => 'Explicar el resultado al cliente',
        'Confirm customer requirements' => 'Confirmar las necesidades del cliente',
        'Photograph site and access' => 'Fotografiar el lugar y los accesos',
        'Record measurements and electrical constraints' => 'Anotar mediciones y condicionantes eléctricos',
        'Identify risks and permits' => 'Identificar los riesgos y los permisos',
        'Record commissioning measurements' => 'Anotar las mediciones de la puesta en marcha',
        'Configure monitoring' => 'Configurar la monitorización',
        'Complete functional tests' => 'Hacer las pruebas de funcionamiento',
        'Review previous service history' => 'Revisar el historial de intervenciones',
        'Inspect and clean equipment' => 'Revisar y limpiar los equipos',
        'Record operating measurements' => 'Anotar las mediciones de funcionamiento',
        'List preventive recommendations' => 'Anotar las recomendaciones preventivas',
        'Confirm reported fault' => 'Confirmar la avería comunicada',
        'Record diagnosis and root cause' => 'Anotar el diagnóstico y la causa',
        'Record replaced parts' => 'Anotar las piezas sustituidas',
        'Complete recurrence test' => 'Comprobar que la avería no se repite',
        'Verify mounting and roof sealing' => 'Comprobar la fijación y la estanqueidad de la cubierta',
        'Check DC polarity and insulation' => 'Comprobar la polaridad y el aislamiento en continua',
        'Record inverter and module serial numbers' => 'Registrar los números de serie del inversor y los módulos',
        'Verify protections and earthing' => 'Comprobar las protecciones y la toma de tierra',
        'Commission monitoring and production' => 'Poner en marcha la monitorización y comprobar la producción',
        'Verify dedicated circuit and protections' => 'Comprobar el circuito dedicado y las protecciones',
        'Check earthing and insulation' => 'Comprobar la toma de tierra y el aislamiento',
        'Record charger serial number' => 'Registrar el número de serie del cargador',
        'Configure power balancing' => 'Configurar el balanceo de potencia',
        'Complete charging test' => 'Hacer la prueba de carga',
        'Verify condensate drainage' => 'Comprobar el desagüe de condensados',
        'Perform pressure and leak test' => 'Hacer la prueba de presión y de fugas',
        'Record indoor and outdoor unit serials' => 'Registrar los números de serie de las unidades interior y exterior',
        'Check operating temperatures' => 'Comprobar las temperaturas de funcionamiento',
        'Explain filters and maintenance' => 'Explicar los filtros y el mantenimiento',
        'Verify cable sizing and routing' => 'Comprobar la sección y el recorrido de los cables',
        'Test protections and earthing' => 'Probar las protecciones y la toma de tierra',
        'Measure insulation and continuity' => 'Medir el aislamiento y la continuidad',
        'Label circuits and update panel schedule' => 'Etiquetar los circuitos y actualizar el esquema del cuadro',
        'Record certificate and functional test' => 'Registrar el certificado y la prueba de funcionamiento',
        'Confirm detection and camera coverage' => 'Confirmar la cobertura de los detectores y las cámaras',
        'Record control panel, detector and camera serials' => 'Registrar los números de serie de la central, los detectores y las cámaras',
        'Test tamper, power-loss and communication alerts' => 'Probar los avisos de sabotaje, corte de corriente y comunicación',
        'Verify user permissions and privacy zones' => 'Comprobar los permisos de los usuarios y las zonas de privacidad',
        'Complete alarm, recording and handover tests' => 'Hacer las pruebas de alarma, grabación y entrega',
        'Confirm technical scope' => 'Confirmar el alcance técnico',
        'Record installed equipment' => 'Registrar los equipos instalados',
        'Verify protections and safety measures' => 'Comprobar las protecciones y las medidas de seguridad',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('work_order_templates')->whereNotNull('checklist')->get(['id', 'checklist']) as $template) {
                $original = json_decode($template->checklist, true);
                $translated = $this->translate($original);
                if ($translated !== $original) {
                    DB::table('work_order_templates')->where('id', $template->id)->update(['checklist' => $this->encode($translated)]);
                }
            }

            // Las órdenes cerradas o ya firmadas se quedan como se firmaron.
            $open = DB::table('work_orders')->whereNotIn('status', ['completed', 'cancelled'])->whereNull('signed_at')->select('id');
            foreach (self::LABELS as $english => $spanish) {
                DB::table('work_order_checklist_items')->where('label', $english)->whereIn('work_order_id', $open)->update(['label' => $spanish]);
            }

            // Visitas de mantenimiento sin orden todavía: su lista se copiará de aquí.
            $cycles = DB::table('service_cycle_commitments')->whereNull('work_order_id')->whereNotNull('technical_snapshot')->get(['id', 'technical_snapshot']);
            foreach ($cycles as $cycle) {
                $snapshot = json_decode($cycle->technical_snapshot, true);
                $original = $snapshot['template']['checklist'] ?? null;
                $translated = $this->translate($original);
                if ($translated !== $original) {
                    $snapshot['template']['checklist'] = $translated;
                    DB::table('service_cycle_commitments')->where('id', $cycle->id)->update(['technical_snapshot' => $this->encode($snapshot)]);
                }
            }
        });
    }

    public function down(): void
    {
        // Los textos en inglés no se recuperan: ya no se distinguen de los escritos a mano en español.
    }

    private function translate(mixed $checklist): mixed
    {
        if (! is_array($checklist)) {
            return $checklist;
        }

        return array_map(function (mixed $item): mixed {
            if (is_array($item) && is_string($item['label'] ?? null)) {
                return [...$item, 'label' => self::LABELS[$item['label']] ?? $item['label']];
            }

            return is_string($item) ? (self::LABELS[$item] ?? $item) : $item;
        }, $checklist);
    }

    private function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }
};
