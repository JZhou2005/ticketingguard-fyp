<?php

namespace App\Services;

use App\Models\Item;
use App\Models\CheckoutHold;
use App\Models\OrderItem;
use App\Models\User;

class TicketPurchaseLimitService
{
    public const EVENT_LIMIT = 8;

    public function limitFor(Item $item): int
    {
        return max(1, (int) ($item->ticketCategory?->purchase_limit ?? 10));
    }

    public function purchasedQuantity(User $user, Item $item): int
    {
        if (! $item->ticket_category_id) {
            return 0;
        }

        return (int) OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('items', 'items.id', '=', 'order_items.item_id')
            ->where('orders.user_id', $user->id)
            ->where('orders.status', 'completed')
            ->where('items.ticket_category_id', $item->ticket_category_id)
            ->sum('order_items.quantity');
    }

    public function remainingAllowance(User $user, Item $item): int
    {
        return $this->remainingAllowanceExcludingCartItem($user, $item);
    }

    /**
     * Return the allowance after excluding one existing cart line. This is
     * used when a reserved line is being replaced or a cart quantity is
     * updated, so the line is not counted twice during validation.
     */
    public function remainingAllowanceExcludingCartItem(User $user, Item $item, ?int $cartItemId = null): int
    {
        $categoryRemaining = $this->limitFor($item)
            - $this->purchasedQuantity($user, $item)
            - $this->heldQuantity($user, $item)
            - $this->cartCategoryQuantity($user, $item, $cartItemId);
        $eventRemaining = $this->eventRemainingAllowance($user, $item, $cartItemId);

        return max(0, min($categoryRemaining, $eventRemaining));
    }

    public function eventRemainingAllowance(User $user, Item $item, ?int $cartItemId = null): int
    {
        $eventId = $this->eventIdFor($item);
        if (! $eventId) {
            return PHP_INT_MAX;
        }

        return max(0, self::EVENT_LIMIT
            - $this->purchasedEventQuantity($user, $item)
            - $this->heldEventQuantity($user, $item)
            - $this->cartEventQuantity($user, $item, $cartItemId));
    }

    public function purchasedEventQuantity(User $user, Item $item): int
    {
        $eventId = $this->eventIdFor($item);
        if (! $eventId) {
            return 0;
        }

        return (int) OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('items', 'items.id', '=', 'order_items.item_id')
            ->join('ticket_categories', 'ticket_categories.id', '=', 'items.ticket_category_id')
            ->where('orders.user_id', $user->id)
            ->where('orders.status', 'completed')
            ->where('ticket_categories.event_id', $eventId)
            ->sum('order_items.quantity');
    }

    public function heldEventQuantity(User $user, Item $item): int
    {
        $eventId = $this->eventIdFor($item);
        if (! $eventId) {
            return 0;
        }

        $holds = CheckoutHold::query()->where('user_id', $user->id)->where('status', 'pending')
            ->where('expires_at', '>', now())->get();
        $quantity = 0;
        $items = [];
        foreach ($holds as $hold) {
            foreach ($hold->lines as $line) {
                $lineItemId = (int) ($line['item_id'] ?? 0);
                if (! array_key_exists($lineItemId, $items)) {
                    $items[$lineItemId] = Item::query()->with('ticketCategory')->find($lineItemId);
                }
                if ($items[$lineItemId]?->ticketCategory?->event_id === $eventId) {
                    $quantity += (int) ($line['quantity'] ?? 0);
                }
            }
        }

        return $quantity;
    }

    public function eventMessage(): string
    {
        return 'This concert has an account limit of '.self::EVENT_LIMIT.' tickets across all categories. Previous completed purchases, active pending holds, and cart allocations count toward this limit.';
    }

    public function heldQuantity(User $user, Item $item): int
    {
        $holds = CheckoutHold::query()->where('user_id', $user->id)->where('status', 'pending')
            ->where('expires_at', '>', now())->get();
        $quantity = 0;
        foreach ($holds as $hold) {
            foreach ($hold->lines as $line) {
                $heldItem = Item::query()->find($line['item_id']);
                if ($heldItem && ($item->ticket_category_id
                    ? $heldItem->ticket_category_id === $item->ticket_category_id
                    : $heldItem->id === $item->id)) {
                    $quantity += $line['quantity'];
                }
            }
        }
        return $quantity;
    }

    private function eventIdFor(Item $item): ?int
    {
        $item->loadMissing('ticketCategory');

        return $item->ticketCategory?->event_id;
    }

    private function cartCategoryQuantity(User $user, Item $item, ?int $cartItemId = null): int
    {
        $item->loadMissing('ticketCategory');
        if (! $item->ticket_category_id) {
            return 0;
        }

        return (int) $user->cartItems()
            ->when($cartItemId, fn ($query) => $query->where('cart_items.id', '<>', $cartItemId))
            ->whereHas('item', fn ($query) => $query->where('ticket_category_id', $item->ticket_category_id))
            ->sum('quantity');
    }

    private function cartEventQuantity(User $user, Item $item, ?int $cartItemId = null): int
    {
        $eventId = $this->eventIdFor($item);
        if (! $eventId) {
            return 0;
        }

        return (int) $user->cartItems()
            ->with('item.ticketCategory')
            ->when($cartItemId, fn ($query) => $query->where('cart_items.id', '<>', $cartItemId))
            ->get()
            ->filter(fn ($cartItem): bool => $cartItem->item?->ticketCategory?->event_id === $eventId)
            ->sum('quantity');
    }

    public function message(Item $item): string
    {
        $category = $item->ticketCategory?->name ?? $item->name;

        return "The {$category} purchase limit is {$this->limitFor($item)} per customer account. Completed purchases, active pending holds, and current cart allocations count toward this limit.";
    }
}
