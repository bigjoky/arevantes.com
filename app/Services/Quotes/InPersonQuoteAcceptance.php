<?php

namespace App\Services\Quotes;

use App\Models\CustomerDocumentAcceptance;
use App\Models\CustomerPortalEvent;
use App\Models\Quote;
use App\Models\User;
use App\Services\Documents\DocumentFingerprint;
use App\Services\Mobile\QuotePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Aceptación firmada por el cliente delante del comercial (app). Combina la del portal
 * (versión y huella que vio el cliente) y la de papel (firmante y justificante archivado).
 */
class InPersonQuoteAcceptance
{
    public const CHANNEL = 'in_person';

    public function __construct(private DocumentFingerprint $fingerprints, private QuoteStatusWorkflow $workflow) {}

    /**
     * @param  array{expected_version: string, expected_hash: string, signed_by_name: string, signed_by_tax_id?: ?string, accepted_at: string, latitude?: ?float, longitude?: ?float}  $data
     */
    public function accept(Quote $quote, array $data, UploadedFile $signature, User $user, Request $request): Quote
    {
        $path = null;
        try {
            DB::transaction(function () use ($quote, $data, $signature, $user, $request, &$path): void {
                $locked = Quote::with(['lines', 'customer'])->lockForUpdate()->findOrFail($quote->id);
                $fingerprint = $this->fingerprints->for($locked);
                if ($locked->status === 'accepted') {
                    // Reintento de la misma aceptación: no se duplica ni se sobrescribe el justificante.
                    $same = $locked->statusHistory()->where('to_status', 'accepted')->where('channel', self::CHANNEL)->exists()
                        && CustomerDocumentAcceptance::where('document_type', 'quote')->where('document_id', $locked->id)
                            ->where('document_version', $data['expected_version'])->exists();
                    abort_unless($same, 409, 'La aceptación ya está registrada por otro canal. No se sobrescribe.');

                    return;
                }
                if ($blocker = QuotePresenter::acceptanceBlocker($locked)) {
                    throw ValidationException::withMessages(['quote' => [$blocker]]);
                }
                abort_unless($locked->customer, 422, __('The quote has no customer.'));
                abort_unless(hash_equals($fingerprint['version'], $data['expected_version']) && hash_equals($fingerprint['hash'], $data['expected_hash']), 409, __('This document changed before it was accepted. Review the updated version and try again.'));

                $acceptedAt = Carbon::parse($data['accepted_at'])->setTimezone(config('app.timezone'));
                $path = $signature->storeAs('quote-in-person-acceptances/'.$locked->id, Str::uuid().'.png', config('filesystems.private'));
                if (! $path) {
                    throw new \RuntimeException('No se pudo archivar la firma.');
                }

                CustomerDocumentAcceptance::firstOrCreate([
                    'person_id' => $locked->person_id,
                    'document_type' => 'quote',
                    'document_id' => $locked->id,
                    'document_version' => $fingerprint['version'],
                ], [
                    'document_hash' => $fingerprint['hash'],
                    'accepted_at' => $acceptedAt,
                    'ip_address' => $request->ip(),
                    'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
                ]);
                $this->workflow->apply($locked, 'accepted', $user, self::CHANNEL, __('Accepted and signed in person in the mobile app.'), $acceptedAt);
                $locked->update(['accepted_at' => $acceptedAt]);
                $locked->statusHistory()->where('to_status', 'accepted')->where('channel', self::CHANNEL)->latest('id')->firstOrFail()->update([
                    'changed_at' => $acceptedAt,
                    'signed_by_name' => $data['signed_by_name'],
                    'proof_path' => $path,
                    'proof_name' => 'firma-'.$locked->number.'.png',
                    'document_version' => $locked->version,
                ]);
                CustomerPortalEvent::record($locked->customer, 'document_accepted_in_person', null, $request, $locked, array_filter([
                    'number' => $locked->number,
                    'version' => $fingerprint['version'],
                    'signed_by_name' => $data['signed_by_name'],
                    'signed_by_tax_id' => $data['signed_by_tax_id'] ?? null,
                    'latitude' => $data['latitude'] ?? null,
                    'longitude' => $data['longitude'] ?? null,
                    'recorded_by' => $user->id,
                ], fn ($value) => $value !== null));
            });
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk(config('filesystems.private'))->delete($path);
            }
            throw $exception;
        }

        return $quote->fresh();
    }
}
