<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Event;
use App\Models\TicketCategory;
use App\Models\Venue;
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

    public function test_event_page_shows_remaining_tickets_and_honest_tier_inclusions(): void
    {
        $user = User::factory()->create();
        $venue = Venue::create(['name' => 'Demo Arena', 'location' => 'Kuala Lumpur']);
        $event = Event::create(['venue_id' => $venue->id, 'title' => 'Demo Concert',
            'starts_at' => now()->addMonth(), 'status' => 'on_sale']);
        $category = TicketCategory::create(['event_id' => $event->id,
            'name' => 'VIP Standing Experience', 'purchase_limit' => 4]);
        $item = Item::create(['ticket_category_id' => $category->id,
            'name' => 'Demo VIP Ticket', 'price' => 200, 'stock' => 7, 'is_active' => true]);

        $this->actingAs($user)->get(route('items.show', $item))
            ->assertOk()
            ->assertSee('7 tickets left')
            ->assertSee('Admission to this VIP ticket category')
            ->assertSee('One digital QR e-ticket per purchased ticket')
            ->assertSee('does not assign an individual seat or row');
    }

    public function test_bukit_jalil_event_uses_selectable_stadium_map_with_real_tier_counts(): void
    {
        $user = User::factory()->create();
        $venue = Venue::create(['name' => 'TM Stadium Nasional', 'location' => 'Bukit Jalil, Kuala Lumpur']);
        $event = Event::create(['venue_id' => $venue->id, 'title' => 'Stadium Demo',
            'starts_at' => now()->addMonth(), 'status' => 'on_sale']);
        $items = [];
        foreach ([
            ['VIP Package', 1200, 11],
            ['CAT 1 Reserved Seating', 900, 22],
            ['CAT 3 Reserved Seating', 600, 33],
            ['CAT 5 Upper Tier', 300, 44],
        ] as [$name, $price, $stock]) {
            $category = TicketCategory::create(['event_id' => $event->id,
                'name' => $name, 'purchase_limit' => 4]);
            $items[] = Item::create(['ticket_category_id' => $category->id,
                'name' => $name, 'price' => $price, 'stock' => $stock, 'is_active' => true]);
        }

        $this->actingAs($user)->get(route('items.show', $items[0]))
            ->assertOk()
            ->assertSee('BUKIT JALIL')
            ->assertSee('stadium-seat-map')
            ->assertSee('11 tickets left')
            ->assertSee('44 left')
            ->assertSee('not assigned by this FYP prototype');
    }
}
