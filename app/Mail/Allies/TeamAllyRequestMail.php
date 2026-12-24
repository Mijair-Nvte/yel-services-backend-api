<?php

namespace App\Mail\Allies;

use App\Models\OrgAllyRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Para el equipo autorizado: sin datos del cliente, solo el enlace al dashboard. */
class TeamAllyRequestMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public OrgAllyRequest $request) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Nueva solicitud para {$this->request->ally_name}");
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.allies.team-notice',
            with: ['dashboardUrl' => rtrim(config('app.dashboard_url'), '/')."/dashboard/{$this->request->company->uid}/allies"],
        );
    }
}
