<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\Event;
use App\Models\Item;
use App\Models\Order;
use App\Models\TicketCategory;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TicketPurchaseLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_and_cart_enforce_category_limit(): void
    {
        [$user, $item] = $this->ticketWithLimit(4);

        $this->actingAs($user)->get('/items')
            ->assertOk()
            ->assertSee('Limit 4 per account')
            ->assertSee('max="4"', false);

        $this->post(route('cart.store', $item), ['quantity' => 5])
            ->assertSessionHasErrors('quantity');
        $this->assertDatabaseMissing('cart_items', ['user_id' => $user->id, 'item_id' => $item->id]);

        $this->post(route('cart.store', $item), ['quantity' => 4])
            ->assertRedirect('/cart');
        $this->assertDatabaseHas('cart_items', ['user_id' => $user->id, 'item_id' => $item->id, 'quantity' => 4]);
    }

    public function test_previous_completed_orders_count_toward_account_limit(): void
    {
        [$user, $item] = $this->ticketWithLimit(4);
        $order = $this->completedOrder($user);
        $order->items()->create([
            'item_id' => $item->id,
            'item_name' => $item->name,
            'unit_price' => $item->price,
            'quantity' => 3,
            'subtotal' => 150,
        ]);

        $this->actingAs($user)->post(route('cart.store', $item), ['quantity' => 2])
            ->assertSessionHasErrors('quantity');
        $this->post(route('cart.store', $item), ['quantity' => 1])
            ->assertRedirect('/cart');
    }

    public function test_checkout_rechecks_limit_when_cart_data_is_tampered_with(): void
    {
        [$user, $item] = $this->ticketWithLimit(4);
        CartItem::create(['user_id' => $user->id, 'item_id' => $item->id, 'quantity' => 5]);

        $this->actingAs($user)->post('/checkout')->assertRedirect('/cart');

        $this->assertSame(20, $item->fresh()->stock);
        $this->assertSame('rolled_back', Order::firstOrFail()->status);
        $this->assertDatabaseMissing('tickets', ['user_id' => $user->id]);
    }

    public function test_only_administrator_can_change_organizer_limit(): void
    {
        [$user, $item, $category] = $this->ticketWithLimit(4);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($user)->put(route('admin.ticket-limits.update', $category), ['purchase_limit' => 6])
            ->assertForbidden();
        $this->actingAs($admin)->put(route('admin.ticket-limits.update', $category), ['purchase_limit' => 6])
            ->assertRedirect();

        $this->assertSame(6, $category->fresh()->purchase_limit);
        $this->assertDatabaseHas('security_events', ['event_type' => 'ticket_limit_updated']);
    }

    private function ticketWithLimit(int $limit): array
    {
        $user = User::factory()->create(['role' => 'user']);
        $venue = Venue::create(['name' => 'Test Venue', 'location' => 'Kuala Lumpur']);
        $event = Event::create([
            'venue_id' => $venue->id,
            'title' => 'Limit Test Concert',
            'starts_at' => now()->addMonth(),
            'status' => 'on_sale',
        ]);
        $category = TicketCategory::create([
            'event_id' => $event->id,
            'name' => 'VIP',
            'purchase_limit' => $limit,
        ]);
        $item = Item::create([
            'ticket_category_id' => $category->id,
            'name' => 'VIP Ticket',
            'price' => 50,
            'stock' => 20,
            'is_active' => true,
        ]);

        return [$user, $item, $category];
    }

    private function completedOrder(User $user): Order
    {
        return Order::create([
            'reference' => (string) Str::uuid(),
            'user_id' => $user->id,
            'total' => 150,
            'status' => 'completed',
            'ip_address' => '127.0.0.1',
        ]);
    }
}
