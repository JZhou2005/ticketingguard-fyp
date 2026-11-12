<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\Item;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionLockingTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_commits_order_and_decrements_inventory(): void
    {
        $user = User::factory()->create();
        $item = Item::create(['name' => 'Last Ticket', 'price' => 50, 'stock' => 1, 'is_active' => true]);
        CartItem::create(['user_id' => $user->id, 'item_id' => $item->id, 'quantity' => 1]);
        $response = $this->actingAs($user)->post('/checkout', ['payment_method' => 'fpx']);
        $this->assertSame(0, $item->fresh()->stock);
        $this->assertDatabaseHas('orders', ['user_id' => $user->id, 'status' => 'completed', 'payment_method' => 'fpx']);
        $this->assertDatabaseMissing('cart_items', ['user_id' => $user->id]);
        $this->assertDatabaseHas('security_events', ['event_type' => 'transaction_success']);
        $this->assertDatabaseHas('tickets', ['user_id' => $user->id, 'status' => 'valid']);
        $response->assertRedirect(route('checkout.success', Order::firstOrFail()));
        $this->actingAs($user)->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('Your tickets are ready!')
            ->assertSee('Ticket purchase successful!');
    }

    public function test_unavailable_inventory_rolls_back_without_negative_stock(): void
    {
        $user = User::factory()->create();
        $item = Item::create(['name' => 'Limited Ticket', 'price' => 80, 'stock' => 1, 'is_active' => true]);
        CartItem::create(['user_id' => $user->id, 'item_id' => $item->id, 'quantity' => 2]);
        $this->actingAs($user)->post('/checkout')->assertRedirect('/cart');
        $this->assertSame(1, $item->fresh()->stock);
        $this->assertSame('rolled_back', Order::firstOrFail()->status);
        $this->assertDatabaseHas('cart_items', ['user_id' => $user->id, 'quantity' => 2]);
        $this->assertDatabaseHas('security_events', ['event_type' => 'transaction_rollback']);
    }
}
