<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventSeat;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Database\Seeders\RailwayCatalogSeeder;
use App\Services\SeatAvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnifiArenaReservedSeatingTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_four_unifi_events_use_the_same_verified_401_to_403_mapping(): void
    {
        $this->seed(RailwayCatalogSeeder::class);
        $seatService = app(SeatAvailabilityService::class);

        foreach ([
            'Coldplay: Music of the Spheres Tour',
            'Alan Tam Live in Kuala Lumpur',
            'Westlife Live in Kuala Lumpur',
            'Dua Lipa: Radical Optimism Asia Tour',
        ] as $title) {
            $event = Event::query()->where('title', $title)->firstOrFail();
            $category = TicketCategory::query()
                ->where('event_id', $event->id)
                ->where('name', 'Category 1 Reserved Seating')
                ->firstOrFail();
            $map = $seatService->mapFor($category);

            $this->assertTrue($map['verified']);
            $this->assertSame(['401', '402', '403'], collect($map['sections'])->pluck('label')->all());
            $this->assertSame(1500, EventSeat::query()
                ->where('event_id', $event->id)
                ->where('ticket_category_id', $category->id)
                ->count());
        }
    }

    public function test_westlife_section_selection_reaches_ticket_and_pdf(): void
    {
        $this->seed(RailwayCatalogSeeder::class);
        $user = User::factory()->create();
        $event = Event::query()->where('title', 'Westlife Live in Kuala Lumpur')->firstOrFail();
        $category = TicketCategory::query()
            ->where('event_id', $event->id)
            ->where('name', 'Category 1 Reserved Seating')
            ->firstOrFail();
        $item = $category->item;

        $this->actingAs($user)->post(route('cart.store', $item), [
            'quantity' => 1,
            'choose_seats' => 1,
            'seat_section' => '401',
            'seat_labels' => ['A01'],
        ])->assertRedirect(route('cart.index'));

        $this->actingAs($user)->post(route('checkout.process'))->assertRedirect();

        $ticket = Ticket::query()->where('user_id', $user->id)->firstOrFail();
        $order = $ticket->orderItem->order;

        $this->assertSame('401', $ticket->section_label);
        $this->assertSame('A', $ticket->row_label);
        $this->assertSame('A01', $ticket->seat_label);
        $this->assertDatabaseHas('event_seats', [
            'event_id' => $event->id,
            'ticket_category_id' => $category->id,
            'section_label' => '401',
            'seat_label' => 'A01',
            'status' => 'sold',
        ]);

        $this->actingAs($user)->get(route('tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Section 401 · Row A · Seat A01');

        $pdf = $this->actingAs($user)->get(route('checkout.tickets.pdf', $order));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }
}
