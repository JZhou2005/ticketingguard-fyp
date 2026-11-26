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
            ->assertSee('Standing area')
            ->assertSee('No assigned seat')
            ->assertSee('Each ticket gets its own QR e-ticket in My tickets after checkout.');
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
            ->assertSee('Illustrative section guide')
            ->assertSee('Illustrative section U01')
            ->assertSee('data-map-section-label="M01"', false)
            ->assertSee('data-map-section-category="CAT 3 Reserved Seating"', false)
            ->assertSee('Choose from the stadium guide')
            ->assertSee('11 tickets left')
            ->assertSee('44 left')
            ->assertSee('not assigned by this FYP prototype');
    }

    public function test_unifi_event_shows_illustrative_numbered_sections_and_compact_options(): void
    {
        $user = User::factory()->create();
        $venue = Venue::create(['name' => 'Unifi Arena', 'location' => 'Kuala Lumpur']);
        $event = Event::create(['venue_id' => $venue->id, 'title' => 'Unifi Demo Concert',
            'starts_at' => now()->addMonth(), 'status' => 'on_sale']);

        $items = [];
        foreach ([
            ['Radical Optimism VIP Lounge', 1088, 180],
            ['CAT 1 Front Standing', 688, 1400],
            ['CAT 3 General Admission', 298, 3000],
        ] as [$name, $price, $stock]) {
            $category = TicketCategory::create(['event_id' => $event->id,
                'name' => $name, 'purchase_limit' => 4]);
            $items[] = Item::create(['ticket_category_id' => $category->id,
                'name' => $name, 'price' => $price, 'stock' => $stock, 'is_active' => true]);
        }

        $this->actingAs($user)->get(route('items.show', $items[0]))
            ->assertOk()
            ->assertSee('UNIFI ARENA')
            ->assertSee('FYP demo seating guide')
            ->assertSee('Illustrative map')
            ->assertSee('CATEGORY OPTIONS')
            ->assertSee('No reserved seat')
            ->assertSee('category-wide stock')
            ->assertSee('data-map-zoom="reset"', false)
            ->assertSee('not guarantee the exact section', false)
            ->assertDontSee('data-map-section-label="A1"', false)
            ->assertDontSee('data-map-section-label="CAT 1 Front Standing Zone"', false)
            ->assertDontSee('data-map-section-label="CAT 3 General Admission Zone"', false)
            ->assertDontSee('class="unifi-illustrative-section"', false)
            ->assertDontSee('data-map-section-label="416"', false);
    }

    public function test_configured_unifi_map_keeps_unconfigured_guide_sections_non_sellable(): void
    {
        $user = User::factory()->create();
        $venue = Venue::create(['name' => 'Unifi Arena', 'location' => 'Kuala Lumpur']);
        $event = Event::create(['venue_id' => $venue->id, 'title' => 'Configured Unifi Demo',
            'starts_at' => now()->addMonth(), 'status' => 'on_sale']);

        $vip = TicketCategory::create([
            'event_id' => $event->id,
            'name' => 'Radical Optimism VIP Lounge',
            'purchase_limit' => 4,
            'seat_selection_fee' => 25,
            'layout_verified' => true,
            'seat_sections' => [
                ['label' => 'A1', 'type' => 'seated', 'rows' => [['label' => 'A', 'seats' => ['A01', 'A02']]]],
                ['label' => 'A2', 'type' => 'seated', 'rows' => [['label' => 'A', 'seats' => ['A01', 'A02']]]],
            ],
        ]);
        $standing = TicketCategory::create([
            'event_id' => $event->id,
            'name' => 'CAT 1 Front Standing',
            'purchase_limit' => 4,
            'allocation_zone' => 'CAT 1 Front Standing Zone',
        ]);
        $general = TicketCategory::create([
            'event_id' => $event->id,
            'name' => 'CAT 3 General Admission',
            'purchase_limit' => 4,
            'allocation_zone' => 'CAT 3 General Admission Zone',
        ]);

        $item = Item::create(['ticket_category_id' => $vip->id, 'name' => $vip->name, 'price' => 1088, 'stock' => 4, 'is_active' => true]);
        Item::create(['ticket_category_id' => $standing->id, 'name' => $standing->name, 'price' => 688, 'stock' => 4, 'is_active' => true]);
        Item::create(['ticket_category_id' => $general->id, 'name' => $general->name, 'price' => 298, 'stock' => 4, 'is_active' => true]);

        $this->actingAs($user)->get(route('items.show', $item))
            ->assertOk()
            ->assertSee('FYP demo seating guide')
            ->assertSee('Configured areas are interactive')
            ->assertSee('data-map-section-label="A1"', false)
            ->assertSee('data-map-section-category="Radical Optimism VIP Lounge"', false)
            ->assertSee('data-map-section-label="CAT 1 Front Standing Zone"', false)
            ->assertSee('data-map-section-type="Standing area · No reserved seat"', false)
            ->assertSee('data-map-section-label="CAT 3 General Admission Zone"', false)
            ->assertSee('data-map-section-category="CAT 3 General Admission"', false)
            ->assertSee('data-selection-location="Choose a section · A1, A2"', false)
            ->assertSee('Section 401 · not configured for this event')
            ->assertSee('Section 402 · not configured for this event')
            ->assertSee('Section 403 · not configured for this event')
            ->assertSee('class="unifi-zone unconfigured"', false)
            ->assertDontSee('data-map-section-label="401"', false)
            ->assertDontSee('data-map-section-label="402"', false)
            ->assertDontSee('data-map-section-label="403"', false);
    }
}
