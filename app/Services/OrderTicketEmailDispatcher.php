<?php

namespace App\Services;

use App\Jobs\SendOrderTicketsEmail;
use App\Models\Order;
use Illuminate\Support\Facades\Log;
use Throwable;

class OrderTicketEmailDispatcher
{
    public function dispatch(Order $order): void
    {
        $queued = Order::query()
            ->whereKey($order->id)
            ->where('status', 'completed')
            ->whereIn('ticket_email_status', ['pending', 'failed'])
            ->update([
                'ticket_email_status' => 'queued',
                'ticket_email_queued_at' => now(),
                'ticket_email_last_error' => null,
            ]);

        if ($queued !== 1) {
            return;
        }

        try {
            SendOrderTicketsEmail::dispatch($order->id)->afterCommit();
        } catch (Throwable $exception) {
            Order::query()->whereKey($order->id)->update([
                'ticket_email_status' => 'failed',
                'ticket_email_last_error' => 'Queue dispatch failed: '.substr($exception->getMessage(), 0, 1800),
            ]);

            Log::error('Unable to queue ticket email.', [
                'order_id' => $order->id,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
