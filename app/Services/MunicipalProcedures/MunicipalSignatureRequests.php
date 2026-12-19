<?php

namespace App\Services\MunicipalProcedures;

use App\Mail\MunicipalSignatureRequestMail;
use App\Models\MunicipalProcedure;
use App\Models\MunicipalSignatureRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Enlaces para que el titular descargue los impresos rellenos y devuelva la
 * versión firmada. La app no firma: el titular firma a mano o con su
 * certificado y sube el PDF, que se adjunta al trámite como documento firmado.
 */
class MunicipalSignatureRequests
{
    public const EXPIRES_DAYS = 14;

    /** Estados del trámite en los que todavía hace falta recoger firmas. */
    public const PROCEDURE_STATUSES = ['draft', 'ready', 'requirement'];

    public function __construct(
        private readonly MunicipalOfficialForm $forms,
        private readonly MunicipalProcedureAttachments $attachments,
    ) {}

    /**
     * Impresos que la app puede rellenar para que los firme el titular.
     *
     * @return array<string, string>
     */
    public function documents(MunicipalProcedure $procedure): array
    {
        if (! in_array($procedure->status, self::PROCEDURE_STATUSES, true)) {
            return [];
        }
        $kinds = $this->attachments->kinds($procedure);

        return array_filter([
            'official_form' => $this->forms->available($procedure->municipality, $procedure->type) ? ($kinds['official_form'] ?? null) : null,
            'representation' => $this->forms->representationAvailable($procedure) ? ($kinds['representation'] ?? null) : null,
        ]);
    }

    /**
     * Crea el enlace y, si se pide, lo envía por correo. El enlace en claro solo
     * se devuelve aquí: en la base de datos se guarda su huella.
     *
     * @return array{request: MunicipalSignatureRequest, url: string}
     */
    public function create(MunicipalProcedure $procedure, string $channel, ?string $email, User $user): array
    {
        $documents = $this->documents($procedure);
        if ($documents === []) {
            throw ValidationException::withMessages(['channel' => 'Este trámite no tiene impresos que la app pueda preparar para firmar.']);
        }
        if ($channel === 'email' && ! app()->runningUnitTests() && in_array(config('mail.default'), ['log', 'array'], true)) {
            throw ValidationException::withMessages(['recipient_email' => 'No hay un servidor de correo configurado. Usa «Copiar enlace» y envíalo por otro medio.']);
        }
        $token = Str::random(64);
        $url = route('municipal-signatures.show', $token);

        $request = DB::transaction(function () use ($procedure, $channel, $email, $user, $documents, $token): MunicipalSignatureRequest {
            $locked = MunicipalProcedure::whereKey($procedure->id)->lockForUpdate()->firstOrFail();
            $locked->signatureRequests()->whereIn('status', MunicipalSignatureRequest::OPEN)->update(['status' => 'superseded']);
            $request = $locked->signatureRequests()->create([
                'sent_by' => $user->id,
                'channel' => $channel,
                'recipient_email' => $channel === 'email' ? $email : null,
                'token_hash' => hash('sha256', $token),
                'documents' => array_keys($documents),
                'status' => 'pending',
                'expires_at' => now()->addDays(self::EXPIRES_DAYS),
            ]);
            $this->event($locked, $user, 'signature_requested', ($channel === 'email' ? 'Enviado a '.$email : 'Enlace para compartir').' · '.implode(', ', $documents));

            return $request;
        });

        if ($channel === 'link') {
            return ['request' => $request, 'url' => $url];
        }

        try {
            Mail::to($email)->send(new MunicipalSignatureRequestMail($procedure->loadMissing('installation.customer'), array_values($documents), $url, $request->expires_at->format('d/m/Y')));
            $request->update(['status' => 'sent', 'sent_at' => now()]);
        } catch (Throwable $exception) {
            report($exception);
            $request->update(['status' => 'failed', 'failure_reason' => Str::limit($exception->getMessage(), 1000)]);

            throw ValidationException::withMessages(['recipient_email' => 'No se ha podido enviar el correo. Revisa la configuración del correo o usa «Copiar enlace».']);
        }

        return ['request' => $request, 'url' => $url];
    }

    public function revoke(MunicipalSignatureRequest $request, User $user): void
    {
        if (! in_array($request->status, MunicipalSignatureRequest::OPEN, true)) {
            throw ValidationException::withMessages(['signature' => 'Este enlace ya no está activo.']);
        }
        $request->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $user->id]);
        $this->event($request->procedure, $user, 'signature_revoked', $request->recipient_email ? 'Enlace enviado a '.$request->recipient_email : 'Enlace para compartir');
    }

    /** Enlace activo, o error 410 si caducó, se anuló o ya se completó. */
    public function resolve(string $token): MunicipalSignatureRequest
    {
        $request = MunicipalSignatureRequest::with('procedure.installation.customer', 'procedure.attachments')
            ->where('token_hash', hash('sha256', $token))
            ->firstOrFail();
        abort_unless($request->isOpen() || $request->status === 'completed', 410, 'Este enlace ha caducado o ya no está activo. Pide uno nuevo a quien te lo envió.');
        abort_unless(in_array($request->procedure->status, self::PROCEDURE_STATUSES, true) || $request->status === 'completed', 410, 'Este trámite ya no necesita documentos firmados.');

        return $request;
    }

    public function markViewed(MunicipalSignatureRequest $request): void
    {
        if (! $request->first_viewed_at) {
            $request->update(['first_viewed_at' => now(), 'status' => $request->isOpen() ? 'viewed' : $request->status]);
        }
    }

    /** @return list<string> Documentos del enlace que el titular aún no ha devuelto firmados. */
    public function pending(MunicipalSignatureRequest $request): array
    {
        $uploaded = $request->attachments()->pluck('kind')->all();

        return array_values(array_diff($request->documents, $uploaded));
    }

    public function upload(MunicipalSignatureRequest $request, string $kind, UploadedFile $file): void
    {
        DB::transaction(function () use ($request, $kind, $file): void {
            $locked = MunicipalSignatureRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen() || ! in_array($kind, $this->pending($locked), true)) {
                throw ValidationException::withMessages(['file' => 'Este documento ya se ha recibido o el enlace ya no está activo.']);
            }
            $this->attachments->store($locked->procedure, $file, $kind, null, $locked);
            if ($this->pending($locked) === []) {
                $locked->update(['status' => 'completed', 'completed_at' => now()]);
                $this->event($locked->procedure, null, 'signature_completed', 'El titular ha devuelto todos los documentos firmados');
            }
        });
    }

    private function event(MunicipalProcedure $procedure, ?User $user, string $type, string $note): void
    {
        $procedure->events()->create([
            'actor_id' => $user?->id,
            'type' => $type,
            'from_status' => $procedure->status,
            'to_status' => $procedure->status,
            'note' => $note,
            'occurred_at' => now(),
        ]);
    }
}
