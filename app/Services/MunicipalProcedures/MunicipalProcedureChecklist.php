<?php

namespace App\Services\MunicipalProcedures;

use App\Models\Installation;
use App\Models\MunicipalProcedure;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
use Carbon\CarbonImmutable;

/**
 * Comprueba si un trámite puede prepararse con los datos reales de la
 * instalación y del propio trámite.
 *
 * Estados de cada comprobación:
 *  - ok: dato disponible y válido.
 *  - missing: falta un dato; se puede completar en la app.
 *  - blocked: el trámite no procede tal como está (otro título habilitante,
 *    plazo vencido, requisito legal incumplido).
 *  - warning: aviso que no impide prepararlo.
 *  - manual: se aporta fuera de la app (documento o firma).
 */
class MunicipalProcedureChecklist
{
    private const SOLAR_TYPES = ['solar', 'solar_pv'];

    /** El IBAN va dentro del modelo 339 y la app no lo guarda por separado. */
    private const NOT_ATTACHABLE = ['direct_debit'];

    public function __construct(private readonly MunicipalityCatalog $catalog) {}

    /** @return list<array{key: string, label: string, status: string, detail: ?string, source: string}> */
    public function for(MunicipalProcedure $procedure, ?CarbonImmutable $today = null): array
    {
        $attachments = $procedure->attachments->groupBy('kind');

        // Un documento exigido pasa a disponible cuando está adjunto al trámite.
        return array_map(function (array $item) use ($attachments): array {
            $files = $item['source'] === 'document' ? $attachments->get($item['key']) : null;

            return $files ? ['status' => 'ok', 'detail' => 'Adjunto: '.$files->pluck('original_name')->join(', ')] + $item : $item;
        }, $this->items($procedure, $today ?? CarbonImmutable::today()));
    }

    /**
     * Documentos exigidos que se pueden adjuntar al trámite.
     *
     * @return array<string, string>
     */
    public function documentKinds(MunicipalProcedure $procedure): array
    {
        return collect($this->items($procedure, CarbonImmutable::today()))
            ->where('source', 'document')
            ->whereNotIn('key', self::NOT_ATTACHABLE)
            ->pluck('label', 'key')
            ->all();
    }

    /** @return list<array{key: string, label: string, status: string, detail: ?string, source: string}> */
    private function items(MunicipalProcedure $procedure, CarbonImmutable $today): array
    {
        $installation = $procedure->installation;
        $items = $this->common($procedure, $installation);

        return array_merge($items, match ($procedure->type) {
            MunicipalityCatalog::WORKS_DECLARATION => $this->worksDeclaration($procedure, $installation),
            MunicipalityCatalog::ICIO_BONUS => $this->icioBonus($procedure, $installation),
            MunicipalityCatalog::IBI_BONUS => $this->ibiBonus($procedure, $installation, $today),
            default => [],
        });
    }

    /** @param list<array{status: string}> $items */
    public function isReady(array $items): bool
    {
        return collect($items)->every(fn (array $item) => ! in_array($item['status'], ['missing', 'blocked'], true));
    }

    /** Ejercicios del IBI a los que alcanzaría la bonificación según la fecha de presentación. */
    public function ibiYears(?string $installationDate, CarbonImmutable $today): ?array
    {
        if (! $installationDate) {
            return null;
        }
        $first = CarbonImmutable::parse($installationDate)->year + 1;
        $last = $first + 2;
        // Lo presentado después del 31 de enero se considera para el ejercicio siguiente.
        $applies = $today->month === 1 ? $today->year : $today->year + 1;
        $from = max($first, $applies);

        return ['first' => $first, 'last' => $last, 'from' => $from, 'years' => $from <= $last ? range($from, $last) : []];
    }

    private function common(MunicipalProcedure $procedure, Installation $installation): array
    {
        $customer = $installation->customer;
        $name = $customer ? trim(($customer->company_name ?: trim($customer->first_name.' '.$customer->last_name))) : '';
        $taxId = $customer?->tax_id ?: $customer?->document_number;
        $isSolar = in_array($installation->service_type, self::SOLAR_TYPES, true);

        return [
            $this->item('municipality', 'Emplazamiento en el municipio', $this->catalog->matchesCity($procedure->municipality, $installation->site_city) ? 'ok' : 'blocked',
                $installation->site_city ? 'Municipio de la instalación: '.$installation->site_city : 'La instalación no tiene municipio', 'installation'),
            $this->item('applicant', 'Titular con nombre y NIF', $name !== '' && $taxId ? 'ok' : 'missing',
                $name !== '' ? $name.($taxId ? ' · '.$taxId : ' · sin NIF') : 'La instalación no tiene titular', 'customer'),
            $this->item('site_address', 'Dirección del emplazamiento', filled($installation->site_address_line_1) ? 'ok' : 'missing',
                $installation->siteSnapshot()['address'], 'installation'),
            $this->item('cadastral_reference', 'Referencia catastral', filled($installation->cadastral_reference) ? 'ok' : 'missing',
                $installation->cadastral_reference, 'installation'),
            $this->item('solar', 'Instalación de energía solar', $isSolar ? 'ok' : ($procedure->type === MunicipalityCatalog::WORKS_DECLARATION ? 'warning' : 'blocked'),
                $isSolar ? null : 'La bonificación solo alcanza a instalaciones de aprovechamiento de la energía solar', 'installation'),
            $this->item('representation', 'Acreditación de la representación', $procedure->value('filed_by_representative') === false ? 'ok' : 'manual',
                match ($procedure->value('filed_by_representative')) {
                    true => 'La empresa presenta en nombre del titular: modelo firmado por ambos y copia del DNI del titular',
                    false => 'No hace falta: presenta el propio titular',
                    default => 'Necesaria si un representante presenta en nombre del titular',
                }, 'document'),
        ];
    }

    private function worksDeclaration(MunicipalProcedure $p, Installation $installation): array
    {
        $soil = $p->value('soil_class');
        $licenceReasons = collect([
            $soil === 'urbano_atu' ? 'suelo urbano sometido a actuación de transformación urbanística' : null,
            $p->value('protected_building') ? 'edificio protegido' : null,
            $p->value('archaeology_zone') ? 'zona de protección arqueológica' : null,
            $p->value('safo') ? 'edificación en situación de asimilado a fuera de ordenación' : null,
        ])->filter()->values();
        $pem = $p->value('pem_amount');
        // Sin respuesta expresa a cada condición no se puede afirmar que baste la declaración.
        $unanswered = $soil === null || collect(['protected_building', 'heritage_environment', 'archaeology_zone', 'safo'])
            ->contains(fn (string $key) => $p->value($key) === null);
        $titleStatus = $licenceReasons->isNotEmpty() ? 'blocked' : ($unanswered ? 'missing' : 'ok');

        return [
            $this->item('soil_class', 'Clase de suelo', $soil === null ? 'missing' : 'ok', $soil, 'procedure'),
            $this->item('title', 'Declaración responsable admisible', $titleStatus, match ($titleStatus) {
                'blocked' => 'Requiere licencia urbanística: '.$licenceReasons->join(', '),
                'missing' => 'Indica la clase de suelo y si el edificio está protegido, en entorno de BIC, en zona arqueológica o en SAFO',
                default => null,
            }, 'procedure'),
            $this->item('heritage_environment', 'Entorno de BIC o conjunto histórico', match ($p->value('heritage_environment')) {
                null => 'missing', true => 'warning', default => 'ok',
            },
                $p->value('heritage_environment') ? 'Hay que aportar el CSV de la autorización o comunicación a la Consejería de Cultura' : null, 'procedure'),
            $this->item('property_kind', 'Ubicación de las obras', $p->value('property_kind') ? 'ok' : 'missing', $p->value('property_kind'), 'procedure'),
            $this->item('works_description', 'Descripción de la actuación', filled($p->value('works_description')) ? 'ok' : 'missing', null, 'procedure'),
            $this->item('pem_amount', 'Presupuesto de ejecución material (sin IVA)', $pem !== null && (float) $pem > 0 ? 'ok' : 'missing', $pem, 'procedure'),
            $this->item('start_within_months', 'Plazo de inicio (máx. 6 meses)', $p->value('start_within_months') ? 'ok' : 'missing', $p->value('start_within_months'), 'procedure'),
            $this->item('execution_months', 'Plazo de ejecución (máx. 24 meses)', $p->value('execution_months') ? 'ok' : 'missing', $p->value('execution_months'), 'procedure'),
            $this->item('technician', 'Técnico redactor y director con n.º de colegiado', filled($p->value('technician_name')) && filled($p->value('technician_registration')) ? 'ok' : 'missing',
                $p->value('technician_name'), 'procedure'),
            $this->item('technical_data', 'Potencia y número de módulos', $installation->system_power_kw && $installation->panel_count ? 'ok' : 'missing',
                $installation->system_power_kw ? $installation->system_power_kw.' kW · '.($installation->panel_count ?: '—').' módulos' : null, 'installation'),
            $this->item('not_started', 'Obra no iniciada', $installation->completed_date ? 'warning' : 'ok',
                $installation->completed_date ? 'La instalación consta como finalizada; la declaración debe presentarse antes de iniciar la obra' : null, 'installation'),
            $this->item('land_registry', 'Nota simple registral (menos de 3 meses)', 'manual', null, 'document'),
            $this->item('photo', 'Fotografía de la zona de actuación', 'manual', null, 'document'),
            $this->item('technician_certificate', 'Certificado de colegiación y habilitación del técnico', 'manual', null, 'document'),
            $this->item('official_form', 'Presentación con el formulario oficial GMU2089 en la Sede', 'manual', null, 'document'),
        ];
    }

    private function icioBonus(MunicipalProcedure $p, Installation $installation): array
    {
        $budget = $p->value('budget_amount');
        $grid = $p->value('grid_connected');
        $mandatory = $p->value('installation_mandatory');

        return [
            $this->item('deadline', 'Solicitud antes de finalizar la instalación', $installation->completed_date ? 'blocked' : 'ok',
                $installation->completed_date ? 'La instalación consta finalizada el '.$installation->completed_date->format('d/m/Y').'; la ordenanza exige solicitarla antes' : null, 'installation'),
            $this->item('grid_connected', 'Fotovoltaica conectada a la red de distribución', $grid === null ? 'missing' : ($grid ? 'ok' : 'blocked'),
                $grid === false ? 'La bonificación del artículo 8.1.b solo alcanza a instalaciones conectadas a la red' : null, 'procedure'),
            $this->item('voluntary', 'Instalación no obligatoria por normativa', $mandatory === null ? 'missing' : ($mandatory ? 'blocked' : 'ok'),
                $mandatory ? 'Una instalación obligatoria no puede bonificarse' : null, 'procedure'),
            $this->item('budget_amount', 'Presupuesto de la instalación bonificada', $budget !== null && (float) $budget > 0 ? 'ok' : 'missing', $budget, 'procedure'),
            $this->item('approval_body', 'Organismo que aprueba la instalación', filled($p->value('approval_body')) ? 'ok' : 'missing', $p->value('approval_body'), 'procedure'),
            $this->item('official_form', 'Solicitud general firmada por el dueño de la obra', 'manual', null, 'document'),
            $this->item('invoice', 'Factura detallada de la instalación', 'manual', null, 'document'),
            $this->item('not_mandatory_certificate', 'Certificado de instalación no obligatoria, suscrito por técnico competente', 'manual', null, 'document'),
            $this->item('approval_document', 'Documento justificativo de la aprobación por el organismo competente', 'manual', null, 'document'),
        ];
    }

    private function ibiBonus(MunicipalProcedure $p, Installation $installation, CarbonImmutable $today): array
    {
        $dwelling = $p->value('cadastral_use_dwelling');
        $cost = $p->value('installation_cost');
        $years = $this->ibiYears($p->value('installation_date'), $today);
        $shared = (bool) $p->value('shared_horizontal_property');

        $items = [
            $this->item('dwelling', 'Uso catastral principal: vivienda', $dwelling === null ? 'missing' : ($dwelling ? 'ok' : 'blocked'),
                $dwelling === false ? 'La bonificación solo alcanza a inmuebles de uso vivienda' : null, 'procedure'),
            $this->item('installation_date', 'Fecha de la instalación (CIE o puesta en funcionamiento)', $years === null ? 'missing' : ($years['years'] === [] ? 'blocked' : 'ok'),
                $years === null ? null : ($years['years'] === []
                    ? 'Fuera de plazo: los ejercicios bonificables eran '.$years['first'].'–'.$years['last']
                    : 'Ejercicios bonificables si se presenta hoy: '.implode(', ', $years['years'])), 'procedure'),
            ...($installation->cie_date && $p->value('installation_date') && $p->value('installation_date') !== $installation->cie_date->toDateString() ? [
                $this->item('cie_date', 'Fecha del CIE de la ficha', 'warning', 'La ficha indica '.$installation->cie_date->format('d/m/Y').' y el trámite usa otra fecha de instalación', 'installation'),
            ] : []),
            $this->item('installation_cost', 'Coste total de la instalación', $cost !== null && (float) $cost > 0 ? 'ok' : 'missing',
                $cost !== null ? 'Tope anual de la bonificación: '.number_format((float) $cost * 0.33, 2, ',', '.').' €' : null, 'procedure'),
            $this->item('commissioning_reference', 'Registro de la puesta en funcionamiento ante la Junta', filled($p->value('commissioning_reference')) ? 'ok' : 'missing',
                $p->value('commissioning_reference'), 'procedure'),
            $this->item('completed', 'Instalación finalizada', $installation->completed_date ? 'ok' : 'warning',
                $installation->completed_date ? null : 'La bonificación del IBI se solicita una vez puesta en funcionamiento', 'installation'),
        ];
        if ($shared) {
            $items[] = $this->item('cau_cups', 'CAU y CUPS del acuerdo de reparto', filled($p->value('cau')) && filled($p->value('cups')) ? 'ok' : 'missing',
                trim(($p->value('cau') ?? '').' '.($p->value('cups') ?? '')) ?: null, 'procedure');
            $items[] = $this->item('sharing_agreement', 'Acuerdo de reparto firmado y relación de viviendas', 'manual', null, 'document');
        }

        return array_merge($items, [
            $this->item('official_form', 'Modelo 339 firmado', 'manual', null, 'document'),
            $this->item('invoice', 'Factura detallada de la instalación', 'manual', null, 'document'),
            $this->item('payment_proof', 'Justificante de pago de la instalación', 'manual', null, 'document'),
            $this->item('commissioning_request', 'Solicitud de puesta en funcionamiento presentada ante la Junta', 'manual', null, 'document'),
            $this->item('cie', 'Certificado de Instalación Eléctrica (CIE) y memoria técnica', 'manual', null, 'document'),
            $this->item('direct_debit', 'Domiciliación de los tributos periódicos', 'manual', 'El IBAN se rellena directamente en el modelo 339; la app no lo guarda', 'document'),
            $this->item('up_to_date', 'Titular al corriente de pago con el Ayuntamiento', 'manual', null, 'document'),
        ]);
    }

    private function item(string $key, string $label, string $status, mixed $detail, string $source): array
    {
        return ['key' => $key, 'label' => $label, 'status' => $status, 'detail' => $detail === null ? null : (string) $detail, 'source' => $source];
    }
}
