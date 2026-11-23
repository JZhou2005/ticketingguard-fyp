<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Item;
use App\Services\TicketPurchaseLimitService;
use App\Services\SeatAvailabilityService;
use App\Services\CheckoutHoldService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function __construct(private readonly TicketPurchaseLimitService $purchaseLimits, private readonly CheckoutHoldService $holds, private readonly SeatAvailabilityService $seats) {}

    public function index(Request $request): View
    {
        $this->holds->releaseExpired();
        $filter = in_array($request->query('sale'), ['on_sale', 'presale'], true)
            ? $request->query('sale')
            : 'all';

        $events = Event::query()
            ->with(['venue', 'ticketCategories.item'])
            ->whereHas('ticketCategories.item')
            ->whereIn('status', ['on_sale', 'draft', 'sold_out'])
            ->when($filter === 'on_sale', fn ($query) => $query->where('status', 'on_sale'))
            ->when($filter === 'presale', fn ($query) => $query->where('status', 'draft'))
            ->orderBy('starts_at')
            ->get();

        $events->each(function (Event $event): void {
            $event->ticketCategories->each(function ($category): void {
                if (! $category->item) {
                    return;
                }

                $category->item->purchase_limit = $this->purchaseLimits->limitFor($category->item);
                $category->item->already_purchased = $this->purchaseLimits->purchasedQuantity(auth()->user(), $category->item);
                $category->item->remaining_purchase_allowance = $this->purchaseLimits->remainingAllowance(auth()->user(), $category->item);
            });
        });

        return view('items.index', [
            'events' => $events,
            'filter' => $filter,
            'recentOrders' => auth()->user()->orders()->latest()->limit(5)->get(),
        ]);
    }

    public function show(Item $item): View
    {
        $this->holds->releaseExpired();
        $item->refresh();
        abort_unless($item->is_active, 404);

        $item->load('ticketCategory.event.venue');
        $item->purchase_limit = $this->purchaseLimits->limitFor($item);
        $item->already_purchased = $this->purchaseLimits->purchasedQuantity(auth()->user(), $item);
        $currentCartItemId = auth()->user()->cartItems()->where('item_id', $item->id)->value('id');
        $item->remaining_purchase_allowance = $this->seats->enabled($item->ticketCategory)
            ? $this->purchaseLimits->remainingAllowanceExcludingCartItem(auth()->user(), $item, $currentCartItemId)
            : $this->purchaseLimits->remainingAllowance(auth()->user(), $item);

        if (! $item->ticketCategory) {
            return view('items.standalone', compact('item'));
        }

        $eventItems = $item->ticketCategory->event->ticketCategories()
            ->with('item')
            ->get()
            ->pluck('item')
            ->filter(fn (?Item $eventItem): bool => $eventItem?->is_active === true)
            ->values();

        $eventItems->each(function (Item $eventItem): void {
            $eventItem->loadMissing('ticketCategory');
            $eventItem->purchase_limit = $this->purchaseLimits->limitFor($eventItem);
            $eventItem->already_purchased = $this->purchaseLimits->purchasedQuantity(auth()->user(), $eventItem);
            $eventCartItemId = auth()->user()->cartItems()->where('item_id', $eventItem->id)->value('id');
            $eventItem->remaining_purchase_allowance = $this->seats->enabled($eventItem->ticketCategory)
                ? $this->purchaseLimits->remainingAllowanceExcludingCartItem(auth()->user(), $eventItem, $eventCartItemId)
                : $this->purchaseLimits->remainingAllowance(auth()->user(), $eventItem);
            $eventItem->seat_selection_enabled = $this->seats->enabled($eventItem->ticketCategory);
            $eventItem->seat_exact_selection_enabled = $eventItem->seat_selection_enabled
                && $this->seats->hasVerifiedLayout($eventItem->ticketCategory);
        });

        $categoryMaps = $eventItems->mapWithKeys(function (Item $eventItem): array {
            return [$eventItem->ticket_category_id => $this->seats->mapFor($eventItem->ticketCategory)];
        });

        return view('items.show', [
            'item' => $item,
            'eventItems' => $eventItems,
            'seatMap' => $this->seats->mapFor($item->ticketCategory),
            'categoryMaps' => $categoryMaps,
        ]);
    }
}
