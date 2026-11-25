<?php

namespace App\Mail;

use App\Models\Order;
use App\Services\TicketPdfService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

class OrderTicketsMail extends Mailable
{
    use Queueable;

    private ?Collection $ticketDataCache = null;

    public function __construct(public readonly Order $order)
    {
        $this->withSymfonyMessage(function (Email $message): void {
            $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'ticketingguard.local';
            $message->getHeaders()->addIdHeader(
                'Message-ID',
                'ticket-order-'.$this->order->reference.'@'.$host,
            );
            $message->getHeaders()->addTextHeader('X-TicketingGuard-Order', $this->order->reference);

            foreach ($this->ticketData() as $ticketData) {
                $message->addPart(
                    (new DataPart($ticketData['qr_png'], $ticketData['qr_filename'], 'image/png'))
                        ->asInline()
                        ->setContentId($ticketData['qr_cid'])
                );
            }
        });
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your TicketingGuard e-tickets — Order '.$this->order->reference,
        );
    }

    public function content(): Content
    {
        $tickets = $this->ticketData();
        $eventNames = $this->order->items
            ->map(fn ($item): string => $item->item?->ticketCategory?->event?->title ?? $item->item_name)
            ->filter()
            ->unique()
            ->values();

        return new Content(
            view: 'emails.orders.tickets',
            with: [
                'order' => $this->order,
                'eventNames' => $eventNames,
                'tickets' => $tickets,
                'ticketCount' => $tickets->count(),
                'myTicketsUrl' => route('tickets.index'),
            ],
        );
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn (): string => app(TicketPdfService::class)->content($this->order),
                'ticketingguard-tickets-'.$this->order->reference.'.pdf',
            )->withMime('application/pdf'),
        ];
    }

    private function ticketData(): Collection
    {
        return $this->ticketDataCache ??= app(TicketPdfService::class)->ticketData($this->order);
    }

}
