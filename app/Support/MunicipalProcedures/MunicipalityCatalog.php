<?php

namespace App\Support\MunicipalProcedures;

use Illuminate\Support\Str;

/**
 * Catálogo de ayuntamientos y de los trámites que la app sabe preparar.
 *
 * Cada trámite cita el impreso oficial y la norma consultados. Los datos se
 * revisaron el 13/12/2026 en malaga.eu, sede.malaga.eu y gestrisam.malaga.eu;
 * si el ayuntamiento cambia un impreso hay que actualizar aquí la versión.
 */
class MunicipalityCatalog
{
    public const WORKS_DECLARATION = 'works_declaration';

    public const ICIO_BONUS = 'icio_bonus';

    public const IBI_BONUS = 'ibi_bonus';

    public const TYPES = [self::WORKS_DECLARATION, self::ICIO_BONUS, self::IBI_BONUS];

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return [
            'malaga' => [
                'key' => 'malaga',
                'ine' => '29067',
                'name' => 'Ayuntamiento de Málaga',
                'city_names' => ['malaga'],
                'procedures' => [
                    self::WORKS_DECLARATION => [
                        'label' => 'Declaración responsable de obra',
                        'authority' => 'Gerencia Municipal de Urbanismo, Obras e Infraestructuras',
                        'official_form' => 'GMU2089 «Declaración responsable de obras y/o cambio de uso» (DROBRAS 1.1)',
                        'form_url' => 'https://www.malaga.eu/visorcontenido/SGTDocumentDisplayer/46572/DocumentoTramite46572',
                        'legal_basis' => 'Ordenanza Municipal de Licencias Urbanísticas, Anexo I.1, epígrafe 6 (obras de mejora de la eficiencia energética e integración de renovables); artículo 138.1 de la LISTA',
                        'submission' => 'Solo por la Sede Electrónica del Ayuntamiento, con el formulario oficial. La app prepara los datos y la documentación; no presenta.',
                        'timing' => 'Antes de iniciar la obra.',
                        'documents' => [
                            'Formulario oficial GMU2089 cumplimentado y firmado',
                            'Acreditación de la representación (si actúa Arevantes como representante)',
                            'Nota simple registral con antigüedad inferior a 3 meses',
                            'Fotografía de la zona del inmueble objeto de la actuación',
                            'Memoria técnica descriptiva y gráfica, o presupuesto detallado por partidas',
                            'Certificado de colegiación y habilitación del técnico redactor y director (modelo normalizado)',
                            'Autorizaciones sectoriales previas cuando procedan (Cultura, costas, carreteras, dominio hidráulico, líneas eléctricas)',
                        ],
                    ],
                    self::ICIO_BONUS => [
                        'label' => 'Bonificación del ICIO por energía solar',
                        'authority' => 'Organismo Autónomo de Gestión Tributaria (GESTRISAM)',
                        'official_form' => 'Solicitud general de la Sede Electrónica (impreso autorrellenable)',
                        'form_url' => 'https://sede.malaga.eu/sta/CarpetaPublic/doEvent?APP_CODE=STA&PAGE_CODE=CATALOGO&DETALLE=6269000058789849799500',
                        'legal_basis' => 'Ordenanza Fiscal n.º 4 del ICIO, artículo 8.1.b (BOP 08/04/2025): 95 % para sistemas fotovoltaicos conectados a la red de distribución',
                        'submission' => 'Sede Electrónica, Oficina Municipal de Atención Ciudadana o Registro General. La solicita el dueño de la obra.',
                        'timing' => 'Antes de la finalización de la instalación u obra.',
                        // Ordenanza Fiscal n.º 4, texto de malaga.eu revisado el 19/12/2026.
                        'savings' => [
                            'tax_rate' => 3.8,
                            'bonus_percent' => 95,
                            'source' => 'Ordenanza Fiscal n.º 4 del ICIO: tipo del 3,8 % (artículo 4.3) y bonificación del 95 % de la cuota (artículo 8.1.b)',
                        ],
                        'documents' => [
                            'Solicitud firmada por el dueño de la obra',
                            'Presupuesto que determine razonadamente el coste de la instalación bonificada',
                            'Factura detallada de la instalación',
                            'Certificado de que la instalación no es obligatoria conforme a la normativa específica',
                            'Documento justificativo de la aprobación por un organismo competente',
                            'La ordenanza exige que la documentación técnica esté suscrita por técnico competente y visada por su colegio',
                        ],
                    ],
                    self::IBI_BONUS => [
                        'label' => 'Bonificación del IBI por energía solar',
                        'authority' => 'Organismo Autónomo de Gestión Tributaria (GESTRISAM)',
                        'official_form' => 'Modelo 339 v.13 «IBI. Bonificación por instalación de sistemas para aprovechamiento térmico y/o eléctrico de la energía solar» (UO GTRIS2481)',
                        'form_url' => 'https://sede.malaga.eu/sta/CarpetaPublic/doEvent?APP_CODE=STA&PAGE_CODE=CATALOGO&DETALLE=6269000058789839899500',
                        'legal_basis' => 'Ordenanza Fiscal n.º 1 del IBI, artículos 14 y 17: 15 % de la cuota íntegra durante un máximo de 3 años, solo para inmuebles de uso catastral vivienda; tope anual del 33 % del coste de la instalación',
                        'submission' => 'Sede Electrónica, Oficina Municipal de Atención Ciudadana o Registro General. La solicita el titular del recibo o su representante.',
                        'timing' => 'Después de la puesta en funcionamiento. Lo presentado después del 31 de enero cuenta para el ejercicio siguiente.',
                        'savings' => [
                            'bonus_percent' => 15,
                            'annual_cap_percent_of_cost' => 33,
                            'source' => 'Ordenanza Fiscal n.º 1 del IBI, artículo 14: 15 % de la cuota íntegra durante un máximo de 3 años, con un tope anual del 33 % del coste de la instalación',
                        ],
                        'documents' => [
                            'Modelo 339 firmado',
                            'NIF del solicitante y, en su caso, del representante y acreditación de la representación',
                            'Factura detallada de la instalación y justificante de pago',
                            'Solicitud de puesta en funcionamiento ante la Junta de Andalucía, Certificado de Instalación Eléctrica (CIE) y memoria técnica o proyecto',
                            'Título de propiedad, solo si los recibos no están a nombre del titular',
                            'Orden de domiciliación de los tributos periódicos no domiciliados',
                            'En propiedad horizontal con instalación compartida: relación de viviendas y acuerdo de reparto con CAU y CUPS',
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    public function municipality(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }

    /** INE code, to know the local holidays of the town hall. */
    public function ine(string $key): string
    {
        return $this->municipality($key)['ine'] ?? '';
    }

    /** @return array<string, mixed>|null */
    public function procedure(string $municipality, string $type): ?array
    {
        return $this->municipality($municipality)['procedures'][$type] ?? null;
    }

    public function matchesCity(string $municipality, ?string $city): bool
    {
        $names = $this->municipality($municipality)['city_names'] ?? [];

        return $city !== null && in_array(Str::of($city)->ascii()->lower()->trim()->toString(), $names, true);
    }

    /** Municipio del catálogo que corresponde al emplazamiento, si lo hay. */
    public function forCity(?string $city): ?string
    {
        foreach (array_keys($this->all()) as $key) {
            if ($this->matchesCity($key, $city)) {
                return $key;
            }
        }

        return null;
    }
}
