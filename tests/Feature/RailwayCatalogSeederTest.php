<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventSeat;
use App\Models\TicketCategory;
use Database\Seeders\RailwayCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RailwayCatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_additive_railway_catalog_sync_adds_missing_upcoming_concerts(): void
    {
        $this->seed(RailwayCatalogSeeder::class);

        $this->assertDatabaseHas('events', [
            'title' => 'BigBang: World Tour 2027',
            'status' => 'on_sale',
        ]);
        $this->assertDatabaseHas('events', [
            'title' => 'Jay Chou World Tour: Kuala Lumpur',
            'status' => 'on_sale',
        ]);
        $this->assertDatabaseHas('events', [
            'title' => 'Alan Tam Live in Kuala Lumpur',
            'status' => 'on_sale',
        ]);
        $this->assertDatabaseHas('events', [
            'title' => 'Westlife Live in Kuala Lumpur',
            'status' => 'on_sale',
        ]);
        $this->assertDatabaseHas('events', [
            'title' => 'Coldplay: Music of the Spheres Tour',
            'status' => 'on_sale',
        ]);
        $this->assertDatabaseHas('events', [
            'title' => 'Dua Lipa: Radical Optimism Asia Tour',
            'status' => 'on_sale',
        ]);
        $this->assertDatabaseHas('items', [
            'name' => 'BigBang World Tour — CAT 5 Upper Tier',
            'is_active' => true,
        ]);
        foreach ([
            'Coldplay: Music of the Spheres Tour',
            'Alan Tam Live in Kuala Lumpur',
            'Westlife Live in Kuala Lumpur',
            'Dua Lipa: Radical Optimism Asia Tour',
        ] as $title) {
            $event = Event::query()->where('title', $title)->firstOrFail();
            $category = TicketCategory::query()->where('event_id', $event->id)->where('name', 'Category 1 Reserved Seating')->firstOrFail();

            $this->assertTrue($category->layout_verified);
            $this->assertSame(['401', '402', '403'], collect($category->seat_sections)->pluck('label')->all());
            $this->assertSame('25.00', (string) $category->seat_selection_fee);
            $this->assertSame(1500, EventSeat::query()->where('event_id', $event->id)->where('ticket_category_id', $category->id)->count());
            $this->assertDatabaseHas('items', [
                'ticket_category_id' => $category->id,
                'price' => '499.00',
                'stock' => 1500,
            ]);
        }
    }

    public function test_additive_railway_catalog_sync_is_safe_to_repeat(): void
    {
        $this->seed(RailwayCatalogSeeder::class);
        $eventCount = Event::query()->count();
        $itemCount = $this->app->make('db')->table('items')->count();
        $westlife = Event::query()->where('title', 'Westlife Live in Kuala Lumpur')->firstOrFail();
        $category = TicketCategory::query()->where('event_id', $westlife->id)->where('name', 'Category 1 Reserved Seating')->firstOrFail();
        $seat = EventSeat::query()->where('event_id', $westlife->id)->where('ticket_category_id', $category->id)->where('section_label', '401')->firstOrFail();
        $seat->update(['status' => 'sold']);
        $stockBefore = $category->item->stock;
        $seatCount = EventSeat::query()->where('event_id', $westlife->id)->where('ticket_category_id', $category->id)->count();

        $this->seed(RailwayCatalogSeeder::class);

        $this->assertSame($eventCount, Event::query()->count());
        $this->assertSame($itemCount, $this->app->make('db')->table('items')->count());
        $this->assertSame($stockBefore, $category->item->fresh()->stock);
        $this->assertSame($seatCount, EventSeat::query()->where('event_id', $westlife->id)->where('ticket_category_id', $category->id)->count());
        $this->assertSame('sold', $seat->fresh()->status);
    }
}
