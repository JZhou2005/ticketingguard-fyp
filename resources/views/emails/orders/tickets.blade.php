<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your TicketingGuard e-tickets</title>
</head>
<body style="margin:0;background:#eef3f8;color:#172333;font-family:Arial,Helvetica,sans-serif;line-height:1.5;">
    <div style="max-width:680px;margin:0 auto;padding:20px 12px;">
        <div style="background:#07101f;color:#e8f0ff;border-radius:14px 14px 0 0;padding:24px 22px;">
            <p style="margin:0 0 8px;color:#21d4f4;font-size:12px;letter-spacing:2px;font-weight:700;">TICKETINGGUARD</p>
            <h1 style="margin:0;color:#ffffff;font-size:26px;line-height:1.2;">Your tickets are ready</h1>
            <p style="margin:12px 0 0;color:#c4d2e5;">Your printable PDF is attached, and each ticket’s QR code is shown below for convenience.</p>
        </div>

        <div style="background:#ffffff;padding:20px 16px;border:1px solid #d5e0ea;border-top:0;">
            <p style="margin:0 0 12px;">Hello {{ $order->user->name }}, your confirmed TicketingGuard order is ready.</p>
            <div style="background:#edf5fb;border-left:4px solid #21b7c8;padding:12px 14px;margin:0 0 20px;">
                <p style="margin:0 0 4px;font-size:12px;color:#5c7182;text-transform:uppercase;letter-spacing:1px;">Event</p>
                @foreach($eventNames as $eventName)
                    <p style="margin:0 0 3px;font-weight:700;color:#172333;">{{ $eventName }}</p>
                @endforeach
                <p style="margin:10px 0 0;color:#526779;">Order reference: <strong style="color:#172333;word-break:break-all;">{{ $order->reference }}</strong></p>
                <p style="margin:3px 0 0;color:#526779;">Tickets issued: <strong style="color:#172333;">{{ $ticketCount }}</strong></p>
            </div>

            <p style="margin:0 0 18px;font-weight:700;color:#172333;">Your individual tickets</p>

            @foreach($tickets as $index => $ticketData)
                @php
                    $ticket = $ticketData['ticket'];
                    $event = $ticketData['event'];
                    $category = $ticketData['category'];
                @endphp
                <div style="margin:0 0 18px;padding:16px;border:1px solid #cbd9e5;border-radius:12px;background:#ffffff;page-break-inside:avoid;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                        <tr>
                            <td style="vertical-align:top;padding-right:14px;">
                                <p style="margin:0 0 5px;color:#087f99;font-size:12px;font-weight:700;letter-spacing:1px;text-transform:uppercase;">Ticket {{ $index + 1 }} of {{ $ticketCount }}</p>
                                <h2 style="margin:0 0 12px;font-size:18px;line-height:1.25;color:#172333;">{{ $event?->title ?? $ticket->orderItem->item_name }}</h2>
                                <p style="margin:0 0 6px;color:#526779;"><strong style="color:#172333;">Category:</strong> {{ $category?->name ?? $ticket->orderItem->item_name }}</p>
                                <p style="margin:0 0 6px;color:#526779;"><strong style="color:#172333;">Location:</strong> {{ $ticket->locationSummary() }}</p>
                                @if($event?->starts_at)
                                    <p style="margin:0 0 6px;color:#526779;"><strong style="color:#172333;">When:</strong> {{ $event->starts_at->format('d M Y, h:i A') }}</p>
                                @endif
                                <p style="margin:10px 0 0;color:#718596;font-size:11px;word-break:break-all;">Ticket ID: {{ $ticket->id }}</p>
                            </td>
                            <td style="width:150px;vertical-align:top;text-align:center;">
                                <img src="cid:{{ $ticketData['qr_cid'] }}" width="140" height="140" style="display:block;width:140px;height:140px;margin:0 auto;border:1px solid #d5e0ea;" alt="QR code for Ticket {{ $index + 1 }}. If this image is hidden, use the attached PDF.">
                                <p style="margin:7px 0 0;color:#526779;font-size:11px;">Scan to verify</p>
                            </td>
                        </tr>
                    </table>
                    <p style="margin:14px 0 0;padding-top:11px;border-top:1px solid #e1e8ee;color:#8a3b31;font-size:12px;font-weight:700;">This QR code is a ticket credential. Do not share or forward it.</p>
                </div>
            @endforeach

            <div style="background:#fff8e7;border:1px solid #e6c878;padding:13px 14px;margin:4px 0 18px;color:#5b4b24;font-size:12px;">
                <strong>Images blocked?</strong> Your complete printable PDF is attached and contains every ticket and QR code. Open the PDF attachment instead.
            </div>

            <p style="margin:0;text-align:center;">
                <a href="{{ $myTicketsUrl }}" style="color:#3159b8;font-size:13px;font-weight:700;text-decoration:underline;">View My Tickets online (backup)</a>
            </p>
        </div>

        <div style="background:#07101f;color:#9fb3cf;border-radius:0 0 14px 14px;padding:16px 20px;font-size:11px;">
            For your security, this email does not contain passwords or payment credentials. If you did not make this purchase, contact the TicketingGuard administrator.
        </div>
    </div>
</body>
</html>
