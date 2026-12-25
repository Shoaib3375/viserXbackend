<?php

namespace App\Jobs;

use App\Data\ProductSnapshot;
use App\Enums\ProductOperation;
use App\Mail\ProductNotificationMail;
use App\Models\Product;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Emails the configured recipient that a product was created or updated.
 *
 * The HTTP request only queues this job; a queue worker (php artisan queue:work)
 * picks it up and sends the email, so mail delivery never slows down the API.
 */
class SendProductNotification implements ShouldQueue
{
    use Queueable;

    /**
     * Attempts before the job is moved to the failed_jobs table.
     */
    public int $tries = 3;

    /**
     * Seconds to wait before each retry, e.g. while the SMTP server is unreachable.
     *
     * @var list<int>
     */
    public array $backoff = [10, 60];

    /**
     * The product as it was when the change happened (see ProductSnapshot).
     */
    public ProductSnapshot $product;

    public function __construct(
        Product $product,
        public ProductOperation $operation,
        public DateTimeInterface $occurredAt,
    ) {
        $this->product = ProductSnapshot::fromProduct($product);

        // Push the job only after the surrounding database transaction commits, so no
        // email is sent for a change that was rolled back.
        $this->afterCommit();
    }

    public function handle(): void
    {
        Mail::to(config('mail.product_notifications.recipient'))
            ->send(new ProductNotificationMail($this->product, $this->operation, $this->occurredAt));
    }
}
