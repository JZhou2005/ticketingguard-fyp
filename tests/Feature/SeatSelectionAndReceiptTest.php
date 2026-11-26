<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\CheckoutHold;
use App\Models\Item;
use App\Models\SecurityChallenge;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\Venue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeatSelectionAndReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_reserved_ticket_can_select_a_seat_and_open_a_receipt(): void
    {
        [$user, $item] = $this->reservedTicket();

        $this->actingAs($user)->get(route('items.show', $item))
            ->assertOk()
            ->assertSee('Choose seats in your cart')
            ->assertDontSee('Assign seats for me')
            ->assertDontSee('Possible seats if assigned now')
            ->assertDontSee('data-seat-picker', false)
            ->assertSee('How many tickets?')
            ->assertSee('Seats are chosen in your cart');

        $this->actingAs($user)->post(route('cart.store', $item), [
            'quantity' => 1,
            'choose_seats' => 1,
            'seat_labels' => ['A01'],
        ])->assertRedirect(route('cart.index'));

        $this->actingAs($user)->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Choose exact seats')
            ->assertSee('A01')
            ->assertSee('SEAT SELECTION');

        $checkout = $this->actingAs($user)->post(route('checkout.process'), ['payment_method' => 'public_bank_fpx']);
        $ticket = Ticket::firstOrFail();

        $checkout->assertRedirect(route('checkout.success', $ticket->orderItem->order));
        $this->assertDatabaseHas('tickets', ['seat_label' => 'A01', 'risk_level' => 'low']);
        $this->assertDatabaseHas('tickets', ['seat_label' => 'A01', 'seat_fee' => '25.00']);
        $this->assertDatabaseHas('order_items', ['selected_seats' => json_encode(['A01']), 'seat_fee_total' => '25.00']);
        $this->assertDatabaseHas('event_seats', ['seat_label' => 'A01', 'status' => 'sold']);
        $this->actingAs($user)->get(route('checkout.receipt', $ticket->orderItem->order))
            ->assertOk()
            ->assertSee('E-Ticket Order Receipt')
            ->assertSee('A01');
    }

    public function test_a_sold_seat_cannot_be_purchased_again(): void
    {
        [$firstUser, $item] = $this->reservedTicket();
        $this->actingAs($firstUser)->post(route('cart.store', $item), [
            'quantity' => 1, 'choose_seats' => 1, 'seat_labels' => ['A01'],
        ]);
        $this->actingAs($firstUser)->post(route('checkout.process'));

        $secondUser = User::factory()->create();
        $this->actingAs($secondUser)->post(route('cart.store', $item), [
            'quantity' => 1, 'choose_seats' => 1, 'seat_labels' => ['A01'],
        ]);
        $this->actingAs($secondUser)->post(route('checkout.process'))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('checkout');

        $this->assertSame(1, Ticket::query()->where('seat_label', 'A01')->count());
    }

    public function test_automatic_assignment_has_no_seat_choice_fee(): void
    {
        [$user, $item] = $this->reservedTicket();

        $this->actingAs($user)->post(route('cart.store', $item), [
            'quantity' => 1,
            'choose_seats' => 0,
        ])->assertRedirect(route('cart.index'));

        $this->actingAs($user)->post(route('checkout.process'));

        $this->assertDatabaseHas('tickets', ['seat_label' => 'A01', 'seat_fee' => '0.00']);
        $this->assertDatabaseHas('order_items', ['seat_fee_total' => '0.00']);
    }

    public function test_automatic_assignment_saves_verified_section_row_and_seat_for_each_ticket(): void
    {
        [$user, $item] = $this->reservedTicket();

        $this->actingAs($user)->post(route('cart.store', $item), [
            'quantity' => 3,
            'choose_seats' => 0,
        ]);
        $this->actingAs($user)->post(route('checkout.process'));

        $tickets = Ticket::query()->where('user_id', $user->id)->orderBy('id')->get();
        $this->assertCount(3, $tickets);
        $this->assertSame(['A', 'A', 'A'], $tickets->pluck('section_label')->all());
        $this->assertSame(['A', 'A', 'A'], $tickets->pluck('row_label')->all());
        $this->assertSame(['A01', 'A02', 'A03'], $tickets->pluck('seat_label')->sort()->values()->all());
        $this->assertSame(['reserved', 'reserved', 'reserved'], $tickets->pluck('allocation_type')->all());
    }

    public function test_browser_cannot_choose_a_section_that_is_not_mapped_to_the_category(): void
    {
        [$user, $item] = $this->reservedTicket();
        $this->actingAs($user)->post(route('cart.store', $item), ['quantity' => 1]);
        $cartItem = $user->cartItems()->firstOrFail();

        $this->actingAs($user)->from(route('cart.index'))->patch(route('cart.seats.update', $cartItem), [
            'seat_mode' => 'manual',
            'seat_section' => 'B',
            'seat_labels' => ['A01'],
        ])->assertRedirect(route('cart.index'))->assertSessionHasErrors('seat_labels');

        $this->assertDatabaseHas('cart_items', [
            'id' => $cartItem->id,
            'seat_mode' => 'pending',
            'selected_seats' => null,
        ]);
    }

    public function test_standing_ticket_saves_a_zone_without_faking_a_seat_number(): void
    {
        $user = User::factory()->create();
        $venue = Venue::create(['name' => 'Unifi Arena', 'location' => 'Kuala Lumpur']);
        $event = Event::create([
            'venue_id' => $venue->id, 'title' => 'Standing Zone Demo',
            'starts_at' => now()->addMonth(), 'status' => 'on_sale',
        ]);
        $category = TicketCategory::create([
            'event_id' => $event->id, 'name' => 'VIP Standing Experience', 'purchase_limit' => 4,
            'allocation_zone' => 'Standing floor',
        ]);
        $item = Item::create([
            'ticket_category_id' => $category->id, 'name' => 'Standing Demo', 'price' => 150,
            'stock' => 4, 'is_active' => true,
        ]);

        $this->actingAs($user)->post(route('cart.store', $item), ['quantity' => 2]);
        $this->actingAs($user)->post(route('checkout.process'));

        $tickets = Ticket::query()->where('user_id', $user->id)->get();
        $this->assertCount(2, $tickets);
        $this->assertNull($tickets[0]->seat_label);
        $this->assertSame('standing', $tickets[0]->allocation_type);
        $this->assertSame('Standing floor', $tickets[0]->zone_label);
        $this->actingAs($user)->get(route('tickets.show', $tickets[0]))->assertSee('Standing area: Standing floor');
    }

    public function test_unverified_reserved_category_can_complete_automatic_allocation_without_fake_location(): void
    {
        $user = User::factory()->create();
        $venue = Venue::create(['name' => 'TM Stadium Nasional', 'location' => 'Bukit Jalil, Kuala Lumpur']);
        $event = Event::create([
            'venue_id' => $venue->id, 'title' => 'BTS Mapping Pending Demo',
            'starts_at' => now()->addMonth(), 'status' => 'on_sale',
        ]);
        $category = TicketCategory::create([
            'event_id' => $event->id, 'name' => 'CAT 1 Reserved Seating', 'purchase_limit' => 8,
        ]);
        $item = Item::create([
            'ticket_category_id' => $category->id, 'name' => 'BTS CAT 1 Demo', 'price' => 499,
            'stock' => 10, 'is_active' => true,
        ]);

        $this->actingAs($user)->post(route('cart.store', $item), ['quantity' => 2])
            ->assertRedirect(route('cart.index'));
        $cartItem = $user->cartItems()->firstOrFail();
        $this->actingAs($user)->from(route('cart.index'))->patch(route('cart.update', $cartItem), ['quantity' => 3])
            ->assertRedirect();
        $this->assertDatabaseHas('cart_items', [
            'id' => $cartItem->id,
            'quantity' => 3,
            'seat_mode' => 'auto',
        ]);
        $this->actingAs($user)->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Seats assigned automatically')
            ->assertDontSee('Choose seats to continue');

        $this->actingAs($user)->post(route('checkout.process'));
        $tickets = Ticket::query()->where('user_id', $user->id)->get();
        $this->assertCount(3, $tickets);
        $this->assertSame([
            'Reserved seating area — verified section and seat not configured',
            'Reserved seating area — verified section and seat not configured',
            'Reserved seating area — verified section and seat not configured',
        ], $tickets->map->locationSummary()->all());
    }

    public function test_non_adjacent_seats_are_rejected_before_cart_creation(): void
    {
        [$user, $item] = $this->reservedTicket();

        $response = $this->actingAs($user)->from(route('items.show', $item))->post(route('cart.store', $item), [
            'quantity' => 2,
            'choose_seats' => 1,
            'seat_labels' => ['A01', 'A03'],
        ]);

        $response->assertRedirect(route('items.show', $item))->assertSessionHasErrors('seat_labels');
        $this->assertDatabaseMissing('cart_items', ['user_id' => $user->id, 'item_id' => $item->id]);
    }

    public function test_new_cart_flow_requires_a_seat_decision_before_checkout(): void
    {
        [$user, $item] = $this->reservedTicket();

        $this->actingAs($user)->post(route('cart.store', $item), [
            'quantity' => 2,
        ])->assertRedirect(route('cart.index'));

        $this->actingAs($user)->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Choose your seats')
            ->assertSee('Choose 2 seats')
            ->assertSee('Choose seats to continue')
            ->assertSee('data-cart-seat-picker', false);

        $this->actingAs($user)->post(route('checkout.process'))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('checkout');

        $this->assertDatabaseHas('cart_items', [
            'user_id' => $user->id,
            'item_id' => $item->id,
            'seat_mode' => 'pending',
        ]);
    }

    public function test_expired_challenge_retry_rebinds_held_seats_and_completes_checkout(): void
    {
        [$user, $item] = $this->reservedTicket();

        $this->actingAs($user)->post(route('cart.store', $item), [
            'quantity' => 2,
            'choose_seats' => 1,
            'seat_labels' => ['A01', 'A02'],
        ])->assertRedirect(route('cart.index'));

        $this->actingAs($user)->post(route('checkout.process'), [
            'payment_method' => 'public_bank_fpx',
            'demo_challenge' => '1',
        ]);

        $oldChallenge = SecurityChallenge::query()->latest()->firstOrFail();
        $hold = CheckoutHold::query()->where('challenge_id', $oldChallenge->id)->firstOrFail();

        $this->assertDatabaseHas('event_seats', [
            'seat_label' => 'A01',
            'status' => 'held',
            'hold_token' => (string) $oldChallenge->id,
        ]);

        $this->travel(31)->seconds();

        $retry = $this->actingAs($user)->post(route('pending.retry', $hold));
        $newChallenge = SecurityChallenge::query()
            ->where('id', '!=', $oldChallenge->id)
            ->latest()->firstOrFail();

        $retry->assertRedirect(route('security.challenge.show', $newChallenge));
        $hold->refresh();
        $this->assertSame((string) $newChallenge->id, (string) $hold->challenge_id);
        $this->assertDatabaseHas('event_seats', [
            'seat_label' => 'A01',
            'status' => 'held',
            'hold_token' => (string) $newChallenge->id,
        ]);
        $this->assertDatabaseMissing('event_seats', [
            'seat_label' => 'A01',
            'hold_token' => (string) $oldChallenge->id,
        ]);

        $nonce = session()->get("security_challenge_nonces.{$newChallenge->id}");
        $this->postJson(route('security.challenge.verify', $newChallenge), [
            'nonce' => $nonce,
            'duration_ms' => 1100,
            'points' => [
                ['x' => 95, 'y' => 190, 't' => 0],
                ['x' => 155, 'y' => 155, 't' => 220],
                ['x' => 225, 'y' => 215, 't' => 440],
                ['x' => 315, 'y' => 175, 't' => 700],
                ['x' => $newChallenge->target_x, 'y' => $newChallenge->target_y, 't' => 1100],
            ],
        ])->assertOk();

        $checkout = $this->actingAs($user)->post(route('checkout.process'));
        $order = $user->orders()->latest('id')->firstOrFail();

        $checkout->assertRedirect(route('checkout.success', $order));
        $this->assertDatabaseHas('event_seats', ['seat_label' => 'A01', 'status' => 'sold']);
        $this->assertDatabaseHas('event_seats', ['seat_label' => 'A02', 'status' => 'sold']);

        $this->travelBack();
    }

    public function test_quantity_dialog_supports_three_tickets_and_checkout_issues_three_e_tickets(): void
    {
        [$user, $item] = $this->reservedTicket();

        $this->actingAs($user)->get(route('items.show', $item))
            ->assertOk()
            ->assertSee('How many tickets?')
            ->assertSee('data-quantity-value="3"', false)
            ->assertSee('data-event-id="'.$item->ticketCategory->event_id.'"', false);

        $this->actingAs($user)->post(route('cart.store', $item), [
            'quantity' => 3,
            'choose_seats' => 0,
        ])->assertRedirect(route('cart.index'));

        $checkout = $this->actingAs($user)->post(route('checkout.process'));
        $order = $user->orders()->latest('id')->firstOrFail();

        $checkout->assertRedirect(route('checkout.success', $order));
        $this->assertSame(3, (int) $order->items()->sum('quantity'));
        $this->assertSame(3, Ticket::query()->where('user_id', $user->id)->count());
        $this->assertSame(3, $order->items()->firstOrFail()->tickets()->count());
    }

    public function test_switching_categories_within_one_event_keeps_event_scoped_quantity_context(): void
    {
        $user = User::factory()->create();
        $venue = Venue::create(['name' => 'Concert Arena', 'location' => 'Kuala Lumpur']);
        $event = Event::create([
            'venue_id' => $venue->id, 'title' => 'Category Switch Demo',
            'starts_at' => now()->addMonth(), 'status' => 'on_sale',
        ]);
        $items = [];
        foreach (['Category A Reserved Seating', 'Category B Reserved Seating'] as $name) {
            $category = TicketCategory::create(['event_id' => $event->id, 'name' => $name, 'purchase_limit' => 8]);
            $items[] = Item::create(['ticket_category_id' => $category->id, 'name' => $name, 'price' => 80, 'stock' => 20, 'is_active' => true]);
        }

        foreach ($items as $item) {
            $this->actingAs($user)->get(route('items.show', $item))
                ->assertOk()
                ->assertSee('How many tickets?')
                ->assertSee('data-event-id="'.$event->id.'"', false)
                ->assertSee('Automatic allocation; exact location pending');
        }
    }

    public function test_cart_seat_endpoint_saves_manual_selection(): void
    {
        [$user, $item] = $this->reservedTicket();

        $this->actingAs($user)->post(route('cart.store', $item), ['quantity' => 2]);
        $cartItem = $user->cartItems()->firstOrFail();

        $this->actingAs($user)->from(route('cart.index'))->patch(route('cart.seats.update', $cartItem), [
            'seat_mode' => 'manual',
            'seat_section' => 'A',
            'seat_labels' => ['A01', 'A02'],
        ])->assertRedirect(route('cart.index'));

        $this->assertDatabaseHas('cart_items', [
            'id' => $cartItem->id,
            'seat_mode' => 'manual',
            'seat_section' => 'A',
            'selected_seats' => json_encode(['A01', 'A02']),
        ]);

        $this->actingAs($user)->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Selected seats: A01, A02')
            ->assertSee('RM 250.00');
    }

    public function test_every_assigned_seat_category_offers_selection_but_standing_and_general_admission_do_not(): void
    {
        $user = User::factory()->create();
        $venue = Venue::create(['name' => 'Unifi Arena', 'location' => 'Kuala Lumpur']);
        $event = Event::create([
            'venue_id' => $venue->id, 'title' => 'Category Eligibility Demo',
            'starts_at' => now()->addMonth(), 'status' => 'on_sale',
        ]);
        foreach ([
            'CAT 1 Reserved Seating',
            'CAT 2 Reserved Seating',
            'VIP Standing Experience',
            'CAT 3 General Admission',
        ] as $name) {
            $category = TicketCategory::create(['event_id' => $event->id, 'name' => $name, 'purchase_limit' => 4]);
            Item::create([
                'ticket_category_id' => $category->id, 'name' => $name,
                'price' => 100, 'stock' => 20, 'is_active' => true,
            ]);
        }

        $response = $this->actingAs($user)->get(route('items.show', $event->ticketCategories()->first()->item));
        $response->assertOk()->assertSee('Automatic allocation; exact location pending');

        $html = $response->getContent();
        $this->assertSame(2, substr_count($html, 'data-option-seated="1"'));
        $this->assertSame(2, substr_count($html, 'data-option-seated="0"'));
    }

    private function reservedTicket(): array
    {
        $user = User::factory()->create();
        $venue = Venue::create(['name' => 'Unifi Arena', 'location' => 'Kuala Lumpur']);
        $event = Event::create([
            'venue_id' => $venue->id, 'title' => 'Seat Demo', 'starts_at' => now()->addMonth(), 'status' => 'on_sale',
        ]);
        $category = TicketCategory::create([
            'event_id' => $event->id, 'name' => 'Category 1 Reserved Seating', 'purchase_limit' => 4,
            'layout_verified' => true,
            'seat_sections' => [[
                'label' => 'A', 'type' => 'seated',
                'rows' => [['label' => 'A', 'seats' => ['A01', 'A02', 'A03', 'A04', 'A05']]],
            ]],
        ]);
        $item = Item::create([
            'ticket_category_id' => $category->id, 'name' => 'Reserved Seat Demo', 'price' => 100,
            'stock' => 5, 'is_active' => true,
        ]);

        return [$user, $item];
    }
}
