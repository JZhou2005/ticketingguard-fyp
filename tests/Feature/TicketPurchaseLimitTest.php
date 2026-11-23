<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\CheckoutHold;
use App\Models\Event;
use App\Models\Item;
use App\Models\Order;
use App\Models\SecurityChallenge;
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

    public function test_eight_ticket_limit_is_shared_across_categories_in_one_concert(): void
    {
        [$user, $firstItem, $secondItem] = $this->concertWithCategories();

        $this->actingAs($user)->post(route('cart.store', $firstItem), ['quantity' => 4])
            ->assertRedirect('/cart');
        $this->actingAs($user)->post(route('cart.store', $secondItem), ['quantity' => 4])
            ->assertRedirect('/cart');

        $this->actingAs($user)->post(route('cart.store', $secondItem), ['quantity' => 1])
            ->assertSessionHasErrors('quantity');

        $this->assertDatabaseHas('cart_items', ['item_id' => $firstItem->id, 'quantity' => 4]);
        $this->assertDatabaseHas('cart_items', ['item_id' => $secondItem->id, 'quantity' => 4]);
    }

    public function test_completed_purchases_and_active_holds_count_toward_the_concert_limit(): void
    {
        [$user, $firstItem, $secondItem] = $this->concertWithCategories();
        $order = $this->completedOrder($user);
        $order->items()->create([
            'item_id' => $firstItem->id, 'item_name' => $firstItem->name,
            'unit_price' => $firstItem->price, 'quantity' => 5, 'subtotal' => 250,
        ]);

        CartItem::create(['user_id' => $user->id, 'item_id' => $secondItem->id, 'quantity' => 4]);

        $this->actingAs($user)->post(route('checkout.process'))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('checkout');

        $user = User::factory()->create();
        [$firstItem, $secondItem] = $this->concertItemsForUser($user);
        $challenge = SecurityChallenge::create([
            'user_id' => $user->id, 'session_hash' => hash('sha256', 'hold-session'),
            'ip_address' => '127.0.0.1', 'purpose' => 'checkout', 'challenge_type' => 'drag_target',
            'target_x' => 10, 'target_y' => 10, 'nonce_hash' => hash('sha256', 'hold-nonce'),
            'expires_at' => now()->addMinutes(10),
        ]);
        CheckoutHold::create([
            'user_id' => $user->id, 'challenge_id' => $challenge->id,
            'lines' => [['item_id' => $firstItem->id, 'quantity' => 5]],
            'status' => 'pending', 'expires_at' => now()->addMinutes(10),
        ]);

        CartItem::create(['user_id' => $user->id, 'item_id' => $secondItem->id, 'quantity' => 4]);

        $this->actingAs($user)->post(route('checkout.process'))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('checkout');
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

    private function concertWithCategories(): array
    {
        $user = User::factory()->create(['role' => 'user']);
        [$firstItem, $secondItem] = $this->concertItemsForUser($user);

        return [$user, $firstItem, $secondItem];
    }

    private function concertItemsForUser(User $user): array
    {
        $venue = Venue::create(['name' => 'Shared Limit Arena', 'location' => 'Kuala Lumpur']);
        $event = Event::create([
            'venue_id' => $venue->id, 'title' => 'Shared Limit Concert',
            'starts_at' => now()->addMonth(), 'status' => 'on_sale',
        ]);
        $items = [];
        foreach (['Category A General Admission', 'Category B General Admission'] as $name) {
            $category = TicketCategory::create(['event_id' => $event->id, 'name' => $name, 'purchase_limit' => 8]);
            $items[] = Item::create([
                'ticket_category_id' => $category->id, 'name' => $name,
                'price' => 50, 'stock' => 20, 'is_active' => true,
            ]);
        }

        return $items;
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
