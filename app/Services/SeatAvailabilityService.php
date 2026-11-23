<?php

namespace App\Services;

use App\Models\EventSeat;
use App\Models\TicketCategory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SeatAvailabilityService
{
    public function enabled(?TicketCategory $category): bool
    {
        if (! $category) {
            return false;
        }

        $name = strtolower($category->name);

        if (str_contains($name, 'standing') || str_contains($name, 'pit') || str_contains($name, 'general admission')) {
            return false;
        }

        return str_contains($name, 'reserved')
            || str_contains($name, 'seating')
            || str_contains($name, 'upper tier')
            || str_contains(strtolower((string) $category->event?->venue?->name), 'unifi arena');
    }

    public function allocationType(?TicketCategory $category): string
    {
        if (! $category) {
            return 'general';
        }

        $name = strtolower($category->name);
        if (str_contains($name, 'standing') || str_contains($name, 'pit') || str_contains($name, 'soundcheck')) {
            return 'standing';
        }
        if (str_contains($name, 'general admission')) {
            return 'general_admission';
        }

        return 'reserved';
    }

    public function locationForCategory(?TicketCategory $category): array
    {
        $type = $this->allocationType($category);
        $zone = $category?->allocation_zone;

        return [
            'event_seat_id' => null,
            'type' => $type,
            'section' => null,
            'row' => null,
            'seat' => null,
            'zone' => $zone ?: match ($type) {
                'standing' => 'Standing area — zone not configured',
                'general_admission' => 'General admission area — zone not configured',
                default => 'Reserved seating area — verified section and seat not configured',
            },
        ];
    }

    public function hasVerifiedLayout(?TicketCategory $category): bool
    {
        return $this->enabled($category)
            && (bool) $category?->layout_verified
            && is_array($category?->seat_sections)
            && count($category->seat_sections) > 0;
    }

    public function mapFor(?TicketCategory $category): array
    {
        $type = $this->allocationType($category);
        if (! $this->enabled($category)) {
            $category?->loadMissing('item');
            $zone = $category?->allocation_zone;
            $sections = $zone ? [[
                'label' => $zone,
                'type' => $type,
                'available' => (int) ($category?->item?->stock ?? 0),
                'total' => (int) ($category?->item?->stock ?? 0),
                'rows' => [],
            ]] : [];

            return [
                'enabled' => false,
                'verified' => $zone !== null,
                'illustrative' => $zone === null,
                'allocation_type' => $type,
                'zone' => $zone,
                'fee' => 0,
                'sections' => $sections,
                'rows' => [],
            ];
        }

        if (! $this->hasVerifiedLayout($category)) {
            return [
                'enabled' => true,
                'verified' => false,
                'illustrative' => true,
                'allocation_type' => 'reserved',
                'zone' => null,
                'fee' => (float) $category->seat_selection_fee,
                'sections' => [],
                'rows' => [],
                'message' => 'Exact sections and seats are not configured for this event. The arena diagram is illustrative and does not promise a venue location.',
            ];
        }

        $this->syncConfiguredInventory($category);
        $this->releaseExpired($category->event_id);
        $seats = EventSeat::query()
            ->where('event_id', $category->event_id)
            ->where('ticket_category_id', $category->id)
            ->orderBy('section_label')
            ->orderBy('row_label')
            ->orderBy('seat_label')
            ->get();

        $sections = collect($this->configuredSections($category))->map(function (array $section) use ($seats): array {
            $sectionSeats = $seats->where('section_label', $section['label'])->values();
            $rows = $sectionSeats->groupBy(fn (EventSeat $seat): string => (string) ($seat->row_label ?: $this->rowFromLabel($seat->seat_label)))
                ->map(fn (Collection $rowSeats): array => $rowSeats->map(fn (EventSeat $seat): array => $this->seatForMap($seat))->values()->all())
                ->all();

            return [
                'label' => $section['label'],
                'type' => $section['type'],
                'available' => $sectionSeats->where('status', 'available')->count(),
                'total' => $sectionSeats->count(),
                'rows' => $rows,
            ];
        })->values()->all();

        return [
            'enabled' => true,
            'verified' => true,
            'illustrative' => false,
            'allocation_type' => 'reserved',
            'fee' => (float) $category->seat_selection_fee,
            'sections' => $sections,
            'rows' => $sections[0]['rows'] ?? [],
            'message' => 'Verified event-specific section and seat inventory. Select a section before choosing adjacent seats.',
        ];
    }

    public function configuredSections(TicketCategory $category): array
    {
        if (! is_array($category->seat_sections)) {
            return [];
        }

        return collect($category->seat_sections)
            ->filter(fn ($section): bool => is_array($section) && filled($section['label'] ?? null))
            ->map(function (array $section): array {
                return [
                    'label' => strtoupper(trim((string) $section['label'])),
                    'type' => ($section['type'] ?? 'seated') === 'standing' ? 'standing' : 'seated',
                    'rows' => collect($section['rows'] ?? [])
                        ->filter(fn ($row): bool => is_array($row) && filled($row['label'] ?? null))
                        ->map(fn (array $row): array => [
                            'label' => strtoupper(trim((string) $row['label'])),
                            'seats' => collect($row['seats'] ?? [])->map(fn ($seat): string => strtoupper(trim((string) $seat)))->filter()->values()->all(),
                        ])->values()->all(),
                ];
            })->values()->all();
    }

    public function normalizeLabels(mixed $labels): array
    {
        if (! is_array($labels)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            static fn ($label): string => strtoupper(trim((string) $label)),
            $labels,
        ), static fn (string $label): bool => preg_match('/\A[A-Z][0-9]{1,3}\z/', $label) === 1)));
    }

    public function validateTogether(array $labels, int $quantity): array
    {
        $labels = $this->normalizeLabels($labels);
        if (count($labels) !== $quantity) {
            throw new RuntimeException("Choose exactly {$quantity} seats.");
        }

        $positions = array_map(function (string $label): array {
            return ['row' => $this->rowFromLabel($label), 'number' => $this->numberFromLabel($label), 'label' => $label];
        }, $labels);
        $rows = array_values(array_unique(array_column($positions, 'row')));
        if (count($rows) !== 1) {
            throw new RuntimeException('Choose adjacent seats in the same row so your group can sit together.');
        }

        usort($positions, static fn (array $left, array $right): int => $left['number'] <=> $right['number']);
        for ($index = 1; $index < count($positions); $index++) {
            if ($positions[$index]['number'] !== $positions[$index - 1]['number'] + 1) {
                throw new RuntimeException('Choose adjacent seats in the same row so your group can sit together.');
            }
        }

        return array_column($positions, 'label');
    }

    /** Validate requested labels against the configured category and section. */
    public function validateRequestedSeats(TicketCategory $category, ?string $section, array $labels, int $quantity): array
    {
        if (! $this->hasVerifiedLayout($category)) {
            throw new RuntimeException('Exact seats are unavailable because this event map is illustrative. The organiser has not configured verified sections yet.');
        }

        $this->syncConfiguredInventory($category);
        $labels = $this->validateTogether($labels, $quantity);
        $section = $this->normalizeSection($section);
        if (! $section) {
            throw new RuntimeException('Choose a verified section before selecting seats.');
        }

        $seats = EventSeat::query()
            ->where('event_id', $category->event_id)
            ->where('ticket_category_id', $category->id)
            ->where('section_label', $section)
            ->whereIn('seat_label', $labels)
            ->get();

        if ($seats->count() !== count($labels)) {
            throw new RuntimeException('Those seats do not belong to the selected ticket category and section. Choose seats shown for this category.');
        }

        $ordered = collect($labels)->map(fn (string $label) => $seats->firstWhere('seat_label', $label))->filter()->values();
        if ($ordered->pluck('row_label')->filter()->unique()->count() !== 1) {
            throw new RuntimeException('Choose adjacent seats in the same row so your group can sit together.');
        }

        return $ordered->map(fn (EventSeat $seat): array => $this->locationForSeat($seat))->all();
    }

    public function reserveLocationsForHold(
        TicketCategory $category,
        array $requestedLabels,
        ?string $requestedSection,
        int $quantity,
        string $holdToken,
        Carbon $expiresAt,
    ): array {
        if (! $this->enabled($category) || $quantity < 1) {
            return [];
        }
        if (! $this->hasVerifiedLayout($category)) {
            throw new RuntimeException('This reserved ticket cannot be allocated yet because its event-specific section and seat map is not configured. The displayed arena map is illustrative only.');
        }

        $this->syncConfiguredInventory($category);
        $this->releaseExpired($category->event_id);
        $requestedLabels = $this->normalizeLabels($requestedLabels);
        $requestedSection = $this->normalizeSection($requestedSection);

        return DB::transaction(function () use ($category, $requestedLabels, $requestedSection, $quantity, $holdToken, $expiresAt): array {
            $query = EventSeat::query()
                ->where('event_id', $category->event_id)
                ->where('ticket_category_id', $category->id)
                ->where('status', 'available')
                ->lockForUpdate();

            if ($requestedSection) {
                $query->where('section_label', $requestedSection);
            }

            $available = $query->orderBy('section_label')->orderBy('row_label')->orderBy('seat_label')->get();
            if ($requestedLabels !== []) {
                $selected = $available->whereIn('seat_label', $requestedLabels)->values();
                if ($selected->count() !== count($requestedLabels)) {
                    throw new RuntimeException('One or more selected seats are no longer available, or do not belong to this category and section. Please choose again.');
                }
                $this->assertAdjacentSeatModels($selected, $quantity);
            } else {
                $selected = $this->findAdjacentSeats($available, $quantity);
                if ($selected->count() < $quantity) {
                    throw new RuntimeException('There are not enough adjacent seats in this category for your group. Choose a different section or reduce the quantity.');
                }
            }

            $selected = $selected->take($quantity)->values();
            EventSeat::query()->whereIn('id', $selected->pluck('id'))->update([
                'status' => 'held', 'hold_token' => $holdToken, 'hold_expires_at' => $expiresAt, 'updated_at' => now(),
            ]);

            return $selected->map(fn (EventSeat $seat): array => $this->locationForSeat($seat))->all();
        }, 3);
    }

    /** Backwards-compatible label response for older callers. */
    public function reserveForHold(TicketCategory $category, array $requestedLabels, int $quantity, string $holdToken, Carbon $expiresAt, ?string $requestedSection = null): array
    {
        return array_column($this->reserveLocationsForHold($category, $requestedLabels, $requestedSection, $quantity, $holdToken, $expiresAt), 'seat');
    }

    public function markSold(string $holdToken, int $orderId, array $ticketBySeat): void
    {
        foreach ($ticketBySeat as $eventSeatId => $ticketId) {
            $updated = EventSeat::query()->whereKey($eventSeatId)->where('hold_token', $holdToken)->where('status', 'held')->update([
                'status' => 'sold', 'order_id' => $orderId, 'ticket_id' => $ticketId,
                'hold_expires_at' => null, 'updated_at' => now(),
            ]);
            if ($updated !== 1) {
                throw new RuntimeException('The selected seat could not be finalized. Please retry checkout.');
            }
        }
    }

    public function releaseHold(string $holdToken): void
    {
        EventSeat::query()->where('hold_token', $holdToken)->where('status', 'held')->update([
            'status' => 'available', 'hold_token' => null, 'hold_expires_at' => null, 'updated_at' => now(),
        ]);
    }

    public function releaseExpired(?int $eventId = null): void
    {
        EventSeat::query()->where('status', 'held')->where('hold_expires_at', '<=', now())
            ->when($eventId, fn ($query) => $query->where('event_id', $eventId))
            ->update(['status' => 'available', 'hold_token' => null, 'hold_expires_at' => null, 'updated_at' => now()]);
    }

    public function locationForSeat(EventSeat $seat): array
    {
        return [
            'event_seat_id' => $seat->id,
            'type' => 'reserved',
            'section' => $seat->section_label,
            'row' => $seat->row_label ?: $this->rowFromLabel($seat->seat_label),
            'seat' => $seat->seat_label,
            'zone' => null,
        ];
    }

    public function normalizeSection(mixed $section): ?string
    {
        $section = strtoupper(trim((string) $section));

        return $section !== '' && preg_match('/\A[A-Z0-9][A-Z0-9 _-]{0,39}\z/', $section) === 1 ? $section : null;
    }

    private function syncConfiguredInventory(TicketCategory $category): void
    {
        foreach ($this->configuredSections($category) as $section) {
            foreach ($section['rows'] as $row) {
                foreach ($row['seats'] as $seatLabel) {
                    EventSeat::query()->firstOrCreate([
                        'event_id' => $category->event_id,
                        'ticket_category_id' => $category->id,
                        'section_label' => $section['label'],
                        'row_label' => $row['label'],
                        'seat_label' => $seatLabel,
                    ], ['status' => 'available']);
                }
            }
        }
    }

    private function seatForMap(EventSeat $seat): array
    {
        return [
            'id' => $seat->id,
            'label' => $seat->seat_label,
            'section' => $seat->section_label,
            'row' => $seat->row_label,
            'number' => $this->numberFromLabel($seat->seat_label),
            'status' => $seat->status === 'available' ? 'available' : $seat->status,
        ];
    }

    private function findAdjacentSeats(Collection $available, int $quantity): Collection
    {
        foreach ($available->groupBy(fn (EventSeat $seat): string => $seat->section_label.'|'.$seat->row_label) as $rowSeats) {
            $rowSeats = $rowSeats->sortBy(fn (EventSeat $seat): int => $this->numberFromLabel($seat->seat_label))->values();
            for ($index = 0; $index <= $rowSeats->count() - $quantity; $index++) {
                $window = $rowSeats->slice($index, $quantity)->values();
                if ($window->count() === $quantity && $this->areAdjacent($window)) {
                    return $window;
                }
            }
        }

        return collect();
    }

    private function assertAdjacentSeatModels(Collection $seats, int $quantity): void
    {
        if ($seats->count() !== $quantity || $seats->pluck('section_label')->unique()->count() !== 1 || $seats->pluck('row_label')->unique()->count() !== 1 || ! $this->areAdjacent($seats)) {
            throw new RuntimeException('Choose adjacent seats in the same verified section and row so your group can sit together.');
        }
    }

    private function areAdjacent(Collection $seats): bool
    {
        $numbers = $seats->map(fn (EventSeat $seat): int => $this->numberFromLabel($seat->seat_label))->sort()->values();
        for ($index = 1; $index < $numbers->count(); $index++) {
            if ($numbers[$index] !== $numbers[$index - 1] + 1) {
                return false;
            }
        }

        return true;
    }

    private function rowFromLabel(string $label): string
    {
        preg_match('/\A([A-Z]+)/', strtoupper($label), $matches);

        return $matches[1] ?? 'A';
    }

    private function numberFromLabel(string $label): int
    {
        preg_match('/(\d+)\z/', $label, $matches);

        return (int) ($matches[1] ?? 0);
    }
}
