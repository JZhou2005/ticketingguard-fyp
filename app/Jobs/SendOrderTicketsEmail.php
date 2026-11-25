<?php

namespace App\Jobs;

use App\Mail\OrderTicketsMail;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SendOrderTicketsEmail implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public array $backoff = [60, 300, 900];

    public int $uniqueFor = 86400;

    public function __construct(public readonly int $orderId) {}

    public function uniqueId(): string
    {
        return 'order-tickets-email:'.$this->orderId;
    }

    public function handle(): void
    {
        $claimed = DB::transaction(function (): bool {
            $order = Order::query()->lockForUpdate()->find($this->orderId);

            if (! $order || $order->status !== 'completed' || $order->ticket_email_status === 'sent') {
                return false;
            }

            if (
                $order->ticket_email_status === 'sending'
                && $order->ticket_email_sending_at?->gt(now()->subMinutes(15))
            ) {
                return false;
            }

            $order->update([
                'ticket_email_status' => 'sending',
                'ticket_email_attempts' => (int) $order->ticket_email_attempts + 1,
                'ticket_email_sending_at' => now(),
                'ticket_email_last_error' => null,
            ]);

            return true;
        });

        if (! $claimed) {
            return;
        }

        $order = Order::query()
            ->with(['user', 'items.item.ticketCategory.event', 'items.tickets'])
            ->findOrFail($this->orderId);

        try {
            $recipient = trim((string) $order->user?->email);
            if ($recipient === '' || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('The buyer does not have a valid email address.');
            }

            Mail::to($recipient)->send(new OrderTicketsMail($order));
        } catch (Throwable $exception) {
            $this->recordFailure($exception);
            throw $exception;
        }

        // Do not throw after the provider accepted the message. A retry at
        // this point could send a duplicate notification. The stable message
        // id is also reused by every attempt for this order.
        try {
            Order::query()->whereKey($this->orderId)->update([
                'ticket_email_status' => 'sent',
                'ticket_email_sent_at' => now(),
                'ticket_email_sending_at' => null,
                'ticket_email_last_error' => null,
            ]);
        } catch (Throwable $exception) {
            Log::critical('Ticket email was accepted but delivery status could not be saved.', [
                'order_id' => $this->orderId,
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    public function failed(Throwable $exception): void
    {
        $this->recordFailure($exception);
    }

    private function recordFailure(Throwable $exception): void
    {
        try {
            Order::query()->whereKey($this->orderId)->update([
                'ticket_email_status' => 'failed',
                'ticket_email_sending_at' => null,
                'ticket_email_last_error' => Str::limit($exception->getMessage(), 2000),
            ]);
        } catch (Throwable $recordingException) {
            Log::error('Unable to record ticket email failure.', [
                'order_id' => $this->orderId,
                'exception' => $recordingException->getMessage(),
            ]);
        }
    }
}
