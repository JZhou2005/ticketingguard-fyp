<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\CheckoutHold;
use App\Models\EventSeat;
use App\Models\Item;
use App\Services\AuditLogger;
use App\Services\CheckoutHoldService;
use App\Services\TicketPurchaseLimitService;
use App\Services\SeatAvailabilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(private readonly TicketPurchaseLimitService $purchaseLimits, private readonly CheckoutHoldService $holds, private readonly SeatAvailabilityService $seats) {}

    public function index(Request $request): View
    {
        $this->holds->releaseExpired();
        $cartItems = $request->user()->cartItems()->with('item.ticketCategory.event.venue')->get();
        $limits = $cartItems->mapWithKeys(function (CartItem $cartItem) use ($request): array {
            $cartItem->item->loadMissing('ticketCategory');

            return [$cartItem->item_id => [
                'limit' => $this->purchaseLimits->limitFor($cartItem->item),
                'purchased' => $this->purchaseLimits->purchasedQuantity($request->user(), $cartItem->item),
                'remaining' => $this->purchaseLimits->remainingAllowanceExcludingCartItem($request->user(), $cartItem->item, $cartItem->id),
            ]];
        });
        $seatMaps = $cartItems->mapWithKeys(function (CartItem $cartItem): array {
            $cartItem->item->loadMissing('ticketCategory');

            return [$cartItem->id => $this->seats->mapFor($cartItem->item->ticketCategory)];
        });
        $seatStates = $cartItems->mapWithKeys(function (CartItem $cartItem): array {
            return [$cartItem->id => [
                'mode' => $this->seatMode($cartItem),
                'selected' => array_values($cartItem->selected_seats ?? []),
                'locations' => array_values($cartItem->selected_locations ?? []),
            ]];
        });
        $needsSeats = $cartItems->contains(function (CartItem $cartItem) use ($seatStates): bool {
            if (! $this->seats->enabled($cartItem->item->ticketCategory)) {
                return false;
            }

            if (! $this->seats->hasVerifiedLayout($cartItem->item->ticketCategory)) {
                return ($seatStates[$cartItem->id]['mode'] ?? 'pending') !== 'auto';
            }

            $mode = $seatStates[$cartItem->id]['mode'];
            return ! in_array($mode, ['auto', 'manual'], true)
                || ($mode === 'manual' && count($seatStates[$cartItem->id]['selected']) !== (int) $cartItem->quantity);
        });
        return view('cart.index', [
            'cartItems' => $cartItems,
            'limits' => $limits,
            'seatMaps' => $seatMaps,
            'seatStates' => $seatStates,
            'needsSeats' => $needsSeats,
            'total' => $cartItems->sum(fn (CartItem $cartItem) => $this->lineTotal($cartItem)),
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
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', "max:{$limit}"],
            'choose_seats' => ['nullable', 'boolean'],
            'seat_labels' => ['nullable', 'array'],
            'seat_labels.*' => ['string', 'max:20'],
            'seat_section' => ['nullable', 'string', 'max:40'],
        ]);
        if ($item->stock < $validated['quantity']) {
            return back()->withErrors(['quantity' => 'The requested quantity is not currently available.']);
        }

        $cartItem = CartItem::firstOrNew(['user_id' => $request->user()->id, 'item_id' => $item->id]);
        $seatLabels = $this->seats->normalizeLabels($validated['seat_labels'] ?? []);
        $seatEnabled = $this->seats->enabled($item->ticketCategory);
        $locations = [];
        if ($seatEnabled && ($validated['choose_seats'] ?? false)) {
            try {
                $seatSection = $validated['seat_section'] ?? $this->singleConfiguredSection($item->ticketCategory);
                $locations = $this->seats->validateRequestedSeats($item->ticketCategory, $seatSection, $seatLabels, (int) $validated['quantity']);
                $seatLabels = array_column($locations, 'seat');
            } catch (\RuntimeException $exception) {
                return back()->withErrors(['seat_labels' => $exception->getMessage()])->withInput();
            }
        }
        $newQuantity = $seatEnabled ? (int) $validated['quantity'] : (($cartItem->exists ? $cartItem->quantity : 0) + $validated['quantity']);
        $excludeCartItemId = $seatEnabled && $cartItem->exists ? $cartItem->id : null;
        $remaining = $this->purchaseLimits->remainingAllowanceExcludingCartItem($request->user(), $item, $excludeCartItemId);
        $quantityToValidate = $seatEnabled ? $newQuantity : (int) $validated['quantity'];
        if ($quantityToValidate > $remaining) {
            $message = $quantityToValidate > $this->purchaseLimits->eventRemainingAllowance($request->user(), $item, $excludeCartItemId)
                ? $this->purchaseLimits->eventMessage()
                : $this->purchaseLimits->message($item);

            return back()->withErrors(['quantity' => $message." You may currently place {$remaining} in your cart."]);
        }
        $cartItem->quantity = $newQuantity;
        $legacySeatControls = $request->has('choose_seats') || $request->has('seat_labels');
        $cartItem->selected_seats = $seatEnabled && $legacySeatControls && ($validated['choose_seats'] ?? false) ? $seatLabels : null;
        $cartItem->seat_mode = ! $seatEnabled ? 'none' : (! $this->seats->hasVerifiedLayout($item->ticketCategory) ? 'auto' : ($legacySeatControls
            ? (($validated['choose_seats'] ?? false) ? 'manual' : 'auto')
            : 'pending'));
        $cartItem->seat_section = $cartItem->seat_mode === 'manual' ? ($locations[0]['section'] ?? null) : null;
        $cartItem->selected_locations = $cartItem->seat_mode === 'manual' ? $locations : null;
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
        $remaining = $this->purchaseLimits->remainingAllowanceExcludingCartItem($request->user(), $cartItem->item, $cartItem->id);
        if ($validated['quantity'] > $remaining) {
            $message = $validated['quantity'] > $this->purchaseLimits->eventRemainingAllowance($request->user(), $cartItem->item, $cartItem->id)
                ? $this->purchaseLimits->eventMessage()
                : $this->purchaseLimits->message($cartItem->item);

            return back()->withErrors(['quantity' => $message." You may currently place {$remaining} in your cart."]);
        }
        $category = $cartItem->item->ticketCategory;
        $seatEnabled = $this->seats->enabled($category);
        $verifiedSeatMap = $this->seats->hasVerifiedLayout($category);
        $hasMatchingSeats = $cartItem->selected_seats && count($cartItem->selected_seats) === (int) $validated['quantity'];

        $cartItem->update([
            'quantity' => $validated['quantity'],
            'selected_seats' => $hasMatchingSeats
                ? $cartItem->selected_seats : null,
            'selected_locations' => $cartItem->selected_locations && count($cartItem->selected_locations) === (int) $validated['quantity']
                ? $cartItem->selected_locations : null,
            'seat_mode' => ! $seatEnabled
                ? 'none'
                : (! $verifiedSeatMap
                    ? 'auto'
                    : ($hasMatchingSeats ? $this->seatMode($cartItem) : 'pending')),
            'seat_section' => $hasMatchingSeats
                ? $cartItem->seat_section : null,
        ]);
        return back()->with('success', 'Cart quantity updated.');
    }

    public function updateSeats(Request $request, CartItem $cartItem): RedirectResponse|JsonResponse
    {
        if ($this->hasPendingHold($request)) {
            return redirect()->route('pending.index')->withErrors(['cart' => 'Finish or release your pending allocation before changing seats.']);
        }

        abort_unless($cartItem->user_id === $request->user()->id, 403);
        $cartItem->loadMissing('item.ticketCategory');
        $validated = $request->validate([
            'seat_mode' => ['required', 'in:pending,auto,manual'],
            'seat_section' => ['nullable', 'string', 'max:40'],
            'seat_labels' => ['nullable', 'array'],
            'seat_labels.*' => ['string', 'max:20'],
        ]);

        if (! $this->seats->enabled($cartItem->item->ticketCategory)) {
            $cartItem->update(['seat_mode' => 'none', 'seat_section' => null, 'selected_seats' => null]);
            return $this->seatUpdated($request, $cartItem, 'This ticket category does not use individual seats.');
        }

        if (! $this->seats->hasVerifiedLayout($cartItem->item->ticketCategory)) {
            if ($validated['seat_mode'] !== 'auto') {
                return $this->seatError($request, 'Exact seat selection is unavailable because this event map is illustrative. Automatic reserved allocation is available until the organiser supplies verified section and seat data for this event.');
            }
            $cartItem->update(['seat_mode' => 'auto', 'seat_section' => null, 'selected_seats' => null, 'selected_locations' => null]);
            return $this->seatUpdated($request, $cartItem, 'Automatic reserved allocation selected. The exact section, row and seat are not configured for this event.');
        }

        $mode = $validated['seat_mode'];
        $labels = $this->seats->normalizeLabels($validated['seat_labels'] ?? []);
        if ($mode === 'pending') {
            $cartItem->update(['seat_mode' => 'pending', 'seat_section' => null, 'selected_seats' => null, 'selected_locations' => null]);
            return $this->seatUpdated($request, $cartItem, 'Choose seats or select automatic assignment before payment.');
        }

        if ($mode === 'auto') {
            $section = $this->seats->normalizeSection($validated['seat_section'] ?? null);
            if ($section && ! collect($this->seats->configuredSections($cartItem->item->ticketCategory))->contains(fn (array $configured): bool => $configured['label'] === $section)) {
                return $this->seatError($request, 'That section is not configured for this ticket category.');
            }
            $cartItem->update(['seat_mode' => 'auto', 'seat_section' => $section, 'selected_seats' => null, 'selected_locations' => null]);
            return $this->seatUpdated($request, $cartItem, $section
                ? "Best available seats will be assigned within section {$section}."
                : 'Best available seats will be assigned together during protected checkout.');
        }

        try {
            $locations = $this->seats->validateRequestedSeats(
                $cartItem->item->ticketCategory,
                $validated['seat_section'] ?? null,
                $labels,
                (int) $cartItem->quantity,
            );
            $labels = array_column($locations, 'seat');
        } catch (\RuntimeException $exception) {
            return $this->seatError($request, $exception->getMessage());
        }

        $this->seats->releaseExpired($cartItem->item->ticketCategory->event_id);
        $available = EventSeat::query()
            ->where('event_id', $cartItem->item->ticketCategory->event_id)
            ->where('ticket_category_id', $cartItem->item->ticketCategory->id)
            ->where('section_label', $locations[0]['section'] ?? null)
            ->whereIn('seat_label', $labels)
            ->get();
        if ($available->count() !== count($labels) || $available->contains(fn (EventSeat $seat): bool => $seat->status !== 'available')) {
            return $this->seatError($request, 'One or more selected seats are no longer available. Please choose again.', 409);
        }

        $cartItem->update([
            'seat_mode' => 'manual',
            'seat_section' => $locations[0]['section'] ?? null,
            'selected_seats' => $labels,
            'selected_locations' => $locations,
        ]);

        return $this->seatUpdated($request, $cartItem, 'Seats saved. They will be locked again at checkout.');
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

    private function lineTotal(CartItem $cartItem): float
    {
        $cartItem->item->loadMissing('ticketCategory');
        $seatFee = $this->seatMode($cartItem) === 'manual' && ($cartItem->selected_locations ?: $cartItem->selected_seats)
            ? count($cartItem->selected_locations ?: $cartItem->selected_seats) * (float) $cartItem->item->ticketCategory?->seat_selection_fee
            : 0;

        return ($cartItem->quantity * (float) $cartItem->item->price) + $seatFee;
    }

    private function seatMode(CartItem $cartItem): string
    {
        $cartItem->item->loadMissing('ticketCategory');
        if (! $this->seats->enabled($cartItem->item->ticketCategory)) {
            return 'none';
        }

        if (in_array($cartItem->seat_mode, ['pending', 'auto', 'manual'], true)) {
            return $cartItem->seat_mode;
        }

        return $cartItem->selected_seats ? 'manual' : 'pending';
    }

    private function singleConfiguredSection($category): ?string
    {
        $sections = $this->seats->configuredSections($category);

        return count($sections) === 1 ? $sections[0]['label'] : null;
    }

    private function seatUpdated(Request $request, CartItem $cartItem, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'seat_mode' => $cartItem->seat_mode,
                'seat_section' => $cartItem->seat_section,
                'selected_seats' => $cartItem->selected_seats ?? [],
                'selected_locations' => $cartItem->selected_locations ?? [],
            ]);
        }

        return back()->with('success', $message);
    }

    private function seatError(Request $request, string $message, int $status = 422): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $status);
        }

        return back()->withErrors(['seat_labels' => $message])->withInput();
    }
}
