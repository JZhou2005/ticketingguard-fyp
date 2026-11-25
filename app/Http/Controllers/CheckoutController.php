<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\CheckoutHold;
use App\Models\Item;
use App\Models\Order;
use App\Models\SecurityChallenge;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\ThreatAssessment;
use App\Services\AuditLogger;
use App\Services\ClientAddress;
use App\Services\CheckoutHoldService;
use App\Services\SecurityChallengeManager;
use App\Services\TicketPurchaseLimitService;
use App\Services\SeatAvailabilityService;
use App\Services\TicketPdfService;
use App\Services\OrderTicketEmailDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly SecurityChallengeManager $challengeManager,
        private readonly TicketPurchaseLimitService $purchaseLimits,
        private readonly CheckoutHoldService $holds,
        private readonly SeatAvailabilityService $seats,
        private readonly TicketPdfService $ticketPdf,
        private readonly OrderTicketEmailDispatcher $ticketEmails,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $this->holds->releaseExpired();
        $paymentMethod = $request->input('payment_method')
            ?: $request->session()->get('pending_payment_method')
            ?: 'demo_gateway';
        if (! in_array($paymentMethod, ['tng', 'boost', 'fpx', 'public_bank_fpx', 'card', 'demo_gateway'], true)) {
            return redirect()->route('cart.index')->withErrors(['payment_method' => 'Choose a supported payment simulation method.']);
        }

        $cartItems = $request->user()->cartItems()->with('item.ticketCategory')->orderBy('item_id')->get();
        if ($cartItems->isEmpty()) {
            return redirect()->route('cart.index')->withErrors(['cart' => 'Your cart is empty.']);
        }

        foreach ($cartItems as $cartItem) {
            if (! $this->seats->enabled($cartItem->item->ticketCategory)) {
                continue;
            }

            $mode = $this->seatMode($cartItem);
            if ($mode === 'pending' || ($mode === 'manual' && count($cartItem->selected_seats ?? []) !== (int) $cartItem->quantity)) {
                return redirect()->route('cart.index')->withErrors([
                    'checkout' => "Choose seats or select automatic assignment for {$cartItem->item->name} before continuing to payment.",
                ]);
            }
        }

        $completedChallenge = $this->challengeManager->validCompletedChallenge($request);
        $adaptiveChallenge = $request->session()->get('security_challenge');
        $challengeRequired = $request->boolean('demo_challenge')
            || is_array($adaptiveChallenge)
            || (bool) $request->session()->get('security_challenge_required', false);

        if ($challengeRequired && ! $completedChallenge) {
            $request->session()->put('pending_payment_method', $paymentMethod);
            $assessmentId = $request->attributes->get('threat_assessment_id')
                ?? ($adaptiveChallenge['assessment_id'] ?? null);
            $challenge = $this->challengeManager->issue($request, $assessmentId);
            try {
                $this->holds->reserve($request->user(), $challenge, $cartItems);
            } catch (\Throwable $exception) {
                $challenge->update(['expires_at' => now()]);
                return redirect()->route('cart.index')->withErrors(['checkout' => $exception->getMessage()]);
            }

            AuditLogger::record('challenge_issued', 'medium', 'Checkout was paused for a server-bound verification challenge.', [
                'challenge_id' => $challenge->id,
                'assessment_id' => $assessmentId,
                'demo_requested' => $request->boolean('demo_challenge'),
            ], $request);

            return redirect()->route('security.challenge.show', $challenge);
        }

        $hold = $completedChallenge
            ? CheckoutHold::query()->where('challenge_id', $completedChallenge->id)
                ->where('user_id', $request->user()->id)->where('status', 'pending')
                ->where('expires_at', '>', now())->first()
            : null;
        if ($completedChallenge && ! $hold) {
            return redirect()->route('cart.index')->withErrors(['checkout' => 'Your pending allocation expired. Start checkout again.']);
        }

        $assessmentId = $request->attributes->get('threat_assessment_id');
        $assessment = $assessmentId ? ThreatAssessment::find($assessmentId) : null;
        $riskScore = min(10, max(0, (int) ($request->attributes->get('threat_score') ?? $assessment?->score ?? 0)));
        $order = Order::create([
            'reference' => (string) Str::uuid(),
            'user_id' => $request->user()->id,
            'total' => 0,
            'payment_method' => $paymentMethod,
            'status' => 'processing',
            'ip_address' => ClientAddress::ip($request),
            'threat_assessment_id' => $assessment?->id,
            'risk_score' => $riskScore,
            'risk_level' => $assessment?->risk_level ?? 'low',
            'risk_action' => $assessment?->recommended_action ?? 'allow',
            'risk_signals' => $assessment?->signals,
        ]);

        try {
            DB::transaction(function () use ($cartItems, $order, $request, $hold): void {
                $lockedHold = $hold ? CheckoutHold::query()->lockForUpdate()->findOrFail($hold->id) : null;
                if ($lockedHold && ($lockedHold->status !== 'pending' || $lockedHold->expires_at->isPast())) {
                    throw new RuntimeException('Your pending allocation expired. Start checkout again.');
                }
                $total = 0;
                $pendingByLimitGroup = [];
                $pendingByEvent = [];
                $lines = $lockedHold?->lines ?? $cartItems->map(fn ($cartItem) => [
                    'item_id' => $cartItem->item_id, 'quantity' => $cartItem->quantity,
                    'selected_seats' => $cartItem->selected_seats ?? [],
                    'selected_section' => $cartItem->seat_section,
                    'selected_locations' => $cartItem->selected_locations ?? [],
                    'seat_fee' => 0,
                ])->all();
                foreach ($lines as $line) {
                    $item = Item::query()->lockForUpdate()->findOrFail($line['item_id']);
                    $category = null;
                    if ($item->ticket_category_id) {
                        $category = TicketCategory::query()->lockForUpdate()->findOrFail($item->ticket_category_id);
                        $item->setRelation('ticketCategory', $category);
                    }
                    if (! $item->is_active || (! $lockedHold && $item->stock < $line['quantity'])) {
                        throw new RuntimeException("Insufficient stock for {$item->name}.");
                    }

                    $limitGroup = $item->ticket_category_id ? "category:{$item->ticket_category_id}" : "item:{$item->id}";
                    $pendingQuantity = $pendingByLimitGroup[$limitGroup] ?? 0;
                    $purchasedQuantity = $this->purchaseLimits->purchasedQuantity($request->user(), $item);
                    $purchaseLimit = $this->purchaseLimits->limitFor($item);
                    if ($purchasedQuantity + ($lockedHold ? 0 : $this->purchaseLimits->heldQuantity($request->user(), $item)) + $pendingQuantity + $line['quantity'] > $purchaseLimit) {
                        throw new RuntimeException($this->purchaseLimits->message($item));
                    }
                    $pendingByLimitGroup[$limitGroup] = $pendingQuantity + $line['quantity'];

                    $eventId = $category?->event_id;
                    if (! $lockedHold && $eventId) {
                        $pendingByEvent[$eventId] = ($pendingByEvent[$eventId] ?? 0) + $line['quantity'];
                        if ($this->purchaseLimits->purchasedEventQuantity($request->user(), $item)
                            + $this->purchaseLimits->heldEventQuantity($request->user(), $item)
                            + $pendingByEvent[$eventId] > TicketPurchaseLimitService::EVENT_LIMIT) {
                            throw new RuntimeException($this->purchaseLimits->eventMessage());
                        }
                    }

                    $requestedSeats = array_values($line['selected_seats'] ?? []);
                    $selectedLocations = array_values($line['selected_locations'] ?? []);
                    $seatFeeTotal = (float) ($line['seat_fee'] ?? 0);
                    $seatToken = $lockedHold ? (string) $lockedHold->challenge_id : $order->reference;
                    if (! $lockedHold && $this->seats->enabled($category ?? null) && $this->seats->hasVerifiedLayout($category ?? null)) {
                        $selectedLocations = $this->seats->reserveLocationsForHold(
                            $category,
                            $requestedSeats,
                            $line['selected_section'] ?? null,
                            (int) $line['quantity'],
                            $seatToken,
                            now()->addMinutes(10),
                        );
                        $seatFeeTotal = $requestedSeats !== []
                            ? count($selectedLocations) * (float) $category->seat_selection_fee
                            : 0;
                    }
                    if (! $this->seats->enabled($category ?? null) || ! $this->seats->hasVerifiedLayout($category ?? null)) {
                        $selectedLocations = array_fill(0, (int) $line['quantity'], $this->seats->locationForCategory($category));
                    }
                    $selectedSeats = array_values(array_filter(array_column($selectedLocations, 'seat')));
                    $unitPrice = $lockedHold ? (float) $line['unit_price'] : (float) $item->price;
                    $subtotal = ($unitPrice * $line['quantity']) + $seatFeeTotal;
                    if (! $lockedHold) {
                        $item->decrement('stock', $line['quantity']);
                    }
                    $orderItem = $order->items()->create([
                        'item_id' => $item->id,
                        'item_name' => $item->name,
                        'unit_price' => $unitPrice,
                        'quantity' => $line['quantity'],
                        'selected_seats' => $selectedSeats,
                        'selected_locations' => $selectedLocations,
                        'seat_fee_total' => $seatFeeTotal,
                        'subtotal' => $subtotal,
                    ]);
                    $ticketBySeat = [];
                    for ($ticketNumber = 0; $ticketNumber < $line['quantity']; $ticketNumber++) {
                        $ticketId = (string) Str::uuid();
                        $location = $selectedLocations[$ticketNumber] ?? $this->seats->locationForCategory($category);
                        $seatLabel = $location['seat'] ?? null;
                        $ticketSeatFee = $seatLabel && $seatFeeTotal > 0 ? (float) ($category?->seat_selection_fee ?? 0) : 0;
                        $ticket = Ticket::create([
                            'id' => $ticketId,
                            'order_item_id' => $orderItem->id,
                            'user_id' => $request->user()->id,
                            'verification_hash' => hash_hmac('sha256', $ticketId.'|'.$order->reference.'|'.$request->user()->id, (string) config('app.key')),
                            'seat_label' => $seatLabel,
                            'allocation_type' => $location['type'] ?? $this->seats->allocationType($category),
                            'section_label' => $location['section'] ?? null,
                            'row_label' => $location['row'] ?? null,
                            'zone_label' => $location['zone'] ?? null,
                            'seat_fee' => $ticketSeatFee,
                            'risk_score' => $order->risk_score,
                            'risk_level' => $order->risk_level,
                            'status' => 'valid',
                            'issued_at' => now(),
                        ]);
                        if (! empty($location['event_seat_id'])) {
                            $ticketBySeat[(int) $location['event_seat_id']] = (string) $ticket->id;
                        }
                    }
                    if ($ticketBySeat !== []) {
                        $this->seats->markSold($seatToken, $order->id, $ticketBySeat);
                    }
                    $total += $subtotal;
                }
                $order->update(['total' => $total, 'status' => 'completed']);
                $lockedHold?->update(['status' => 'completed']);
                CartItem::query()->where('user_id', $request->user()->id)->delete();
            }, 3);

            AuditLogger::record('transaction_success', 'low', 'Checkout committed successfully after inventory and seat records were locked.', [
                'order_reference' => $order->reference,
                'total' => $order->fresh()->total,
            ], $request);
            $this->ticketEmails->dispatch($order->fresh());
            if ($completedChallenge instanceof SecurityChallenge) {
                $this->challengeManager->consume($completedChallenge, $request);
            }
            $request->session()->forget(['pending_payment_method', 'force_demo_challenge']);

            return redirect()->route('checkout.success', $order);
        } catch (\Throwable $exception) {
            if ($hold) {
                $this->holds->release($hold->id);
            }
            $order->update(['status' => 'rolled_back', 'failure_reason' => $exception->getMessage()]);
            AuditLogger::record('transaction_rollback', 'high', 'Checkout was rolled back and inventory remained unchanged.', [
                'order_reference' => $order->reference,
                'reason' => $exception->getMessage(),
            ], $request);
            return redirect()->route('cart.index')->withErrors(['checkout' => $exception->getMessage()]);
        }
    }

    public function success(Request $request, Order $order): View
    {
        abort_unless($order->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        abort_unless($order->status === 'completed', 404);

        $order->load(['items.tickets']);

        return view('checkout.success', compact('order'));
    }

    public function receipt(Request $request, Order $order): View
    {
        abort_unless($order->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        abort_unless($order->status === 'completed', 404);
        $order->load(['user', 'items.tickets', 'threatAssessment']);

        return view('checkout.receipt', compact('order'));
    }

    public function ticketPdf(Request $request, Order $order): Response
    {
        abort_unless($order->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        abort_unless($order->status === 'completed', 404);

        return $this->ticketPdf->download($order);
    }

    private function seatMode(CartItem $cartItem): string
    {
        if (! $this->seats->enabled($cartItem->item->ticketCategory)) {
            return 'none';
        }

        if (in_array($cartItem->seat_mode, ['pending', 'auto', 'manual'], true)) {
            return $cartItem->seat_mode;
        }

        return $cartItem->selected_seats ? 'manual' : 'pending';
    }
}
