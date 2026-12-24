<?php

namespace App\Mail\Allies;

use App\Models\OrgAllyRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Para el aliado: los datos de contacto del cliente. */
class AllyRequestReceivedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public OrgAllyRequest $request) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Nueva solicitud: {$this->request->service_name}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.allies.request-received');
    }
}
