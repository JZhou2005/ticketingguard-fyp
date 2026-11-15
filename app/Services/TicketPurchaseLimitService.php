<?php

namespace App\Services;

use App\Models\Item;
use App\Models\CheckoutHold;
use App\Models\OrderItem;
use App\Models\User;

class TicketPurchaseLimitService
{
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
        return max(0, $this->limitFor($item) - $this->purchasedQuantity($user, $item) - $this->heldQuantity($user, $item));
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

    public function message(Item $item): string
    {
        $category = $item->ticketCategory?->name ?? $item->name;

        return "The {$category} purchase limit is {$this->limitFor($item)} per customer account. Previous completed purchases count toward this limit.";
    }
}
