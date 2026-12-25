<?php

namespace Tests\Feature;

use App\Data\ProductSnapshot;
use App\Enums\ProductOperation;
use App\Jobs\SendProductNotification;
use App\Mail\ProductNotificationMail;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProductNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_product_queues_a_created_notification_instead_of_sending_mail(): void
    {
        Queue::fake();
        Mail::fake();
        $category = Category::factory()->create(['name' => 'Electronics']);

        $response = $this->postJson('/api/products', [
            'name' => 'Laptop',
            'price' => 85000,
            'category_id' => $category->id,
        ], $this->authHeaders())->assertCreated();

        Queue::assertPushed(SendProductNotification::class, 1);
        Queue::assertPushed(SendProductNotification::class, function (SendProductNotification $job) use ($response) {
            return $job->product->id === $response->json('data.id')
                && $job->product->name === 'Laptop'
                && $job->product->price === '85000.00'
                && $job->product->categoryName === 'Electronics'
                && $job->operation === ProductOperation::Created;
        });

        // The controller only queues the job; nothing is mailed during the request.
        Mail::assertNothingSent();
    }

    public function test_updating_a_product_with_put_or_patch_queues_an_updated_notification(): void
    {
        Queue::fake();
        $product = Product::factory()->create();
        $headers = $this->authHeaders();

        $this->putJson("/api/products/{$product->id}", [
            'name' => 'Renamed',
            'price' => '10.00',
            'category_id' => $product->category_id,
        ], $headers)->assertOk();

        $this->patchJson("/api/products/{$product->id}", ['price' => '12.00'], $headers)->assertOk();

        Queue::assertPushed(SendProductNotification::class, 2);
        Queue::assertPushed(
            SendProductNotification::class,
            fn (SendProductNotification $job) => $job->product->id === $product->id
                && $job->product->name === 'Renamed'
                && $job->product->price === '12.00'
                && $job->operation === ProductOperation::Updated,
        );
        Queue::assertNotPushed(
            SendProductNotification::class,
            fn (SendProductNotification $job) => $job->operation === ProductOperation::Created,
        );
    }

    public function test_rejected_requests_and_deletions_queue_nothing(): void
    {
        Queue::fake();
        $product = Product::factory()->create();
        $headers = $this->authHeaders();

        $this->postJson('/api/products', [], $headers)->assertUnprocessable();
        $this->patchJson("/api/products/{$product->id}", ['price' => -1], $headers)->assertUnprocessable();

        // Start from a clean slate, as a new HTTP request would.
        $this->resetAuthState();
        $this->postJson('/api/products', ['name' => 'Laptop', 'price' => 1, 'category_id' => $product->category_id])
            ->assertUnauthorized();

        $this->deleteJson("/api/products/{$product->id}", [], $headers)->assertNoContent();

        Queue::assertNothingPushed();
    }

    public function test_the_job_is_queued_and_dispatched_after_the_transaction_commits(): void
    {
        $job = new SendProductNotification(Product::factory()->create(), ProductOperation::Created, now());

        $this->assertInstanceOf(ShouldQueue::class, $job);
        $this->assertTrue($job->afterCommit);
    }

    public function test_the_job_emails_the_configured_recipient(): void
    {
        Mail::fake();
        config(['mail.product_notifications.recipient' => 'catalog@example.com']);
        $product = Product::factory()->create(['name' => 'Laptop']);

        (new SendProductNotification($product, ProductOperation::Updated, now()))->handle();

        Mail::assertSent(ProductNotificationMail::class, function (ProductNotificationMail $mail) use ($product) {
            return $mail->hasTo('catalog@example.com')
                && $mail->product->id === $product->id
                && $mail->operation === ProductOperation::Updated;
        });
    }

    public function test_the_email_reports_the_product_as_it_was_when_the_change_happened(): void
    {
        Mail::fake();
        $product = Product::factory()->create(['name' => 'Laptop', 'price' => '100.00']);

        $job = new SendProductNotification($product, ProductOperation::Created, now());

        // The product changes again before a worker runs the first job.
        $product->update(['name' => 'Laptop v2', 'price' => '150.00']);
        $job->handle();

        Mail::assertSent(
            ProductNotificationMail::class,
            fn (ProductNotificationMail $mail) => $mail->product->name === 'Laptop'
                && $mail->product->price === '100.00',
        );
    }

    public function test_the_email_contains_the_product_details(): void
    {
        $category = Category::factory()->create(['name' => 'Electronics']);
        $product = Product::factory()->for($category)->create([
            'name' => 'Laptop',
            'description' => 'Business laptop',
            'price' => '85000.00',
        ]);
        $occurredAt = Carbon::parse('2026-12-25 10:30:00', 'UTC');

        $mail = new ProductNotificationMail(ProductSnapshot::fromProduct($product), ProductOperation::Created, $occurredAt);

        $mail->assertHasSubject('Product created: Laptop');
        $mail->assertSeeInOrderInHtml([
            'Laptop', 'Business laptop', '85,000.00', 'Electronics', 'Created', '2026-12-25 10:30:00 UTC',
        ]);
        $mail->assertSeeInText('Name: Laptop');
        $mail->assertSeeInText('Description: Business laptop');
        $mail->assertSeeInText('Price: 85,000.00');
        $mail->assertSeeInText('Category: Electronics');
        $mail->assertSeeInText('Operation: Created');
        $mail->assertSeeInText('Timestamp: 2026-12-25 10:30:00 UTC');
    }

    public function test_the_description_row_is_left_out_when_there_is_no_description(): void
    {
        $product = Product::factory()->create(['description' => null]);

        $mail = new ProductNotificationMail(ProductSnapshot::fromProduct($product), ProductOperation::Updated, now());

        $mail->assertHasSubject("Product updated: {$product->name}");
        $mail->assertDontSeeInHtml('Description');
        $mail->assertDontSeeInText('Description:');
    }

    public function test_the_html_email_escapes_product_data(): void
    {
        $product = Product::factory()->create(['name' => '<script>alert(1)</script>']);

        $mail = new ProductNotificationMail(ProductSnapshot::fromProduct($product), ProductOperation::Created, now());

        $mail->assertDontSeeInHtml('<script>alert(1)</script>', false);
        $mail->assertSeeInHtml('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_a_database_queue_worker_processes_the_jobs_and_sends_the_emails(): void
    {
        config(['queue.default' => 'database']);
        Mail::fake();
        $category = Category::factory()->create(['name' => 'Electronics']);
        $headers = $this->authHeaders();

        $id = $this->postJson('/api/products', [
            'name' => 'Laptop',
            'price' => 100,
            'category_id' => $category->id,
        ], $headers)->assertCreated()->json('data.id');

        $this->patchJson("/api/products/{$id}", ['price' => '120.00'], $headers)->assertOk();

        // The requests stored two jobs in the jobs table and mailed nothing themselves.
        $this->assertDatabaseCount('jobs', 2);
        Mail::assertNothingSent();

        $this->artisan('queue:work', ['--stop-when-empty' => true])->assertSuccessful();

        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        Mail::assertSent(ProductNotificationMail::class, 2);
        Mail::assertSent(
            ProductNotificationMail::class,
            fn (ProductNotificationMail $mail) => $mail->operation === ProductOperation::Created
                && $mail->product->price === '100.00',
        );
        Mail::assertSent(
            ProductNotificationMail::class,
            fn (ProductNotificationMail $mail) => $mail->operation === ProductOperation::Updated
                && $mail->product->price === '120.00',
        );
    }
}
