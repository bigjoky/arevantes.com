<?php

namespace App\Services\MunicipalProcedures;

use App\Models\MunicipalProcedure;
use App\Models\MunicipalProcedureAttachment;
use App\Models\MunicipalSignatureRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Documentos de un trámite municipal. Se guardan en el disco privado y cada
 * alta o retirada queda en el historial del trámite.
 */
class MunicipalProcedureAttachments
{
    /** Documentos que genera el propio expediente, además de los exigidos. */
    public const EXTRA_KINDS = [
        'registry_receipt' => 'Justificante de registro de entrada',
        'requirement' => 'Requerimiento del ayuntamiento',
        'requirement_answer' => 'Contestación al requerimiento',
        'resolution' => 'Resolución',
        'other' => 'Otro documento',
    ];

    public function __construct(private readonly MunicipalProcedureChecklist $checklist) {}

    /** @return array<string, string> */
    public function kinds(MunicipalProcedure $procedure): array
    {
        return $this->checklist->documentKinds($procedure) + self::EXTRA_KINDS;
    }

    /**
     * Sin usuario, el documento lo sube el titular desde su enlace de firma.
     */
    public function store(MunicipalProcedure $procedure, UploadedFile $file, string $kind, ?User $user, ?MunicipalSignatureRequest $signatureRequest = null): MunicipalProcedureAttachment
    {
        $this->ensureOpen($procedure);
        $hash = hash_file('sha256', $file->getRealPath());
        $disk = Storage::disk(config('filesystems.private'));
        $path = $file->store('municipal-procedures/'.$procedure->id, config('filesystems.private'));
        if (! $path) {
            throw ValidationException::withMessages(['file' => 'No se ha podido guardar el documento. Inténtalo de nuevo.']);
        }

        try {
            return DB::transaction(function () use ($procedure, $file, $kind, $user, $signatureRequest, $hash, $path): MunicipalProcedureAttachment {
                $locked = MunicipalProcedure::whereKey($procedure->id)->lockForUpdate()->firstOrFail();
                $this->ensureOpen($locked);
                if ($locked->attachments()->where('file_hash', $hash)->exists()) {
                    throw ValidationException::withMessages(['file' => 'Este documento ya está adjunto al trámite.']);
                }
                $attachment = $locked->attachments()->create([
                    'uploaded_by' => $user?->id,
                    'signature_request_id' => $signatureRequest?->id,
                    'kind' => $kind,
                    'original_name' => mb_substr($file->getClientOriginalName(), -255),
                    'path' => $path,
                    'mime_type' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'file_hash' => $hash,
                ]);
                $this->event($locked, $user, 'attached', $attachment);

                return $attachment;
            });
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }
    }

    public function delete(MunicipalProcedure $procedure, MunicipalProcedureAttachment $attachment, User $user): void
    {
        DB::transaction(function () use ($procedure, $attachment, $user): void {
            $locked = MunicipalProcedure::whereKey($procedure->id)->lockForUpdate()->firstOrFail();
            $this->ensureOpen($locked);
            $attachment->delete();
            $this->event($locked, $user, 'detached', $attachment);
        });
        Storage::disk(config('filesystems.private'))->delete($attachment->path);
    }

    private function ensureOpen(MunicipalProcedure $procedure): void
    {
        if ($procedure->status === 'archived') {
            throw ValidationException::withMessages(['file' => 'Un trámite archivado no admite cambios en sus documentos.']);
        }
    }

    private function event(MunicipalProcedure $procedure, ?User $user, string $type, MunicipalProcedureAttachment $attachment): void
    {
        $label = $this->kinds($procedure)[$attachment->kind] ?? $attachment->kind;
        $procedure->events()->create([
            'actor_id' => $user?->id,
            'type' => $attachment->signature_request_id && $type === 'attached' ? 'signed_uploaded' : $type,
            'from_status' => $procedure->status,
            'to_status' => $procedure->status,
            'note' => $label.': '.$attachment->original_name,
            'occurred_at' => now(),
        ]);
    }
}
