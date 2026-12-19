<?php

namespace App\Services\MunicipalProcedures;

use App\Models\CompanyProfile;
use App\Models\MunicipalProcedure;
use App\Support\CompanyBrand;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Expediente preparatorio de un trámite: datos para el impreso oficial,
 * memoria técnica descriptiva (obra e IBI) e índice de documentación.
 * No sustituye al formulario oficial de la sede electrónica.
 */
class MunicipalProcedurePdf
{
    public function __construct(
        private readonly MunicipalityCatalog $catalog,
        private readonly MunicipalProcedureChecklist $checklist,
        private readonly MunicipalProcedureSavings $savings,
    ) {}

    public function render(MunicipalProcedure $procedure): string
    {
        $procedure->loadMissing(['installation.customer', 'installation.assets.product:id,name']);
        $installation = $procedure->installation;
        $profile = CompanyProfile::first();
        $company = $profile?->toArray() ?? config('company');
        $company['logo_data'] = app(CompanyBrand::class)->dataUri($profile);
        $today = CarbonImmutable::today();

        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('pdf.municipal-procedure', [
            'procedure' => $procedure,
            'installation' => $installation,
            'customer' => $installation->customer,
            'company' => $company,
            'municipality' => $this->catalog->municipality($procedure->municipality),
            'definition' => $this->catalog->procedure($procedure->municipality, $procedure->type),
            'checklist' => $this->checklist->for($procedure, $today),
            'ibiYears' => $procedure->type === MunicipalityCatalog::IBI_BONUS
                ? $this->checklist->ibiYears($procedure->value('installation_date'), $today) : null,
            'equipment' => $installation->assets
                ->groupBy(fn ($asset) => $asset->product?->name ?: $asset->name)
                ->map->count()
                ->filter(fn ($count, $name) => filled($name)),
            'savings' => $this->savings->for($procedure, $today),
            'withReport' => $procedure->type !== MunicipalityCatalog::ICIO_BONUS,
            'generatedAt' => now(),
        ])->render());
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    public function filename(MunicipalProcedure $procedure): string
    {
        $reference = $procedure->installation->project_reference ?: 'instalacion-'.$procedure->installation_id;

        return str($procedure->municipality.'-'.$procedure->type.'-'.$reference)->slug().'.pdf';
    }
}
