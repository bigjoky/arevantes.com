<?php

namespace App\Services\MunicipalProcedures;

use App\Models\MunicipalProcedure;
use App\Models\MunicipalProcedureAttachment;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Mime\MimeTypes;
use ZipArchive;

/**
 * Carpeta comprimida con lo necesario para presentar el trámite, en el orden de
 * la comprobación. Un impreso firmado y adjunto sustituye al que rellena la app.
 * «LEEME.txt» dice qué está sin firmar y qué falta; nunca se omite en silencio.
 */
class MunicipalProcedurePackage
{
    private const STATUS_LABELS = ['missing' => 'FALTA EL DATO', 'blocked' => 'IMPIDE EL TRÁMITE', 'manual' => 'FALTA EL DOCUMENTO'];

    public function __construct(
        private readonly MunicipalityCatalog $catalog,
        private readonly MunicipalProcedureChecklist $checklist,
        private readonly MunicipalProcedureAttachments $attachments,
        private readonly MunicipalOfficialForm $forms,
        private readonly MunicipalProcedurePdf $pdf,
    ) {}

    /** @return string Ruta de un archivo temporal que debe borrar quien lo recibe. */
    public function build(MunicipalProcedure $procedure): string
    {
        $procedure->loadMissing(['installation.customer', 'attachments']);
        $path = tempnam(sys_get_temp_dir(), 'tramite');
        $zip = new ZipArchive;
        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create the procedure package.');
        }
        $temporary = [];
        $included = [];
        $unsigned = [];
        $number = 0;

        try {
            $name = function (string $label, string $extension) use (&$number): string {
                return sprintf('%02d-%s.%s', ++$number, str($label)->slug()->limit(70, '')->trim('-'), $extension);
            };
            $add = function (string $entry, MunicipalProcedureAttachment $attachment) use ($zip, &$temporary, &$included): void {
                $temporary[] = $file = $this->copy($attachment);
                $zip->addFile($file, $entry);
                $included[] = $entry.' ('.$attachment->original_name.')';
            };
            $generate = function (string $label, string $content) use ($zip, $name, &$included, &$unsigned): void {
                $entry = $name($label.' sin firmar', 'pdf');
                $zip->addFromString($entry, $content);
                $included[] = $entry;
                $unsigned[] = $entry;
            };

            $labels = $this->checklist->documentKinds($procedure);
            $required = collect($labels)->keys()->sortBy(fn (string $kind) => ['official_form' => 0, 'representation' => 1][$kind] ?? 2);
            foreach ($required as $kind) {
                $files = $procedure->attachments->where('kind', $kind);
                foreach ($files as $attachment) {
                    $add($name($labels[$kind], $this->extension($attachment)), $attachment);
                }
                if ($files->isNotEmpty()) {
                    continue;
                }
                if ($kind === 'official_form' && $this->forms->available($procedure->municipality, $procedure->type)) {
                    $generate(pathinfo($this->forms->filename($procedure), PATHINFO_FILENAME), $this->forms->render($procedure));
                } elseif ($kind === 'representation' && $this->forms->representationAvailable($procedure)) {
                    $generate(pathinfo($this->forms->representationFilename($procedure), PATHINFO_FILENAME), $this->forms->renderRepresentation($procedure));
                }
            }

            $extra = $this->attachments->kinds($procedure);
            $position = 0;
            foreach ($procedure->attachments->whereNotIn('kind', array_keys($labels)) as $attachment) {
                $add(sprintf('otros/%02d-%s.%s', ++$position, str($extra[$attachment->kind] ?? $attachment->kind)->slug(), $this->extension($attachment)), $attachment);
            }
            $zip->addFromString('uso-interno/expediente-preparatorio.pdf', $this->pdf->render($procedure));
            $zip->addFromString('LEEME.txt', $this->readme($procedure, $included, $unsigned));
            if (! $zip->close()) {
                throw new RuntimeException('Cannot write the procedure package.');
            }
        } catch (\Throwable $exception) {
            @unlink($path);

            throw $exception;
        } finally {
            array_map(unlink(...), $temporary);
        }

        return $path;
    }

    public function filename(MunicipalProcedure $procedure): string
    {
        return pathinfo($this->pdf->filename($procedure), PATHINFO_FILENAME).'.zip';
    }

    private function copy(MunicipalProcedureAttachment $attachment): string
    {
        $stream = Storage::disk(config('filesystems.private'))->readStream($attachment->path);
        if (! $stream) {
            throw new MissingProcedureDocument($attachment->original_name);
        }
        $file = tempnam(sys_get_temp_dir(), 'adjunto');
        file_put_contents($file, $stream);
        fclose($stream);

        return $file;
    }

    private function extension(MunicipalProcedureAttachment $attachment): string
    {
        return MimeTypes::getDefault()->getExtensions($attachment->mime_type)[0] ?? 'bin';
    }

    /**
     * @param  list<string>  $included
     * @param  list<string>  $unsigned
     */
    private function readme(MunicipalProcedure $procedure, array $included, array $unsigned): string
    {
        $definition = $this->catalog->procedure($procedure->municipality, $procedure->type);
        $pending = collect($this->checklist->for($procedure))
            ->filter(fn (array $item) => isset(self::STATUS_LABELS[$item['status']]))
            ->map(fn (array $item) => '- '.self::STATUS_LABELS[$item['status']].': '.$item['label'].($item['detail'] ? ' ('.$item['detail'].')' : ''));
        $list = fn (array $items) => $items === [] ? ['- Ninguno'] : array_map(fn (string $item) => '- '.$item, $items);

        return implode("\r\n", [
            $definition['label'].' · '.$this->catalog->municipality($procedure->municipality)['name'],
            'Generado el '.CarbonImmutable::now()->format('d/m/Y H:i').'. Este archivo es interno: no hay que presentarlo.',
            '', 'CÓMO SE PRESENTA', $definition['submission'], 'Plazo: '.$definition['timing'],
            '', 'DOCUMENTOS INCLUIDOS', ...$list($included),
            '', 'PENDIENTES DE REVISAR, COMPLETAR Y FIRMAR', ...$list($unsigned),
            '', 'PENDIENTE SEGÚN LA COMPROBACIÓN', ...($pending->isEmpty() ? ['- Nada'] : $pending->values()->all()), '',
        ]);
    }
}
