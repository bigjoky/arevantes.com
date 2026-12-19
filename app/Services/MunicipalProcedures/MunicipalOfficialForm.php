<?php

namespace App\Services\MunicipalProcedures;

use App\Models\CompanyProfile;
use App\Models\MunicipalProcedure;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
use App\Support\Pdf\AcroFormFiller;

/**
 * Rellena el impreso oficial del ayuntamiento con los datos del trámite.
 *
 * Quedan en blanco a propósito: el teléfono y el correo (rellenarlos equivale a
 * una autorización expresa del firmante), los datos bancarios, el lugar, la
 * fecha y la firma.
 */
class MunicipalOfficialForm
{
    private const FORMS = [
        'malaga' => [
            MunicipalityCatalog::ICIO_BONUS => ['file' => 'malaga/solicitud-general-v18.pdf', 'name' => 'solicitud-general'],
            MunicipalityCatalog::IBI_BONUS => ['file' => 'malaga/modelo-339-v13.pdf', 'name' => 'modelo-339'],
        ],
    ];

    /** Modelos oficiales para que el titular otorgue la representación a la empresa. */
    private const REPRESENTATION = [
        'malaga' => [
            MunicipalityCatalog::WORKS_DECLARATION => ['file' => 'malaga/representacion-gmu-010.pdf', 'name' => 'representacion-urbanismo'],
            MunicipalityCatalog::ICIO_BONUS => ['file' => 'malaga/representacion-500-v15.pdf', 'name' => 'representacion-gestion-tributaria'],
            MunicipalityCatalog::IBI_BONUS => ['file' => 'malaga/representacion-500-v15.pdf', 'name' => 'representacion-gestion-tributaria'],
        ],
    ];

    public function available(string $municipality, string $type): bool
    {
        return isset(self::FORMS[$municipality][$type]);
    }

    public function render(MunicipalProcedure $procedure): string
    {
        $form = self::FORMS[$procedure->municipality][$procedure->type];
        $procedure->loadMissing(['installation.customer', 'attachments']);

        return (new AcroFormFiller(resource_path('forms/'.$form['file'])))->fill(
            $procedure->type === MunicipalityCatalog::IBI_BONUS ? $this->ibi($procedure) : $this->icio($procedure),
        );
    }

    public function filename(MunicipalProcedure $procedure): string
    {
        return $this->name(self::FORMS, $procedure);
    }

    /** Solo tiene sentido cuando el trámite indica que presenta la empresa. */
    public function representationAvailable(MunicipalProcedure $procedure): bool
    {
        return isset(self::REPRESENTATION[$procedure->municipality][$procedure->type]) && $procedure->value('filed_by_representative') === true;
    }

    public function renderRepresentation(MunicipalProcedure $procedure): string
    {
        $procedure->loadMissing('installation.customer');

        return (new AcroFormFiller(resource_path('forms/'.self::REPRESENTATION[$procedure->municipality][$procedure->type]['file'])))->fill(
            $procedure->type === MunicipalityCatalog::WORKS_DECLARATION ? $this->planningRepresentation($procedure) : $this->taxRepresentation($procedure),
        );
    }

    public function representationFilename(MunicipalProcedure $procedure): string
    {
        return $this->name(self::REPRESENTATION, $procedure);
    }

    /** @param array<string, array<string, array{file: string, name: string}>> $forms */
    private function name(array $forms, MunicipalProcedure $procedure): string
    {
        $reference = $procedure->installation->project_reference ?: 'instalacion-'.$procedure->installation_id;

        return str($forms[$procedure->municipality][$procedure->type]['name'].'-'.$reference)->slug().'.pdf';
    }

    /**
     * Mod. 010 de la Gerencia de Urbanismo. Si el titular es una empresa, quien
     * la representa legalmente no consta en la ficha y se deja en blanco.
     *
     * @return array<string, string|null>
     */
    private function planningRepresentation(MunicipalProcedure $procedure): array
    {
        $applicant = $this->applicant($procedure);
        $representative = $this->representative($procedure);

        return [
            'TITULAR' => trim($applicant['name'].' '.$applicant['surname']),
            'DNI o CIF' => $applicant['tax_id'],
            'PERSONA AUTORIZADA' => $representative['surname'],
            'DNI o CIF AUTORIZADO' => $representative['tax_id'],
        ];
    }

    /** Mod. 500 de Gestión Tributaria. @return array<string, string|null> */
    private function taxRepresentation(MunicipalProcedure $procedure): array
    {
        $applicant = $this->applicant($procedure);
        $representative = $this->representative($procedure);
        $site = $procedure->installation->siteSnapshot();

        return [
            'DNI' => $applicant['tax_id'],
            'APELLIDOS' => $applicant['surname'],
            'NOMBRE' => $applicant['name'],
            'NOMBRE VIA' => $applicant['address'],
            'MUNICIPIO' => $applicant['city'],
            'PROVINCIA' => $applicant['province'],
            'COD POSTAL' => $applicant['postal_code'],
            'DNI R' => $representative['tax_id'],
            'APELLIDO R' => $representative['surname'],
            'NOMBRE VIA R' => $representative['address'],
            'MUNICIPIO R' => $representative['city'],
            'PROVINCIA R' => $representative['province'],
            'COD POSTAL R' => $representative['postal_code'],
            'CONCEPTO' => ($procedure->type === MunicipalityCatalog::IBI_BONUS ? 'Bonificación del IBI' : 'Bonificación del ICIO').' por energía solar'
                .($site['cadastral_reference'] ? ', ref. catastral '.$site['cadastral_reference'] : ''),
        ];
    }

    /** @return array<string, string|bool|null> */
    private function ibi(MunicipalProcedure $procedure): array
    {
        $applicant = $this->applicant($procedure);
        $representative = $this->representative($procedure);
        $attached = $procedure->attachments->pluck('kind');
        $has = fn (string ...$kinds) => collect($kinds)->diff($attached)->isEmpty();

        return [
            'DNI' => $applicant['tax_id'],
            'APELLIDOS' => $applicant['surname'],
            'NOMBRE' => $applicant['name'],
            'NOMBREVIA' => $applicant['address'],
            'MUNICIPIO' => $applicant['city'],
            'PROVINCIA' => $applicant['province'],
            'CP' => $applicant['postal_code'],
            'DNIR' => $representative['tax_id'],
            'APELLIDOSR' => $representative['surname'],
            'NOMBREVIAR' => $representative['address'],
            'MUNICIPIOR' => $representative['city'],
            'PROVINCIAR' => $representative['province'],
            'CPR' => $representative['postal_code'],
            'NUMRECUTM' => $procedure->installation->cadastral_reference ?: $procedure->installation->siteSnapshot()['address'],
            // Solo se marca la documentación que está adjunta al trámite.
            'SELEC1' => $has('invoice', 'payment_proof'),
            'SELEC2' => $has('commissioning_request', 'cie'),
            'SELEC6' => $has('sharing_agreement'),
        ];
    }

    /** @return array<string, string|bool|null> */
    private function icio(MunicipalProcedure $procedure): array
    {
        $applicant = $this->applicant($procedure);
        $representative = $this->representative($procedure);

        return [
            'DNI' => $applicant['tax_id'],
            'APELLIDOS' => $applicant['surname'],
            'NOMBRE' => $applicant['name'],
            'NOMBRE VIA' => $applicant['address'],
            'MUNICIPIO' => $applicant['city'],
            'PROVINCIA' => $applicant['province'],
            'COD POSTAL' => $applicant['postal_code'],
            'DNI R' => $representative['tax_id'],
            'APELLIDOS R' => $representative['surname'],
            'NOMBRE VIA R' => $representative['address'],
            'MUNICIPIO R' => $representative['city'],
            'PROVINCIA R' => $representative['province'],
            'COD POSTAL R' => $representative['postal_code'],
            'EXPONE' => $this->icioStatement($procedure),
            'SOLICITA' => 'Que se conceda la bonificación del 95 % de la cuota del Impuesto sobre Construcciones, Instalaciones y Obras prevista en el artículo 8.1.b de la Ordenanza Fiscal n.º 4 para la instalación fotovoltaica descrita.',
        ];
    }

    /** Solo afirma lo que consta en la ficha o en los datos del trámite. */
    private function icioStatement(MunicipalProcedure $procedure): string
    {
        $installation = $procedure->installation;
        $site = $installation->siteSnapshot();
        $power = $installation->system_power_kw ? rtrim(rtrim(number_format((float) $installation->system_power_kw, 2, ',', '.'), '0'), ',').' kW' : null;
        $budget = $procedure->value('budget_amount');
        $documents = $procedure->attachments
            ->whereIn('kind', ['invoice', 'not_mandatory_certificate', 'approval_document', 'representation'])
            ->pluck('kind')->unique()
            ->map(fn (string $kind) => [
                'invoice' => 'factura detallada', 'not_mandatory_certificate' => 'certificado de instalación no obligatoria',
                'approval_document' => 'justificante de la aprobación por el organismo competente', 'representation' => 'acreditación de la representación',
            ][$kind]);

        return collect([
            'Que '.($procedure->value('filed_by_representative') === true ? 'el solicitante ' : '').'es dueño de la obra de instalación fotovoltaica'.($power ? ' de '.$power : '').($site['address'] ? ' situada en '.$site['address'] : '').'.',
            $site['cadastral_reference'] ? 'Referencia catastral: '.$site['cadastral_reference'].'.' : null,
            $budget !== null ? 'Presupuesto de la instalación (sin IVA): '.number_format((float) $budget, 2, ',', '.').' €.' : null,
            $procedure->value('grid_connected') === true ? 'La instalación está conectada a la red de distribución eléctrica.' : null,
            $procedure->value('installation_mandatory') === false ? 'La instalación no es obligatoria conforme a la normativa específica en la materia.' : null,
            filled($procedure->value('approval_body')) ? 'Organismo competente que aprueba la instalación: '.$procedure->value('approval_body').'.' : null,
            $documents->isNotEmpty() ? 'Se acompaña: '.$documents->join(', ', ' y ').'.' : null,
        ])->filter()->join("\n");
    }

    /** @return array<string, string|null> */
    private function applicant(MunicipalProcedure $procedure): array
    {
        $customer = $procedure->installation->customer;

        return [
            'tax_id' => $customer?->tax_id ?: $customer?->document_number,
            'surname' => $customer?->company_name ?: $customer?->last_name,
            'name' => $customer?->company_name ? null : $customer?->first_name,
            'address' => collect([$customer?->address_line_1, $customer?->address_line_2])->filter()->join(', ') ?: null,
            'city' => $customer?->city,
            'province' => $customer?->province_state,
            'postal_code' => $customer?->postal_code,
        ];
    }

    /** La empresa solo figura si el trámite indica que presenta como representante. @return array<string, string|null> */
    private function representative(MunicipalProcedure $procedure): array
    {
        $company = $procedure->value('filed_by_representative') === true
            ? (CompanyProfile::first()?->toArray() ?? config('company')) : [];

        return [
            'tax_id' => $company['tax_id'] ?? null,
            'surname' => $company['legal_name'] ?? null,
            'address' => $company['address'] ?? null,
            'city' => $company['city'] ?? null,
            'province' => $company['province'] ?? null,
            'postal_code' => $company['postal_code'] ?? null,
        ];
    }
}
