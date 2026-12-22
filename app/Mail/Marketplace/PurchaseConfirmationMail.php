<?php

namespace App\Mail\Marketplace;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Un solo correo por compra, con todos los servicios.
 */
class PurchaseConfirmationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @param  Collection<int, \App\Models\OrgSale>  $sales */
    public function __construct(
        public Collection $sales,
        public string $customerName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '¡Gracias por tu compra en Ya Estoy Listo!');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.marketplace.purchase-confirmation',
            with: ['ordersUrl' => rtrim(config('app.marketplace_url'), '/').'/portal/orders'],
        );
    }
}
