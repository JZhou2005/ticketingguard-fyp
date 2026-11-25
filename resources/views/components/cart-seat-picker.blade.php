@php
    $category = $cartItem->item->ticketCategory;
    $state = $seatStates[$cartItem->id] ?? ['mode' => 'pending', 'selected' => [], 'locations' => []];
    $mode = $state['mode'];
    $selectedSeats = $state['selected'];
    $selectedLocations = $state['locations'] ?? [];
    $seatMap = $seatMaps[$cartItem->id] ?? ['verified' => false, 'sections' => [], 'rows' => [], 'fee' => 0];
    $seatFee = (float) ($seatMap['fee'] ?? $category?->seat_selection_fee ?? 0);
    $verified = (bool) ($seatMap['verified'] ?? false);
    $sections = $seatMap['sections'] ?? [];
    $activeSection = $cartItem->seat_section ?: ($mode === 'manual' ? ($sections[0]['label'] ?? null) : null);
    $rowLabels = collect($sections)
        ->flatMap(fn (array $section): array => array_keys($section['rows'] ?? []))
        ->map(fn ($row): string => (string) $row)
        ->unique()
        ->values();
    $initialRowSection = collect($sections)->first(fn (array $section): bool => ($section['label'] ?? null) === $activeSection)
        ?: ($sections[0] ?? []);
    $confirmed = $mode === 'auto' || ($verified && $mode === 'manual');
@endphp

<article class="cart-seat-picker" id="seat-line-{{ $cartItem->id }}"
    data-cart-seat-picker
    data-cart-item-id="{{ $cartItem->id }}"
    data-update-url="{{ route('cart.seats.update', $cartItem) }}"
    data-quantity="{{ $cartItem->quantity }}"
    data-seat-fee="{{ $seatFee }}"
    data-layout-verified="{{ $verified ? '1' : '0' }}"
    data-current-mode="{{ $mode }}"
    data-current-section="{{ $activeSection }}">
    <div class="cart-seat-picker-header">
        <div>
            <p class="eyebrow">{{ $category?->name ?? $cartItem->item->name }}</p>
            <h3>Choose {{ $cartItem->quantity }} seat{{ $cartItem->quantity === 1 ? '' : 's' }}</h3>
        </div>
        <span class="cart-seat-status {{ $mode === 'manual' ? 'is-ready' : ($mode === 'auto' ? 'is-auto' : 'is-needed') }}" data-seat-picker-status>
            @if($mode === 'manual') ✓ Seats selected @elseif($mode === 'auto') Auto assignment @else Seats needed @endif
        </span>
    </div>

    @if(! $verified)
        <div class="cart-seat-map-warning" role="status"><strong>Verified seat locations are not configured.</strong><span>The arena diagram is illustrative only. Automatic reserved allocation is available using transactional ticket stock, but this ticket will not promise a fictional section, row, or seat. Exact seat selection becomes available after the organiser supplies event-specific mapping.</span></div>
    @endif

    <div class="cart-seat-saved-summary" data-seat-saved-summary @if(! $confirmed) hidden @endif>
        <div>
            <strong data-seat-saved-label>
                @if($mode === 'manual') {{ $activeSection ? 'Section '.$activeSection.' · ' : '' }}Seats {{ implode(', ', $selectedSeats) }} @else {{ $activeSection ? 'Section '.$activeSection.' · ' : '' }}Seats assigned automatically within the selected category @endif
            </strong>
            <small data-seat-saved-note>
                @if($mode === 'manual') + RM {{ number_format(count($selectedLocations ?: $selectedSeats) * $seatFee, 2) }} seat-choice fee @else No seat-choice fee @endif
            </small>
        </div>
        <button type="button" class="button secondary small" data-seat-change>Change</button>
    </div>

    <div class="cart-seat-editor" data-seat-editor @if($confirmed) hidden @endif>
        <fieldset class="cart-seat-modes">
            <legend>How should we allocate the seats?</legend>
            <label class="cart-seat-mode-option">
                <input type="radio" name="seat-mode-{{ $cartItem->id }}" value="auto" data-seat-mode @checked($mode !== 'manual')>
                <span><strong>Best available together</strong><small>Included. We assign adjacent seats during protected checkout within this category.</small></span>
            </label>
            <label class="cart-seat-mode-option">
                <input type="radio" name="seat-mode-{{ $cartItem->id }}" value="manual" data-seat-mode @checked($mode === 'manual') @disabled(! $verified)>
                <span><strong>Choose exact seats</strong><small>Pick {{ $cartItem->quantity }} adjacent seats in one verified section and row. + RM {{ number_format($seatFee, 2) }} per ticket.</small></span>
            </label>
        </fieldset>

        @if($verified)
            <div class="cart-seat-section-choice" data-seat-section-choice>
                <strong>Section for this group</strong><small>Optional for automatic assignment; required when choosing exact seats.</small>
                <div class="cart-seat-section-tabs" role="tablist" aria-label="Verified sections for automatic assignment">
                    <button type="button" class="cart-seat-section-tab {{ $activeSection === null ? 'is-active' : '' }}" data-seat-section-filter="" role="tab" aria-selected="{{ $activeSection === null ? 'true' : 'false' }}">Any verified section</button>
                    @foreach($sections as $section)
                        <button type="button" class="cart-seat-section-tab {{ $activeSection === $section['label'] ? 'is-active' : '' }}" data-seat-section-filter="{{ $section['label'] }}" role="tab" aria-selected="{{ $activeSection === $section['label'] ? 'true' : 'false' }}">Section {{ $section['label'] }} <small>{{ $section['available'] }} available</small></button>
                    @endforeach
                </div>
            </div>
            <div class="cart-seat-manual-controls" data-manual-seat-controls @if($mode !== 'manual') hidden @endif>
                <div class="cart-seat-row-heading">
                    <div><strong>Choose a section and row</strong><small data-seat-helper>Pick a section, then select adjacent seats in one row.</small></div>
                    <span data-seat-count aria-live="polite">{{ $mode === 'manual' ? count($selectedSeats) : 0 }}/{{ $cartItem->quantity }} selected</span>
                </div>
                <div class="cart-seat-row-tabs" role="tablist" aria-label="Available seat rows">
                    <button type="button" class="cart-seat-row-tab is-active" data-seat-row-filter="all" role="tab" aria-selected="true">All rows</button>
                    @foreach($rowLabels as $row)
                        @php($availableInRow = collect($initialRowSection['rows'][$row] ?? [])->where('status', 'available')->count())
                        <button type="button" class="cart-seat-row-tab" data-seat-row-filter="{{ $row }}" role="tab" aria-selected="false" @disabled($availableInRow < $cartItem->quantity)>Row {{ $row }} <small data-seat-row-available>{{ $availableInRow }}</small></button>
                    @endforeach
                </div>
                <div class="cart-seat-grid-wrap" data-cart-seat-grid-wrap tabindex="0" aria-label="Seat picker. Use arrow keys to move between seats.">
                    <div class="cart-seat-grid" data-cart-seat-grid>
                        @foreach($sections as $section)
                            @foreach($section['rows'] as $row => $rowSeats)
                                <div class="cart-seat-row" data-cart-seat-row="{{ $row }}" data-seat-section="{{ $section['label'] }}">
                                    <span class="cart-seat-row-label">{{ $row }}</span>
                                    <div class="cart-seat-row-buttons">
                                        @foreach($rowSeats as $seat)
                                            @php($seatNumber = (int) $seat['number'])
                                            @php($isSelected = $activeSection === $section['label'] && in_array($seat['label'], $selectedSeats, true))
                                            <button type="button"
                                                class="cart-seat-button {{ $seat['status'] !== 'available' ? 'is-unavailable' : '' }} {{ $isSelected ? 'is-selected' : '' }}"
                                                data-cart-seat
                                                data-seat-label="{{ $seat['label'] }}"
                                                data-seat-section="{{ $section['label'] }}"
                                                data-seat-row="{{ $row }}"
                                                data-seat-number="{{ $seatNumber }}"
                                                data-seat-status="{{ $seat['status'] }}"
                                                aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                                                aria-label="Section {{ $section['label'] }}, row {{ $row }}, seat {{ $seat['label'] }}{{ $seat['status'] !== 'available' ? ', unavailable' : '' }}"
                                                @disabled($seat['status'] !== 'available')>
                                                <span>{{ str_pad((string) $seatNumber, 2, '0', STR_PAD_LEFT) }}</span><b aria-hidden="true">✓</b>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                </div>
                <p class="cart-seat-legend"><span class="legend-available">Available</span><span class="legend-selected">Selected</span><span class="legend-unavailable">Unavailable</span></p>
            </div>
        @endif

        <div class="cart-seat-editor-actions">
            <button type="button" class="button secondary" data-seat-clear @disabled(! $verified)>Clear</button>
            <button type="button" class="button accent" data-seat-save @disabled(! $verified)>Confirm seats</button>
        </div>
        <p class="cart-seat-feedback" data-seat-feedback role="status" aria-live="polite"></p>
    </div>
</article>
