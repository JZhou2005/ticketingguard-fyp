<?php

namespace Tests\Feature;

use App\Jobs\SendOrderTicketsEmail;
use App\Mail\OrderTicketsMail;
use App\Models\Event;
use App\Models\Item;
use App\Models\Order;
use App\Models\TicketCategory;
use App\Models\User;
use App\Models\Venue;
use App\Services\OrderTicketEmailDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class OrderTicketEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_ticket_email_contains_inline_qr_and_downloadable_pdf_attachment(): void
    {
        Queue::fake();
        $user = User::factory()->create(['email' => 'buyer@gmail.com']);
        $item = $this->ticketItem();

        $order = $this->purchase($user, $item, 1);

        Queue::assertPushed(SendOrderTicketsEmail::class, function (SendOrderTicketsEmail $job) use ($order): bool {
            return $job->orderId === $order->id;
        });
        $this->assertSame('queued', $order->fresh()->ticket_email_status);

        Mail::fake();
        (new SendOrderTicketsEmail($order->id))->handle();

        $mail = Mail::sent(OrderTicketsMail::class)->first();
        $this->assertNotNull($mail);
        $this->assertTrue($mail->hasTo($user->email));
        $this->assertEmailBodyHasTicketDetails($mail, 1);
        $this->assertEmailHasPdfAttachment($mail, $order);
        $this->assertInlineQrCount($mail, 1);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'completed',
            'ticket_email_status' => 'sent',
            'ticket_email_attempts' => 1,
        ]);
        $this->assertSame(1, $order->fresh()->items->flatMap->tickets->count());
    }

    public function test_multiple_ticket_email_contains_one_labelled_qr_for_each_ticket(): void
    {
        Queue::fake();
        $user = User::factory()->create(['email' => 'buyer@gmail.com']);
        $order = $this->purchase($user, $this->ticketItem(), 3);

        Mail::fake();
        (new SendOrderTicketsEmail($order->id))->handle();

        $mail = Mail::sent(OrderTicketsMail::class)->first();
        $this->assertNotNull($mail);
        $this->assertEmailBodyHasTicketDetails($mail, 3);
        $this->assertEmailHasPdfAttachment($mail, $order);
        $this->assertInlineQrCount($mail, 3);
    }

    public function test_pdf_remains_available_when_inline_images_are_blocked(): void
    {
        Queue::fake();
        $user = User::factory()->create(['email' => 'buyer@gmail.com']);
        $order = $this->purchase($user, $this->ticketItem(), 2);

        Mail::fake();
        (new SendOrderTicketsEmail($order->id))->handle();

        $mail = Mail::sent(OrderTicketsMail::class)->first();
        $this->assertNotNull($mail);
        $content = $mail->content();
        $html = view($content->view, $content->with)->render();

        $this->assertStringContainsString('If this image is hidden, use the attached PDF.', $html);
        $this->assertStringContainsString('Images blocked?', $html);
        $this->assertEmailHasPdfAttachment($mail, $order);
    }

    public function test_mail_failure_is_recorded_without_reversing_completed_purchase(): void
    {
        Queue::fake();
        $user = User::factory()->create(['email' => 'buyer@gmail.com']);
        $order = $this->purchase($user, $this->ticketItem(), 1);

        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('SMTP unavailable'));

        try {
            (new SendOrderTicketsEmail($order->id))->handle();
            $this->fail('The mail exception should be rethrown for queue retry handling.');
        } catch (RuntimeException $exception) {
            $this->assertSame('SMTP unavailable', $exception->getMessage());
        }

        $freshOrder = $order->fresh();
        $this->assertSame('completed', $freshOrder->status);
        $this->assertSame('failed', $freshOrder->ticket_email_status);
        $this->assertStringContainsString('SMTP unavailable', (string) $freshOrder->ticket_email_last_error);
        $this->assertCount(1, $freshOrder->items->flatMap->tickets);
    }

    public function test_duplicate_dispatch_and_job_retry_do_not_send_the_same_order_twice(): void
    {
        Queue::fake();
        $user = User::factory()->create(['email' => 'buyer@gmail.com']);
        $order = $this->purchase($user, $this->ticketItem(), 1);

        app(OrderTicketEmailDispatcher::class)->dispatch($order->fresh());
        Queue::assertPushed(SendOrderTicketsEmail::class, 1);

        Mail::fake();
        $job = new SendOrderTicketsEmail($order->id);
        $job->handle();
        $job->handle();

        Mail::assertSent(OrderTicketsMail::class, 1);
        $this->assertSame('sent', $order->fresh()->ticket_email_status);
    }

    public function test_unconfirmed_order_does_not_queue_or_send_ticket_email(): void
    {
        Queue::fake();
        Mail::fake();
        $user = User::factory()->create(['email' => 'buyer@gmail.com']);
        $order = Order::create([
            'reference' => (string) \Illuminate\Support\Str::uuid(),
            'user_id' => $user->id,
            'total' => 50,
            'payment_method' => 'demo_gateway',
            'status' => 'processing',
            'ip_address' => '127.0.0.1',
        ]);

        app(OrderTicketEmailDispatcher::class)->dispatch($order);
        (new SendOrderTicketsEmail($order->id))->handle();

        Queue::assertNothingPushed();
        Mail::assertNothingSent();
        $this->assertSame('processing', $order->fresh()->status);
        $this->assertSame('pending', $order->fresh()->ticket_email_status);
    }

    private function purchase(User $user, Item $item, int $quantity): Order
    {
        $this->actingAs($user)->post(route('cart.store', $item), ['quantity' => $quantity])
            ->assertRedirect(route('cart.index'));

        $this->actingAs($user)->post(route('checkout.process'))
            ->assertRedirect();

        return $user->orders()->latest('id')->firstOrFail();
    }

    private function assertEmailBodyHasTicketDetails(OrderTicketsMail $mail, int $ticketCount): void
    {
        $content = $mail->content();
        $html = view($content->view, $content->with)->render();

        for ($ticketNumber = 1; $ticketNumber <= $ticketCount; $ticketNumber++) {
            $this->assertStringContainsString("Ticket {$ticketNumber} of {$ticketCount}", $html);
        }
        $this->assertStringContainsString('Email Delivery Concert', $html);
        $this->assertStringContainsString('General Admission', $html);
        $this->assertStringContainsString('General admission area: Main entrance zone', $html);
        $this->assertStringContainsString('This QR code is a ticket credential', $html);
    }

    private function assertInlineQrCount(OrderTicketsMail $mail, int $expected): void
    {
        $email = new Email();
        foreach ($mail->callbacks as $callback) {
            $callback($email);
        }

        $inlineImages = collect($email->getAttachments())
            ->filter(fn ($part): bool => $part->getDisposition() === 'inline');

        $this->assertCount($expected, $inlineImages);
        $this->assertTrue($inlineImages->every(fn ($part): bool => $part->getMediaType() === 'image' && $part->getMediaSubtype() === 'png'));
    }

    private function assertEmailHasPdfAttachment(OrderTicketsMail $mail, Order $order): void
    {
        $attachments = $mail->attachments();
        $this->assertCount(1, $attachments);
        $attachment = $attachments[0];
        $resolved = $attachment->attachWith(
            fn ($path): array => ['path' => $path],
            fn ($data, $attachment): array => [
                'data' => $data(),
                'name' => $attachment->as,
                'mime' => $attachment->mime,
            ],
        );

        $this->assertStringStartsWith('%PDF', $resolved['data']);
        $this->assertSame('application/pdf', $resolved['mime']);
        $this->assertSame('ticketingguard-tickets-'.$order->reference.'.pdf', $resolved['name']);
    }

    private function ticketItem(): Item
    {
        $venue = Venue::create(['name' => 'Email Test Arena', 'location' => 'Kuala Lumpur']);
        $event = Event::create([
            'venue_id' => $venue->id,
            'title' => 'Email Delivery Concert',
            'starts_at' => now()->addMonth(),
            'status' => 'on_sale',
        ]);
        $category = TicketCategory::create([
            'event_id' => $event->id,
            'name' => 'General Admission',
            'purchase_limit' => 8,
            'allocation_zone' => 'Main entrance zone',
        ]);

        return Item::create([
            'ticket_category_id' => $category->id,
            'name' => 'General Admission Ticket',
            'price' => 50,
            'stock' => 10,
            'is_active' => true,
        ]);
    }
}
