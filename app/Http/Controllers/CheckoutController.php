<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\CheckoutHold;
use App\Models\Item;
use App\Models\Order;
use App\Models\SecurityChallenge;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Services\AuditLogger;
use App\Services\ClientAddress;
use App\Services\CheckoutHoldService;
use App\Services\SecurityChallengeManager;
use App\Services\TicketPurchaseLimitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $this->holds->releaseExpired();
        $paymentMethod = $request->input('payment_method')
            ?: $request->session()->get('pending_payment_method')
            ?: 'demo_gateway';
        if (! in_array($paymentMethod, ['tng', 'boost', 'fpx', 'card', 'demo_gateway'], true)) {
            return redirect()->route('cart.index')->withErrors(['payment_method' => 'Choose a supported payment simulation method.']);
        }

        $cartItems = $request->user()->cartItems()->with('item.ticketCategory')->orderBy('item_id')->get();
        if ($cartItems->isEmpty()) {
            return redirect()->route('cart.index')->withErrors(['cart' => 'Your cart is empty.']);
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

        $order = Order::create([
            'reference' => (string) Str::uuid(),
            'user_id' => $request->user()->id,
            'total' => 0,
            'payment_method' => $paymentMethod,
            'status' => 'processing',
            'ip_address' => ClientAddress::ip($request),
        ]);

        try {
            DB::transaction(function () use ($cartItems, $order, $request, $hold): void {
                $lockedHold = $hold ? CheckoutHold::query()->lockForUpdate()->findOrFail($hold->id) : null;
                if ($lockedHold && ($lockedHold->status !== 'pending' || $lockedHold->expires_at->isPast())) {
                    throw new RuntimeException('Your pending allocation expired. Start checkout again.');
                }
                $total = 0;
                $pendingByLimitGroup = [];
                $lines = $lockedHold?->lines ?? $cartItems->map(fn ($cartItem) => [
                    'item_id' => $cartItem->item_id, 'quantity' => $cartItem->quantity,
                ])->all();
                foreach ($lines as $line) {
                    $item = Item::query()->lockForUpdate()->findOrFail($line['item_id']);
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

                    $unitPrice = $lockedHold ? (float) $line['unit_price'] : (float) $item->price;
                    $subtotal = $unitPrice * $line['quantity'];
                    if (! $lockedHold) {
                        $item->decrement('stock', $line['quantity']);
                    }
                    $orderItem = $order->items()->create([
                        'item_id' => $item->id,
                        'item_name' => $item->name,
                        'unit_price' => $unitPrice,
                        'quantity' => $line['quantity'],
                        'subtotal' => $subtotal,
                    ]);
                    for ($ticketNumber = 0; $ticketNumber < $line['quantity']; $ticketNumber++) {
                        $ticketId = (string) Str::uuid();
                        Ticket::create([
                            'id' => $ticketId,
                            'order_item_id' => $orderItem->id,
                            'user_id' => $request->user()->id,
                            'verification_hash' => hash_hmac('sha256', $ticketId.'|'.$order->reference.'|'.$request->user()->id, (string) config('app.key')),
                            'status' => 'valid',
                            'issued_at' => now(),
                        ]);
                    }
                    $total += $subtotal;
                }
                $order->update(['total' => $total, 'status' => 'completed']);
                $lockedHold?->update(['status' => 'completed']);
                CartItem::query()->where('user_id', $request->user()->id)->delete();
            }, 3);

            AuditLogger::record('transaction_success', 'low', 'Checkout committed successfully after inventory records were locked.', [
                'order_reference' => $order->reference,
                'total' => $order->fresh()->total,
            ], $request);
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
}
