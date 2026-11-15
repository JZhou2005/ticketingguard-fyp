<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\CheckoutHold;
use App\Models\Item;
use App\Services\AuditLogger;
use App\Services\CheckoutHoldService;
use App\Services\TicketPurchaseLimitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(private readonly TicketPurchaseLimitService $purchaseLimits, private readonly CheckoutHoldService $holds) {}

    public function index(Request $request): View
    {
        $this->holds->releaseExpired();
        $cartItems = $request->user()->cartItems()->with('item.ticketCategory.event.venue')->get();
        $limits = $cartItems->mapWithKeys(function (CartItem $cartItem) use ($request): array {
            $cartItem->item->loadMissing('ticketCategory');

            return [$cartItem->item_id => [
                'limit' => $this->purchaseLimits->limitFor($cartItem->item),
                'purchased' => $this->purchaseLimits->purchasedQuantity($request->user(), $cartItem->item),
                'remaining' => $this->purchaseLimits->remainingAllowance($request->user(), $cartItem->item),
            ]];
        });
        return view('cart.index', [
            'cartItems' => $cartItems,
            'limits' => $limits,
            'total' => $cartItems->sum(fn (CartItem $cartItem) => $cartItem->quantity * (float) $cartItem->item->price),
            'pendingHold' => CheckoutHold::query()->where('user_id', $request->user()->id)
                ->where('status', 'pending')->where('expires_at', '>', now())->first(),
        ]);
    }

    public function store(Request $request, Item $item): RedirectResponse
    {
        if ($this->hasPendingHold($request)) {
            return redirect()->route('pending.index')->withErrors(['cart' => 'Finish or release your pending allocation before changing the cart.']);
        }
        abort_unless($item->is_active, 404);
        $item->loadMissing('ticketCategory');
        $limit = $this->purchaseLimits->limitFor($item);
        $validated = $request->validate(['quantity' => ['required', 'integer', 'min:1', "max:{$limit}"]]);
        if ($item->stock < $validated['quantity']) {
            return back()->withErrors(['quantity' => 'The requested quantity is not currently available.']);
        }

        $cartItem = CartItem::firstOrNew(['user_id' => $request->user()->id, 'item_id' => $item->id]);
        $newQuantity = ($cartItem->exists ? $cartItem->quantity : 0) + $validated['quantity'];
        $remaining = $this->purchaseLimits->remainingAllowance($request->user(), $item);
        if ($newQuantity > $remaining) {
            return back()->withErrors(['quantity' => $this->purchaseLimits->message($item)." You may currently place {$remaining} in your cart."]);
        }
        $cartItem->quantity = $newQuantity;
        $cartItem->save();
        AuditLogger::record('cart_updated', 'low', 'An item was added to the cart.', [
            'item_id' => $item->id,
            'quantity' => $cartItem->quantity,
        ], $request);
        $request->session()->put('force_demo_challenge', $request->boolean('demo_challenge'));
        return redirect()->route('cart.index')->with(
            'success',
            "{$item->name} was added to your cart. Review your selection below before checkout."
        );
    }

    public function update(Request $request, CartItem $cartItem): RedirectResponse
    {
        if ($this->hasPendingHold($request)) {
            return redirect()->route('pending.index')->withErrors(['cart' => 'Finish or release your pending allocation before changing the cart.']);
        }
        abort_unless($cartItem->user_id === $request->user()->id, 403);
        $cartItem->loadMissing('item.ticketCategory');
        $limit = $this->purchaseLimits->limitFor($cartItem->item);
        $validated = $request->validate(['quantity' => ['required', 'integer', 'min:1', "max:{$limit}"]]);
        $remaining = $this->purchaseLimits->remainingAllowance($request->user(), $cartItem->item);
        if ($validated['quantity'] > $remaining) {
            return back()->withErrors(['quantity' => $this->purchaseLimits->message($cartItem->item)." You may currently place {$remaining} in your cart."]);
        }
        $cartItem->update($validated);
        return back()->with('success', 'Cart quantity updated.');
    }

    public function destroy(Request $request, CartItem $cartItem): RedirectResponse
    {
        if ($this->hasPendingHold($request)) {
            return redirect()->route('pending.index')->withErrors(['cart' => 'Finish or release your pending allocation before changing the cart.']);
        }
        abort_unless($cartItem->user_id === $request->user()->id, 403);
        $cartItem->delete();
        return back()->with('success', 'Item removed from the cart.');
    }

    private function hasPendingHold(Request $request): bool
    {
        $this->holds->releaseExpired();
        return CheckoutHold::query()->where('user_id', $request->user()->id)
            ->where('status', 'pending')->where('expires_at', '>', now())->exists();
    }
}
