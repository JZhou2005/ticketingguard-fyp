<?php

namespace App\Services;

use App\Models\CheckoutHold;
use App\Models\Item;
use App\Models\SecurityChallenge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CheckoutHoldService
{
    public function __construct(private readonly TicketPurchaseLimitService $limits) {}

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
                    $existing->update(['challenge_id' => $challenge->id]);
                }
                return $existing;
            }

            $lines = [];
            $pendingByGroup = [];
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
                $item->decrement('stock', $cartItem->quantity);
                $lines[] = ['item_id' => $item->id, 'item_name' => $item->name,
                    'unit_price' => $item->price, 'quantity' => $cartItem->quantity];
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
