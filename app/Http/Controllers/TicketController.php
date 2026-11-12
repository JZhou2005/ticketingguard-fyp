<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function index(Request $request): View
    {
        return view('tickets.index', [
            'tickets' => $request->user()->tickets()->with('orderItem.order')->latest('issued_at')->get(),
        ]);
    }

    public function show(Request $request, Ticket $ticket): View
    {
        abort_unless($ticket->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $ticket->load('orderItem.order');

        return view('tickets.show', compact('ticket'));
    }

    public function verify(Ticket $ticket, string $hash): View
    {
        $validHash = hash_equals($ticket->verification_hash, $hash);

        return view('tickets.verify', [
            'ticket' => $ticket->load('orderItem.order'),
            'isValid' => $validHash && $ticket->status === 'valid',
        ]);
    }
}
