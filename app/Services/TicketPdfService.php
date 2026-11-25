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
use Illuminate\Support\Collection;

class TicketPdfService
{
    public function download(Order $order): Response
    {
        $content = $this->content($order);
        $filename = 'ticketingguard-tickets-'.$order->reference.'.pdf';

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Content-Length' => (string) strlen($content),
        ]);
    }

    public function content(Order $order): string
    {
        $tickets = $this->ticketData($order);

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

        return $pdf->output();
    }

    /**
     * Build the single source of truth for ticket QR payloads used by both
     * the printable PDF and the email body.
     */
    public function ticketData(Order $order): Collection
    {
        $order->load([
            'user',
            'items.item.ticketCategory.event.venue',
            'items.tickets',
        ]);

        return $order->items
            ->flatMap(fn ($orderItem) => $orderItem->tickets->map(function ($ticket) use ($orderItem): array {
                $ticket->setRelation('orderItem', $orderItem);
                $verificationUrl = route('tickets.verify', [$ticket, $ticket->verification_hash]);
                $qrPng = $this->qrPng($verificationUrl);

                return [
                    'ticket' => $ticket,
                    'event' => $orderItem->item?->ticketCategory?->event,
                    'category' => $orderItem->item?->ticketCategory,
                    'verification_url' => $verificationUrl,
                    'qr_png' => $qrPng,
                    'qr_data_uri' => 'data:image/png;base64,'.base64_encode($qrPng),
                    'qr_cid' => 'ticket-'.$ticket->id.'@ticketingguard.local',
                    'qr_filename' => 'ticket-'.$ticket->id.'.png',
                ];
            }))
            ->values();
    }

    private function qrPng(string $verificationUrl): string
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

        return (new PngWriter())->write($qrCode)->getString();
    }
}
