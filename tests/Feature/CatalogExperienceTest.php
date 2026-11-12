<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_open_an_active_item_detail_page(): void
    {
        $user = User::factory()->create();
        $item = Item::create([
            'name' => 'Detailed Ticket',
            'description' => 'Short ticket summary.',
            'details' => 'Full information about what this ticket provides.',
            'purchase_notes' => 'Availability is confirmed during checkout.',
            'price' => 42.50,
            'stock' => 4,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('items.show', $item))
            ->assertOk()
            ->assertSee('Detailed Ticket')
            ->assertSee('Full information about what this ticket provides.')
            ->assertSee('Add to cart and review');
    }

    public function test_inactive_item_detail_page_is_not_available(): void
    {
        $user = User::factory()->create();
        $item = Item::create([
            'name' => 'Inactive Ticket',
            'price' => 10,
            'stock' => 1,
            'is_active' => false,
        ]);

        $this->actingAs($user)->get(route('items.show', $item))->assertNotFound();
    }

    public function test_adding_an_item_redirects_user_to_cart_for_review(): void
    {
        $user = User::factory()->create();
        $item = Item::create([
            'name' => 'Review Ticket',
            'price' => 30,
            'stock' => 5,
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)->post(route('cart.store', $item), ['quantity' => 2]);

        $response
            ->assertRedirect(route('cart.index'))
            ->assertSessionHas('success', 'Review Ticket was added to your cart. Review your selection below before checkout.');

        $this->assertDatabaseHas('cart_items', [
            'user_id' => $user->id,
            'item_id' => $item->id,
            'quantity' => 2,
        ]);
    }
}
