<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Item;
use App\Models\Order;
use App\Models\SecurityChallenge;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Services\AuditLogger;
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
    ) {}

    public function store(Request $request): RedirectResponse
    {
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

            AuditLogger::record('challenge_issued', 'medium', 'Checkout was paused for a server-bound verification challenge.', [
                'challenge_id' => $challenge->id,
                'assessment_id' => $assessmentId,
                'demo_requested' => $request->boolean('demo_challenge'),
            ], $request);

            return redirect()->route('security.challenge.show', $challenge);
        }

        $order = Order::create([
            'reference' => (string) Str::uuid(),
            'user_id' => $request->user()->id,
            'total' => 0,
            'payment_method' => $paymentMethod,
            'status' => 'processing',
            'ip_address' => $request->ip(),
        ]);

        try {
            DB::transaction(function () use ($cartItems, $order, $request): void {
                $total = 0;
                $pendingByLimitGroup = [];
                foreach ($cartItems as $cartItem) {
                    $item = Item::query()->lockForUpdate()->findOrFail($cartItem->item_id);
                    if ($item->ticket_category_id) {
                        $category = TicketCategory::query()->lockForUpdate()->findOrFail($item->ticket_category_id);
                        $item->setRelation('ticketCategory', $category);
                    }
                    if (! $item->is_active || $item->stock < $cartItem->quantity) {
                        throw new RuntimeException("Insufficient stock for {$item->name}.");
                    }

                    $limitGroup = $item->ticket_category_id ? "category:{$item->ticket_category_id}" : "item:{$item->id}";
                    $pendingQuantity = $pendingByLimitGroup[$limitGroup] ?? 0;
                    $purchasedQuantity = $this->purchaseLimits->purchasedQuantity($request->user(), $item);
                    $purchaseLimit = $this->purchaseLimits->limitFor($item);
                    if ($purchasedQuantity + $pendingQuantity + $cartItem->quantity > $purchaseLimit) {
                        throw new RuntimeException($this->purchaseLimits->message($item));
                    }
                    $pendingByLimitGroup[$limitGroup] = $pendingQuantity + $cartItem->quantity;

                    $subtotal = (float) $item->price * $cartItem->quantity;
                    $item->decrement('stock', $cartItem->quantity);
                    $orderItem = $order->items()->create([
                        'item_id' => $item->id,
                        'item_name' => $item->name,
                        'unit_price' => $item->price,
                        'quantity' => $cartItem->quantity,
                        'subtotal' => $subtotal,
                    ]);
                    for ($ticketNumber = 0; $ticketNumber < $cartItem->quantity; $ticketNumber++) {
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
