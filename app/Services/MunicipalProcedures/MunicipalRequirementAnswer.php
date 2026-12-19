<?php

namespace App\Services\MunicipalProcedures;

use App\Models\CompanyProfile;
use App\Models\MunicipalProcedure;
use App\Models\MunicipalProcedureAttachment;
use App\Models\MunicipalProcedureEvent;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;

/**
 * Escrito para contestar un requerimiento. Relaciona solo los documentos
 * adjuntados al trámite después de registrar el requerimiento; lugar, fecha y
 * firma quedan en blanco para quien lo firma.
 */
class MunicipalRequirementAnswer
{
    /** Documentos del expediente que no forman parte de lo que se aporta. */
    private const NOT_PROVIDED = ['requirement', 'registry_receipt', 'resolution'];

    public function __construct(
        private readonly MunicipalityCatalog $catalog,
        private readonly MunicipalProcedureAttachments $attachments,
    ) {}

    public function available(MunicipalProcedure $procedure): bool
    {
        return $procedure->status === 'requirement' && $this->requirementEvent($procedure) !== null;
    }

    /** @return array{content: ?string, registered_at: ?string, documents: list<array{kind: string, name: string}>} */
    public function summary(MunicipalProcedure $procedure): array
    {
        $event = $this->requirementEvent($procedure);
        $kinds = $this->attachments->kinds($procedure);

        return [
            'content' => $event?->note,
            'registered_at' => $event?->occurred_at?->toIso8601String(),
            'documents' => $this->provided($procedure, $event)
                ->map(fn (MunicipalProcedureAttachment $attachment) => ['kind' => $kinds[$attachment->kind] ?? $attachment->kind, 'name' => $attachment->original_name])
                ->values()->all(),
        ];
    }

    public function render(MunicipalProcedure $procedure): string
    {
        $procedure->loadMissing(['installation.customer', 'attachments']);
        $profile = CompanyProfile::first();

        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('pdf.municipal-requirement-answer', [
            'procedure' => $procedure,
            'installation' => $procedure->installation,
            'customer' => $procedure->installation->customer,
            'company' => $profile?->toArray() ?? config('company'),
            'municipality' => $this->catalog->municipality($procedure->municipality),
            'definition' => $this->catalog->procedure($procedure->municipality, $procedure->type),
            'summary' => $this->summary($procedure),
        ])->render());
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    public function filename(MunicipalProcedure $procedure): string
    {
        $reference = $procedure->installation->project_reference ?: 'instalacion-'.$procedure->installation_id;

        return str('contestacion-requerimiento-'.$procedure->type.'-'.$reference)->slug().'.pdf';
    }

    private function requirementEvent(MunicipalProcedure $procedure): ?MunicipalProcedureEvent
    {
        return $procedure->events()->where('type', 'requirement')->first();
    }

    /** @return Collection<int, MunicipalProcedureAttachment> */
    private function provided(MunicipalProcedure $procedure, ?MunicipalProcedureEvent $event): Collection
    {
        if (! $event) {
            return collect();
        }

        return $procedure->attachments()
            ->where('created_at', '>=', $event->occurred_at)
            ->whereNotIn('kind', self::NOT_PROVIDED)
            ->get();
    }
}
