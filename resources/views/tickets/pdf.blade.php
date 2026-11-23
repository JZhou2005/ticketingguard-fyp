<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>TicketingGuard e-tickets</title>
    <style>
        @page { margin: 0; size: A4 portrait; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eceff3; color: #172333; font-family: DejaVu Sans, sans-serif; font-size: 10px; }
        .ticket-page { position: relative; min-height: 260mm; padding: 13mm 12mm 12mm; page-break-after: always; background: #fff; }
        .ticket-page:last-child { page-break-after: auto; }
        .topline { display: table; width: 100%; margin-bottom: 9mm; }
        .topline-left, .topline-right { display: table-cell; vertical-align: top; }
        .topline-right { width: 34mm; text-align: right; }
        .brand { color: #18b9c5; font-size: 15px; font-weight: bold; letter-spacing: 1px; }
        .eyebrow { margin: 0 0 3px; color: #5d7180; font-size: 8px; font-weight: bold; letter-spacing: 1.4px; }
        h1 { margin: 0; color: #101e2c; font-size: 24px; line-height: 1.1; }
        .intro { margin: 5px 0 0; color: #4e6070; font-size: 10px; }
        .ticket-number { color: #6a7b88; font-size: 8px; line-height: 1.45; }
        .event-facts { display: table; width: 100%; margin: 0 0 8mm; padding: 5mm 0; border-top: 2px solid #1ebbc7; border-bottom: 1px solid #d7e1e5; }
        .fact { display: table-cell; width: 33.33%; padding-right: 7mm; vertical-align: top; }
        .fact span, .meta-label { display: block; margin-bottom: 2px; color: #6a7a86; font-size: 8px; font-weight: bold; letter-spacing: .7px; text-transform: uppercase; }
        .fact strong { display: block; color: #152534; font-size: 11px; }
        .ticket-panel { display: table; width: 100%; min-height: 73mm; margin-bottom: 7mm; overflow: hidden; border-radius: 5mm; background: #35130e; color: #fff; }
        .ticket-panel-main, .ticket-panel-qr { display: table-cell; vertical-align: middle; }
        .ticket-panel-main { width: 67%; padding: 8mm; }
        .ticket-panel-qr { width: 33%; padding: 6mm; background: #f6f8f7; text-align: center; }
        .ticket-panel-qr img { width: 40mm; height: 40mm; }
        .ticket-panel-qr small { display: block; margin-top: 2mm; color: #253645; font-size: 8px; }
        .ticket-panel h2 { margin: 0 0 7mm; color: #fff; font-size: 18px; line-height: 1.2; }
        .ticket-grid { display: table; width: 100%; }
        .ticket-grid .cell { display: table-cell; width: 50%; padding: 0 4mm 5mm 0; vertical-align: top; }
        .ticket-grid .cell strong { display: block; color: #fff; font-size: 11px; }
        .ticket-grid .cell small { display: block; margin-bottom: 1px; color: #e5b7ad; font-size: 7px; font-weight: bold; letter-spacing: .7px; text-transform: uppercase; }
        .ticket-token { margin-top: 2mm; color: #f0c8bd; font-family: monospace; font-size: 8px; }
        .section-title { margin: 7mm 0 3mm; padding-bottom: 2mm; border-bottom: 2px solid #1ebbc7; color: #172b3b; font-size: 11px; font-weight: bold; letter-spacing: .8px; text-transform: uppercase; }
        .important { padding: 4mm; border-left: 3px solid #1ebbc7; background: #eaf9fa; color: #3d5665; line-height: 1.45; }
        .important strong { display: block; margin-bottom: 2px; color: #172b3b; }
        .bottom-grid { display: table; width: 100%; margin-top: 6mm; }
        .bottom-left, .bottom-right { display: table-cell; vertical-align: top; }
        .bottom-left { width: 43%; padding-right: 6mm; }
        .bottom-right { width: 57%; }
        .terms { margin: 0; padding-left: 13px; color: #596a75; font-size: 8px; line-height: 1.45; }
        .terms li { margin-bottom: 2px; }
        .prohibited { display: table; width: 100%; }
        .prohibited-item { display: table-cell; width: 33.33%; padding: 4px 2px; color: #667783; font-size: 7px; text-align: center; }
        .prohibited-icon { display: block; width: 22px; height: 22px; margin: 0 auto 3px; border: 1px solid #83939e; border-radius: 50%; color: #c94d3d; font-size: 14px; line-height: 20px; }
        .footer { position: absolute; right: 12mm; bottom: 7mm; left: 12mm; padding-top: 3mm; border-top: 1px solid #d9e0e4; color: #82909a; font-size: 7px; }
        .footer span:last-child { float: right; }
    </style>
</head>
<body>
@foreach($tickets as $index => $ticketData)
    @php
        $ticket = $ticketData['ticket'];
        $event = $ticketData['event'];
        $category = $ticketData['category'];
        $startsAt = $event?->starts_at;
    @endphp
    <section class="ticket-page">
        <div class="topline">
            <div class="topline-left">
                <p class="eyebrow">HELLO {{ strtoupper($order->user->name) }}</p>
                <h1>Here is your ticket for<br>{{ $event?->title ?? $ticket->orderItem->item_name }}</h1>
                <p class="intro">Keep this page ready at the venue entrance. Each purchased ticket has its own QR verification code.</p>
            </div>
            <div class="topline-right">
                <div class="brand">TG</div>
                <div class="ticket-number">Ticket {{ $index + 1 }} of {{ $ticketCount }}<br>{{ $ticket->status === 'valid' ? 'VALID' : strtoupper($ticket->status) }}</div>
            </div>
        </div>

        <div class="event-facts">
            <div class="fact"><span>Date</span><strong>{{ $startsAt?->format('d F Y') ?? 'Event date pending' }}</strong></div>
            <div class="fact"><span>Location</span><strong>{{ $event?->venue?->name ?? 'TicketingGuard venue' }}</strong><small>{{ $event?->venue?->location }}</small></div>
            <div class="fact"><span>Time</span><strong>{{ $startsAt?->format('h:i A') ?? 'Time pending' }}</strong><small>GMT+8</small></div>
        </div>

        <div class="section-title">Ticket</div>
        <div class="ticket-panel">
            <div class="ticket-panel-main">
                <h2>{{ $ticket->orderItem->item_name }}</h2>
                <div class="ticket-grid">
                    <div class="cell"><small>Ticket holder</small><strong>{{ $order->user->name }}</strong></div>
                    <div class="cell"><small>Category</small><strong>{{ $category?->name ?? 'General admission' }}</strong></div>
                    <div class="cell"><small>Go to</small><strong>{{ $ticket->locationSummary() }}</strong></div>
                    <div class="cell"><small>Order reference</small><strong>{{ Str::limit($order->reference, 18, '') }}</strong></div>
                </div>
                <div class="ticket-token">TICKET ID: {{ strtoupper($ticket->id) }}</div>
            </div>
            <div class="ticket-panel-qr"><img src="{{ $ticketData['qr_data_uri'] }}" alt="Ticket verification QR code"><small>Scan to verify this ticket</small></div>
        </div>

        <div class="section-title">Important information</div>
        <div class="important"><strong>Present one QR code for each ticket.</strong> This QR code opens the TicketingGuard server verification page. Do not share or duplicate this ticket. The final entry decision remains with the event organiser.</div>

        <div class="bottom-grid">
            <div class="bottom-left">
                <div class="section-title">Prohibited items</div>
                <div class="prohibited">
                    <div class="prohibited-item"><span class="prohibited-icon">×</span>Glass</div>
                    <div class="prohibited-item"><span class="prohibited-icon">×</span>Weapons</div>
                    <div class="prohibited-item"><span class="prohibited-icon">×</span>Outside food</div>
                </div>
                <div class="prohibited">
                    <div class="prohibited-item"><span class="prohibited-icon">×</span>Large bags</div>
                    <div class="prohibited-item"><span class="prohibited-icon">×</span>Recording</div>
                    <div class="prohibited-item"><span class="prohibited-icon">×</span>Pets</div>
                </div>
            </div>
            <div class="bottom-right">
                <div class="section-title">Terms and conditions</div>
                <ol class="terms">
                    <li>This e-ticket is valid only for the event and category shown above.</li>
                    <li>Each QR code admits one person and may be scanned once.</li>
                    <li>Keep the QR code clear and present the ticket from an official source.</li>
                    <li>Tickets may not be resold or copied without organiser approval.</li>
                    <li>Event timing, venue rules and entry requirements are subject to organiser updates.</li>
                </ol>
            </div>
        </div>

        <div class="footer"><span>TicketingGuard FYP · Secure e-ticket demonstration</span><span>Order {{ Str::limit($order->reference, 12, '') }} · Page {{ $index + 1 }} of {{ $ticketCount }}</span></div>
    </section>
@endforeach
</body>
</html>
