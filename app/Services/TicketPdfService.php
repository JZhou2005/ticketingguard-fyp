<?php

namespace App\Services;

use App\Models\Order;
use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\Response;

class TicketPdfService
{
    public function download(Order $order): Response
    {
        $order->load([
            'user',
            'items.item.ticketCategory.event.venue',
            'items.tickets',
        ]);

        $tickets = $order->items
            ->flatMap(fn ($orderItem) => $orderItem->tickets->map(function ($ticket) use ($orderItem): array {
                $ticket->setRelation('orderItem', $orderItem);

                return [
                    'ticket' => $ticket,
                    'event' => $orderItem->item?->ticketCategory?->event,
                    'category' => $orderItem->item?->ticketCategory,
                    'verification_url' => route('tickets.verify', [$ticket, $ticket->verification_hash]),
                ];
            }))
            ->values();

        $tickets = $tickets->map(function (array $ticket): array {
            $ticket['qr_data_uri'] = $this->qrDataUri($ticket['verification_url']);

            return $ticket;
        });

        $html = view('tickets.pdf', [
            'order' => $order,
            'tickets' => $tickets,
            'ticketCount' => $tickets->count(),
        ])->render();

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isPhpEnabled', false);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();

        $filename = 'ticketingguard-tickets-'.$order->reference.'.pdf';
        $content = $pdf->output();

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Content-Length' => (string) strlen($content),
        ]);
    }

    private function qrDataUri(string $verificationUrl): string
    {
        $qrCode = new QrCode(
            data: $verificationUrl,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 420,
            margin: 14,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: new Color(18, 31, 45),
            backgroundColor: new Color(255, 255, 255),
        );

        return (new PngWriter())->write($qrCode)->getDataUri();
    }
}
