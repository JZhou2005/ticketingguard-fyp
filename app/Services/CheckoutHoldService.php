<?php

namespace App\Services;

use App\Models\CheckoutHold;
use App\Models\EventSeat;
use App\Models\Item;
use App\Models\SecurityChallenge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CheckoutHoldService
{
    public function __construct(private readonly TicketPurchaseLimitService $limits, private readonly SeatAvailabilityService $seats) {}

    public function releaseExpired(): void
    {
        // Safe to run from page requests or the scheduler. A row is released once.
        CheckoutHold::query()->where('status', 'pending')->where('expires_at', '<=', now())
            ->pluck('id')->each(fn ($id) => $this->release((int) $id));
    }

    public function release(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $hold = CheckoutHold::query()->lockForUpdate()->find($id);
            if (! $hold || $hold->status !== 'pending') {
                return;
            }
            foreach ($hold->lines as $line) {
                Item::query()->whereKey($line['item_id'])->increment('stock', $line['quantity']);
            }
            $this->seats->releaseHold((string) $hold->challenge_id);
            $hold->update(['status' => 'expired']);
            $hold->challenge()->whereNull('completed_at')->update(['expires_at' => now()]);
        }, 3);
    }

    public function reserve(User $user, SecurityChallenge $challenge, iterable $cartItems): CheckoutHold
    {
        $this->releaseExpired();
        return DB::transaction(function () use ($user, $challenge, $cartItems): CheckoutHold {
            // Serialise reservations for one account as well as inventory changes.
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $existing = CheckoutHold::query()->where('user_id', $user->id)
                ->where('status', 'pending')->where('expires_at', '>', now())
                ->lockForUpdate()->latest()->first();
            if ($existing) {
                if ($existing->challenge->session_hash !== $challenge->session_hash) {
                    throw new RuntimeException('You already have a pending allocation in another session. Finish or release it first.');
                }
                if ($existing->challenge_id !== $challenge->id) {
                    // A retry creates a new challenge, but the same pending
                    // hold must keep ownership of its already-held seats.
                    // Move the token atomically so finalisation and expiry
                    // can still find those exact rows.
                    $oldHoldToken = (string) $existing->challenge_id;
                    EventSeat::query()
                        ->where('status', 'held')
                        ->where('hold_token', $oldHoldToken)
                        ->lockForUpdate()
                        ->get();
                    EventSeat::query()
                        ->where('status', 'held')
                        ->where('hold_token', $oldHoldToken)
                        ->update([
                            'hold_token' => (string) $challenge->id,
                            'hold_expires_at' => $existing->expires_at,
                            'updated_at' => now(),
                        ]);
                    $existing->update(['challenge_id' => $challenge->id]);
                }
                return $existing;
            }

            $lines = [];
            $pendingByGroup = [];
            $pendingByEvent = [];
            foreach ($cartItems as $cartItem) {
                $item = Item::query()->with('ticketCategory')->lockForUpdate()->findOrFail($cartItem->item_id);
                if (! $item->is_active || $item->stock < $cartItem->quantity) {
                    throw new RuntimeException("Insufficient stock for {$item->name}.");
                }
                $group = $item->ticket_category_id ? "category:{$item->ticket_category_id}" : "item:{$item->id}";
                $pendingByGroup[$group] = ($pendingByGroup[$group] ?? 0) + $cartItem->quantity;
                if ($this->limits->purchasedQuantity($user, $item) + $this->limits->heldQuantity($user, $item) + $pendingByGroup[$group] > $this->limits->limitFor($item)) {
                    throw new RuntimeException($this->limits->message($item));
                }
                $eventId = $item->ticketCategory?->event_id;
                if ($eventId) {
                    $pendingByEvent[$eventId] = ($pendingByEvent[$eventId] ?? 0) + $cartItem->quantity;
                    if ($this->limits->purchasedEventQuantity($user, $item)
                        + $this->limits->heldEventQuantity($user, $item)
                        + $pendingByEvent[$eventId] > TicketPurchaseLimitService::EVENT_LIMIT) {
                        throw new RuntimeException($this->limits->eventMessage());
                    }
                }
                $item->decrement('stock', $cartItem->quantity);
                $selectedSeats = $this->seats->enabled($item->ticketCategory) && $this->seats->hasVerifiedLayout($item->ticketCategory)
                    ? $this->seats->reserveLocationsForHold(
                        $item->ticketCategory,
                        $cartItem->selected_seats ?? [],
                        $cartItem->seat_section,
                        (int) $cartItem->quantity,
                        (string) $challenge->id,
                        now()->addMinutes(10),
                    )
                    : [];
                $selectedLocations = $selectedSeats;
                $seatFee = count($cartItem->selected_seats ?? []) > 0
                    ? count($selectedLocations) * (float) $item->ticketCategory?->seat_selection_fee
                    : 0;
                $lines[] = ['item_id' => $item->id, 'item_name' => $item->name,
                    'unit_price' => $item->price, 'quantity' => $cartItem->quantity,
                    'selected_section' => $cartItem->seat_section,
                    'selected_seats' => array_column($selectedLocations, 'seat'),
                    'selected_locations' => $selectedLocations,
                    'seat_fee' => $seatFee];
            }
            if ($lines === []) {
                throw new RuntimeException('Your cart is empty.');
            }
            return CheckoutHold::create([
                'user_id' => $user->id, 'challenge_id' => $challenge->id,
                'lines' => $lines, 'status' => 'pending', 'expires_at' => now()->addMinutes(10),
            ]);
        }, 3);
    }
}
