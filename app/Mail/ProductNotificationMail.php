<?php

namespace App\Mail;

use App\Data\ProductSnapshot;
use App\Enums\ProductOperation;
use DateTimeInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "Product created / updated" email. It is sent by the queued
 * SendProductNotification job, not directly from a controller.
 */
class ProductNotificationMail extends Mailable
{
    public function __construct(
        public ProductSnapshot $product,
        public ProductOperation $operation,
        public DateTimeInterface $occurredAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Product {$this->operation->value}: {$this->product->name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.product-notification',
            text: 'emails.product-notification-text',
        );
    }
}
