<?php

namespace Tests\Feature;

use App\Models\Event;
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
        $this->assertDatabaseHas('items', [
            'name' => 'BigBang World Tour — CAT 5 Upper Tier',
            'is_active' => true,
        ]);
    }

    public function test_additive_railway_catalog_sync_is_safe_to_repeat(): void
    {
        $this->seed(RailwayCatalogSeeder::class);
        $eventCount = Event::query()->count();
        $itemCount = $this->app->make('db')->table('items')->count();

        $this->seed(RailwayCatalogSeeder::class);

        $this->assertSame($eventCount, Event::query()->count());
        $this->assertSame($itemCount, $this->app->make('db')->table('items')->count());
    }
}
