<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TicketPdfDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_four_purchased_tickets_download_as_one_pdf(): void
    {
        $user = User::factory()->create(['name' => 'Damien Goh']);
        $venue = Venue::create(['name' => 'TM Stadium Nasional', 'location' => 'Bukit Jalil, Kuala Lumpur']);
        $event = Event::create([
            'venue_id' => $venue->id,
            'title' => 'The Weeknd After Hours Till Dawn Tour',
            'starts_at' => now()->addMonth(),
            'status' => 'on_sale',
        ]);
        $category = TicketCategory::create(['event_id' => $event->id, 'name' => 'CAT 1 Reserved Seating', 'purchase_limit' => 8]);
        $item = Item::create([
            'ticket_category_id' => $category->id,
            'name' => 'CAT 1 Reserved Seating',
            'price' => 450,
            'stock' => 20,
            'is_active' => true,
        ]);
        $order = Order::create([
            'reference' => (string) Str::uuid(),
            'user_id' => $user->id,
            'total' => 1800,
            'payment_method' => 'public_bank_fpx',
            'status' => 'completed',
        ]);
        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'item_id' => $item->id,
            'item_name' => $item->name,
            'unit_price' => 450,
            'quantity' => 4,
            'subtotal' => 1800,
        ]);

        foreach (['A01', 'A02', 'A03', 'A04'] as $seat) {
            Ticket::create([
                'order_item_id' => $orderItem->id,
                'user_id' => $user->id,
                'verification_hash' => hash('sha256', $seat),
                'seat_label' => $seat,
                'allocation_type' => 'reserved',
                'section_label' => '401',
                'row_label' => 'A',
                'status' => 'valid',
                'issued_at' => now(),
            ]);
        }

        $response = $this->actingAs($user)->get(route('checkout.tickets.pdf', $order));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString($order->reference, $response->headers->get('Content-Disposition'));
        $this->actingAs($user)->get(route('tickets.show', Ticket::firstOrFail()))
            ->assertOk()->assertSee('Section 401 · Row A · Seat A01');
    }

    public function test_user_cannot_download_another_users_ticket_pdf(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $order = Order::create([
            'reference' => (string) Str::uuid(),
            'user_id' => $owner->id,
            'total' => 10,
            'status' => 'completed',
        ]);

        $this->actingAs($otherUser)->get(route('checkout.tickets.pdf', $order))->assertForbidden();
    }
}
