<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\EventSeat;
use App\Models\TicketCategory;
use Illuminate\Database\Seeder;

/**
 * Configures internally consistent FYP demo locations.
 *
 * These sections and seats are synthetic demonstration inventory, not an
 * official organiser seating plan. They let the complete exact-seat flow be
 * demonstrated without presenting guessed venue data as official.
 */
class DemoVenueSeatSeeder extends Seeder
{
    public function run(): void
    {
        $this->configure('Coldplay: Music of the Spheres Tour', [
            ['name' => 'Ultimate Spheres VIP Experience', 'sections' => $this->sections(['A1', 'A2', 'A3'], 2, 25), 'fee' => 25.00],
            ['name' => 'Category 1 Reserved Seating', 'sections' => $this->sections(['401', '402', '403'], 10, 50), 'fee' => 25.00],
            ['name' => 'VIP Standing Experience', 'zone' => 'VIP Standing Zone'],
            ['name' => 'Category 2 General Admission', 'zone' => 'General Admission Zone'],
        ]);

        $this->configure('BTS World Tour: Kuala Lumpur', [
            ['name' => 'Soundcheck VIP Package', 'zone' => 'VIP Soundcheck Floor'],
            ['name' => 'CAT 1 Reserved Seating', 'sections' => $this->sections(['101', '102', '103', '104'], 6, 50), 'fee' => 25.00],
            ['name' => 'CAT 3 Reserved Seating', 'sections' => $this->sections(['201', '202', '203', '204', '205'], 8, 55), 'fee' => 25.00],
            ['name' => 'CAT 5 Upper Tier', 'sections' => $this->sections(['401', '402', '403', '404', '405', '406', '407', '408'], 8, 50), 'fee' => 25.00],
        ]);

        foreach (['BigBang: World Tour 2027', 'Jay Chou World Tour: Kuala Lumpur'] as $eventTitle) {
            $this->configure($eventTitle, [
                ['name' => 'Soundcheck VIP Package', 'zone' => 'VIP Soundcheck Floor'],
                ['name' => 'CAT 1 Reserved Seating', 'sections' => $this->sections(['101', '102', '103', '104'], 6, 50), 'fee' => 25.00],
                ['name' => 'CAT 3 Reserved Seating', 'sections' => $this->sections(['201', '202', '203', '204', '205'], 8, 55), 'fee' => 25.00],
                ['name' => 'CAT 5 Upper Tier', 'sections' => $this->sections(['401', '402', '403', '404', '405', '406', '407', '408'], 8, 50), 'fee' => 25.00],
            ]);
        }

        $this->configure('Alan Tam Live in Kuala Lumpur', [
            ['name' => 'Alan Tam VIP Lounge', 'sections' => $this->sections(['A1', 'A2', 'A3'], 2, 30), 'fee' => 25.00],
            ['name' => 'Category 1 Reserved Seating', 'sections' => $this->sections(['401', '402', '403'], 10, 50), 'fee' => 25.00],
            ['name' => 'Category 2 General Admission', 'zone' => 'General Admission Zone'],
        ]);

        $this->configure('Westlife Live in Kuala Lumpur', [
            ['name' => 'Westlife VIP Lounge', 'sections' => $this->sections(['A1', 'A2', 'A3'], 2, 30), 'fee' => 25.00],
            ['name' => 'Category 1 Reserved Seating', 'sections' => $this->sections(['401', '402', '403'], 10, 50), 'fee' => 25.00],
            ['name' => 'CAT 1 Front Standing', 'zone' => 'CAT 1 Front Standing Zone'],
            ['name' => 'CAT 3 General Admission', 'zone' => 'CAT 3 General Admission Zone'],
        ]);

        $this->configure('Dua Lipa: Radical Optimism Asia Tour', [
            ['name' => 'Radical Optimism VIP Lounge', 'sections' => $this->sections(['A1', 'A2', 'A3'], 2, 30), 'fee' => 25.00],
            ['name' => 'Category 1 Reserved Seating', 'sections' => $this->sections(['401', '402', '403'], 10, 50), 'fee' => 25.00],
            ['name' => 'CAT 1 Front Standing', 'zone' => 'CAT 1 Front Standing Zone'],
            ['name' => 'CAT 3 General Admission', 'zone' => 'CAT 3 General Admission Zone'],
        ]);
    }

    private function configure(string $eventTitle, array $definitions): void
    {
        $event = Event::query()->where('title', $eventTitle)->first();
        if (! $event) {
            return;
        }

        foreach ($definitions as $definition) {
            $category = TicketCategory::query()
                ->where('event_id', $event->id)
                ->where('name', $definition['name'])
                ->first();

            if (! $category) {
                continue;
            }

            if (! empty($definition['sections'])) {
                $category->update([
                    'layout_verified' => true,
                    'seat_selection_fee' => $definition['fee'] ?? 25.00,
                    'seat_sections' => $definition['sections'],
                    'allocation_zone' => null,
                ]);

                foreach ($definition['sections'] as $section) {
                    foreach ($section['rows'] as $row) {
                        foreach ($row['seats'] as $seatLabel) {
                            EventSeat::query()->firstOrCreate([
                                'event_id' => $event->id,
                                'ticket_category_id' => $category->id,
                                'section_label' => $section['label'],
                                'row_label' => $row['label'],
                                'seat_label' => $seatLabel,
                            ], [
                                'zone_label' => null,
                                'status' => 'available',
                            ]);
                        }
                    }
                }

                continue;
            }

            $category->update([
                'layout_verified' => false,
                'seat_selection_fee' => 0.00,
                'seat_sections' => null,
                'allocation_zone' => $definition['zone'] ?? null,
            ]);
        }
    }

    private function sections(array $labels, int $rowCount, int $seatCount): array
    {
        return array_map(function (string $label) use ($rowCount, $seatCount): array {
            $rows = [];
            for ($rowIndex = 0; $rowIndex < $rowCount; $rowIndex++) {
                $rowLabel = chr(65 + $rowIndex);
                $rows[] = [
                    'label' => $rowLabel,
                    'seats' => array_map(
                        fn (int $seatNumber): string => $rowLabel.str_pad((string) $seatNumber, 2, '0', STR_PAD_LEFT),
                        range(1, $seatCount),
                    ),
                ];
            }

            return ['label' => $label, 'type' => 'seated', 'rows' => $rows];
        }, $labels);
    }
}
