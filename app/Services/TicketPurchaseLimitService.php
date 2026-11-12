<?php

namespace App\Services;

use App\Models\Item;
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
        return max(0, $this->limitFor($item) - $this->purchasedQuantity($user, $item));
    }

    public function message(Item $item): string
    {
        $category = $item->ticketCategory?->name ?? $item->name;

        return "The {$category} purchase limit is {$this->limitFor($item)} per customer account. Previous completed purchases count toward this limit.";
    }
}
