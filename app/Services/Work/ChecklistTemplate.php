<?php

namespace App\Services\Work;

class ChecklistTemplate
{
    public function for(string $serviceType, string $kind = 'installation'): array
    {
        $common = ['Confirmar que la zona de trabajo es segura y está aislada', 'Fotografiar el trabajo terminado', 'Limpiar la zona de trabajo y retirar los residuos', 'Explicar el resultado al cliente'];
        $byKind = match ($kind) {
            'survey' => ['Confirmar las necesidades del cliente', 'Fotografiar el lugar y los accesos', 'Anotar mediciones y condicionantes eléctricos', 'Identificar los riesgos y los permisos'],
            'commissioning' => ['Comprobar la documentación de la instalación', 'Anotar las mediciones de la puesta en marcha', 'Configurar la monitorización', 'Hacer las pruebas de funcionamiento'],
            'maintenance' => ['Revisar el historial de intervenciones', 'Revisar y limpiar los equipos', 'Anotar las mediciones de funcionamiento', 'Anotar las recomendaciones preventivas'],
            'repair' => ['Confirmar la avería comunicada', 'Anotar el diagnóstico y la causa', 'Anotar las piezas sustituidas', 'Comprobar que la avería no se repite'],
            default => [],
        };
        $byService = match ($serviceType) {
            'solar' => ['Comprobar la fijación y la estanqueidad de la cubierta', 'Comprobar la polaridad y el aislamiento en continua', 'Registrar los números de serie del inversor y los módulos', 'Comprobar las protecciones y la toma de tierra', 'Poner en marcha la monitorización y comprobar la producción'],
            'ev_charger' => ['Comprobar el circuito dedicado y las protecciones', 'Comprobar la toma de tierra y el aislamiento', 'Registrar el número de serie del cargador', 'Configurar el balanceo de potencia', 'Hacer la prueba de carga'],
            'hvac' => ['Comprobar el desagüe de condensados', 'Hacer la prueba de presión y de fugas', 'Registrar los números de serie de las unidades interior y exterior', 'Comprobar las temperaturas de funcionamiento', 'Explicar los filtros y el mantenimiento'],
            'electrical' => ['Comprobar la sección y el recorrido de los cables', 'Probar las protecciones y la toma de tierra', 'Medir el aislamiento y la continuidad', 'Etiquetar los circuitos y actualizar el esquema del cuadro', 'Registrar el certificado y la prueba de funcionamiento'],
            'security' => ['Confirmar la cobertura de los detectores y las cámaras', 'Registrar los números de serie de la central, los detectores y las cámaras', 'Probar los avisos de sabotaje, corte de corriente y comunicación', 'Comprobar los permisos de los usuarios y las zonas de privacidad', 'Hacer las pruebas de alarma, grabación y entrega'],
            default => ['Confirmar el alcance técnico', 'Registrar los equipos instalados', 'Comprobar las protecciones y las medidas de seguridad', 'Hacer las pruebas de funcionamiento'],
        };

        return array_map(fn ($label) => ['label' => $label, 'is_required' => true], [...$byKind, ...$byService, ...$common]);
    }
}
