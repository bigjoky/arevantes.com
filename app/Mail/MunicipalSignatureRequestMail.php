<?php

namespace App\Mail;

use App\Models\MunicipalProcedure;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MunicipalSignatureRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param list<string> $documents */
    public function __construct(public MunicipalProcedure $procedure, public array $documents, public string $url, public string $expires) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Documentos para firmar: '.$this->label().' - '.config('app.name'));
    }

    public function content(): Content
    {
        $customer = $this->procedure->installation->customer;

        return new Content(view: 'mail.municipal-signature-request', with: [
            'company' => config('app.name'),
            'customer' => $customer ? trim($customer->company_name ?: trim($customer->first_name.' '.$customer->last_name)) : null,
            'label' => $this->label(),
            'documents' => $this->documents,
            'url' => $this->url,
            'expires' => $this->expires,
        ]);
    }

    private function label(): string
    {
        return app(MunicipalityCatalog::class)->procedure($this->procedure->municipality, $this->procedure->type)['label'] ?? 'Trámite municipal';
    }
}
