(function () {
    const form = document.getElementById('ticket-selection-form');
    if (!form) return;

    const quantity = document.getElementById('ticket-quantity');
    const dropdown = document.getElementById('quantity-dropdown');
    const stepper = document.getElementById('quantity-stepper');
    const quantityDialog = document.querySelector('[data-quantity-dialog]');
    const quantityDialogOptions = Array.from(document.querySelectorAll('[data-quantity-option]'));
    const quantityDialogContinue = quantityDialog?.querySelector('[data-quantity-dialog-continue]');
    const quantityDialogOpeners = Array.from(document.querySelectorAll('[data-open-quantity-dialog]'));
    const quantityDialogClose = quantityDialog?.querySelector('[data-quantity-dialog-close]');
    const quantityControlButton = document.querySelector('[data-open-quantity-dialog]');
    const picker = form.querySelector('[data-seat-picker]');
    const maxSelectable = Number(form.dataset.maxSelectable || quantity?.max || 1);
    const price = Number(form.dataset.ticketPrice || 0);
    const fee = Number(picker?.dataset.seatFee || 0);
    const selectionBar = document.querySelector('[data-selection-summary]');
    const continueButton = document.querySelector('[data-continue-button]');
    const selectedCount = selectionBar?.querySelector('[data-selected-count]');
    const selectedSeatsText = selectionBar?.querySelector('[data-selected-seats]');
    const selectedTotal = selectionBar?.querySelector('[data-selected-total]');
    const holdStatus = selectionBar?.querySelector('[data-hold-status]');
    const tierOptions = Array.from(document.querySelectorAll('[data-tier-option]'));
    const optionCards = Array.from(document.querySelectorAll('[data-option-card]'));
    const filterChips = Array.from(document.querySelectorAll('[data-ticket-filter]'));
    const listView = document.querySelector('[data-ticket-list-view]');
    const detailView = document.querySelector('[data-seat-detail]');
    const sectionResults = document.querySelector('[data-section-results]');
    const detailTitle = document.querySelector('[data-seat-detail-title]');
    const detailCount = document.querySelector('[data-seat-detail-count]');
    const mapContainer = document.querySelector('.unifi-arena-map, .national-stadium-map');
    const mapSvg = mapContainer?.querySelector('svg');
    const mapScrollCanvas = mapContainer?.querySelector('.unifi-map-canvas');
    const mapViewport = mapSvg?.querySelector('[data-map-viewport]');
    const mapGroups = Array.from(mapSvg?.querySelectorAll('[data-map-tier-id]') || []);
    const verifiedSectionOptions = Array.from(document.querySelectorAll('[data-verified-map-section]'));
    const verifiedSectionDetail = document.querySelector('[data-verified-section-detail]');
    const mapPins = Array.from(document.querySelectorAll('[data-map-pin]'));
    const mapLabels = Array.from(document.querySelectorAll('[data-map-label-x]'));
    const mapSectionNodes = Array.from(mapSvg?.querySelectorAll('[data-map-section]') || []);
    const mapSectionCards = Array.from(document.querySelectorAll('[data-map-section-card]'));
    const mapTierFilters = Array.from(document.querySelectorAll('[data-map-tier-filter]'));
    const mapFilterStatus = document.querySelector('[data-map-filter-status]');
    const mapSelectionDetail = document.querySelector('[data-map-selection-detail]');
    const unifiSelectionCard = document.querySelector('[data-unifi-selection-card]');
    const unifiSelectionCategory = unifiSelectionCard?.querySelector('[data-unifi-selection-category]');
    const unifiSelectionLocation = unifiSelectionCard?.querySelector('[data-unifi-selection-location]');
    const unifiSelectionQuantity = unifiSelectionCard?.querySelector('[data-unifi-selection-quantity]');
    const unifiSelectionPrice = unifiSelectionCard?.querySelector('[data-unifi-selection-price]');
    const unifiSelectionAvailability = unifiSelectionCard?.querySelector('[data-unifi-selection-availability]');
    const unifiSelectionStatus = unifiSelectionCard?.querySelector('[data-unifi-selection-status]');
    const unifiSelectionNote = unifiSelectionCard?.querySelector('[data-unifi-selection-note]');
    const mapCurrentTierId = mapContainer?.dataset.mapCurrentTierId || form.dataset.currentTierId;
    const viewBox = mapSvg?.viewBox?.baseVal;
    const mapViewBox = {
        width: viewBox?.width || 720,
        height: viewBox?.height || 700,
        centerX: (viewBox?.x || 0) + (viewBox?.width || 720) / 2,
        centerY: (viewBox?.y || 0) + (viewBox?.height || 700) / 2,
    };
    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

    const seatButtons = picker ? Array.from(picker.querySelectorAll('[data-seat-toggle]')) : [];
    const seatInputs = picker ? Array.from(picker.querySelectorAll('[data-seat-input]')) : [];
    const grid = picker?.querySelector('[data-seat-grid]');
    const gridViewport = picker?.querySelector('[data-seat-grid-viewport]');
    const toolbar = picker?.querySelector('[data-seat-toolbar]');
    const bestAvailable = picker?.querySelector('[data-best-available]');
    const fitMessage = picker?.querySelector('[data-seat-fit-message]');
    const summary = picker?.querySelector('[data-seat-summary]');
    const modes = Array.from(form.querySelectorAll('input[name="choose_seats"]'));
    const autoPreview = form.querySelector('[data-auto-preview]');
    const autoPreviewSeats = form.querySelector('[data-auto-preview-seats]');
    const ticketSubtotal = form.querySelector('[data-ticket-subtotal]');
    const seatFeeTotal = form.querySelector('[data-seat-fee-total]');
    const methodTotal = form.querySelector('[data-method-total]');
    const dialogSelection = form.querySelector('[data-dialog-selection]');
    const seatPlanIntro = form.querySelector('[data-seat-plan-intro]');
    const seatFeeLabel = form.querySelector('[data-seat-fee-label]');
    const methodOptions = Array.from(form.querySelectorAll('[data-allocation-option]'));
    const sectionOptions = Array.from(document.querySelectorAll('[data-section-option]'));

    const quantityStorageKey = `ticketingguard:quantity:${form.dataset.userId || 'user'}:${form.dataset.eventId || 'concert'}`;
    let storedQuantity = null;
    let quantityDialogSeen = false;
    try {
        const remembered = Number(window.localStorage.getItem(quantityStorageKey));
        storedQuantity = Number.isFinite(remembered) && remembered > 0 ? remembered : null;
        quantityDialogSeen = window.localStorage.getItem(`${quantityStorageKey}:seen`) === '1';
    } catch (_) { /* Browser storage can be unavailable in private browsing. */ }
    let currentQuantity = Math.max(1, Math.min(Number(storedQuantity || quantity?.value || 1), maxSelectable || 1));
    let activeSection = null;
    let seatZoom = 1;
    let mapZoom = 1;
    let mapTx = 0;
    let mapTy = 0;
    let mapAnimation = null;
    let selectedMapSection = null;

    function ownSeatsMode() {
        return form.querySelector('input[name="choose_seats"]:checked')?.value === '1';
    }

    function clampQuantity(value) {
        return Math.max(1, Math.min(Number(value) || 1, maxSelectable || 1));
    }

    function ticketQuantityLabel(value) {
        return `${value} ticket${value === 1 ? '' : 's'}`;
    }

    function rememberQuantity(value) {
        try {
            window.localStorage.setItem(quantityStorageKey, String(value));
        } catch (_) { /* Continue without persistence if storage is blocked. */ }
    }

    function updateQuantityDialog() {
        quantityDialogOptions.forEach((option) => {
            const value = Number(option.dataset.quantityValue);
            const unavailable = value > maxSelectable;
            option.disabled = unavailable;
            option.setAttribute('aria-disabled', unavailable ? 'true' : 'false');
            option.setAttribute('aria-checked', value === currentQuantity ? 'true' : 'false');
            option.classList.toggle('selected', value === currentQuantity);
        });
        if (quantityControlButton) quantityControlButton.innerHTML = `${ticketQuantityLabel(currentQuantity)} <span aria-hidden="true">⌄</span>`;
        if (quantityDialogContinue) quantityDialogContinue.disabled = maxSelectable === 0;
    }

    function openQuantityDialog() {
        if (!quantityDialog || maxSelectable === 0) return;
        updateQuantityDialog();
        if (typeof quantityDialog.showModal === 'function' && !quantityDialog.open) quantityDialog.showModal();
    }

    function closeQuantityDialog(markSeen = true) {
        if (markSeen) {
            quantityDialogSeen = true;
            rememberQuantity(currentQuantity);
            try { window.localStorage.setItem(`${quantityStorageKey}:seen`, '1'); } catch (_) { /* Optional persistence. */ }
        }
        if (quantityDialog?.open) quantityDialog.close();
    }

    function selectedButtons() {
        return seatButtons.filter((button) => button.getAttribute('aria-pressed') === 'true');
    }

    function selectedLabels() {
        return selectedButtons().map((button) => button.dataset.seatLabel);
    }

    function clearSelection() {
        seatButtons.forEach((button) => {
            button.setAttribute('aria-pressed', 'false');
            button.classList.remove('selected');
        });
        seatInputs.forEach((input) => {
            input.checked = false;
            input.disabled = true;
        });
    }

    function rowWindows(rowButtons, wanted) {
        const available = rowButtons
            .filter((button) => button.dataset.seatStatus === 'available')
            .sort((left, right) => Number(left.dataset.seatNumber) - Number(right.dataset.seatNumber));
        const labels = new Set();
        for (let index = 0; index <= available.length - wanted; index++) {
            const window = available.slice(index, index + wanted);
            if (window.length === wanted && window.every((seat, seatIndex) => seatIndex === 0 || Number(seat.dataset.seatNumber) === Number(window[seatIndex - 1].dataset.seatNumber) + 1)) {
                window.forEach((seat) => labels.add(seat.dataset.seatLabel));
            }
        }
        return labels;
    }

    function fitLabels() {
        const labels = new Set();
        picker?.querySelectorAll('[data-seat-row]').forEach((row) => {
            rowWindows(Array.from(row.querySelectorAll('[data-seat-toggle]')), currentQuantity).forEach((label) => labels.add(label));
        });
        return labels;
    }

    function automaticPreviewLabels() {
        return seatButtons
            .filter((button) => button.dataset.seatStatus === 'available')
            .sort((left, right) => left.dataset.seatLabel.localeCompare(right.dataset.seatLabel))
            .slice(0, currentQuantity)
            .map((button) => button.dataset.seatLabel);
    }

    function setSelectedTier(tierId) {
        optionCards.forEach((card) => card.classList.toggle('selected', card.dataset.tierFilterId === String(tierId)));
        mapGroups.forEach((group) => group.classList.toggle('map-tier-selected', group.dataset.mapTierId === String(tierId)));
        mapTierFilters.forEach((filter) => filter.classList.toggle('selected', filter.dataset.mapTierFilter === String(tierId)));
    }

    function updateUnifiSelectionCard(node = null, tierId = null) {
        if (!unifiSelectionCard) return;
        const targetTierId = String(tierId || node?.dataset.mapTierId || mapCurrentTierId || '');
        const option = optionCards.find((card) => card.dataset.tierFilterId === targetTierId);
        const category = node?.dataset.mapSectionCategory || option?.dataset.optionCategory || unifiSelectionCard.dataset.selectionCategory || 'Ticket category';
        const sectionPrice = node?.dataset.mapSectionPrice || '';
        const price = sectionPrice || node?.dataset.mapPrice || option?.dataset.optionPrice || unifiSelectionCard.dataset.selectionPrice || '0.00';
        const sectionStock = node?.dataset.mapSectionStock || '';
        const stock = sectionStock || node?.dataset.mapAvailable || option?.dataset.tierStock || unifiSelectionCard.dataset.selectionStock || '0';
        const isSection = Boolean(node?.dataset.mapSectionLabel && sectionPrice);
        const type = node?.dataset.mapSectionType || '';
        const location = node
            ? (isSection ? 'Section ' + node.dataset.mapSectionLabel : node.dataset.mapSectionLabel + ' · ' + (type || 'Configured area'))
            : (option?.dataset.optionLocation || unifiSelectionCard.dataset.selectionLocation || 'Choose a configured area');
        const fee = option?.dataset.optionSeatFee || unifiSelectionCard.dataset.selectionSeatFee || '0.00';
        const exact = option?.dataset.optionExact === '1' || unifiSelectionCard.dataset.selectionExact === '1';
        const numericStock = Number(stock || 0);

        unifiSelectionCard.dataset.selectionTierId = targetTierId;
        unifiSelectionCard.dataset.selectionCategory = category;
        unifiSelectionCard.dataset.selectionPrice = price;
        unifiSelectionCard.dataset.selectionStock = stock;
        if (unifiSelectionCategory) unifiSelectionCategory.textContent = category;
        if (unifiSelectionLocation) unifiSelectionLocation.textContent = location;
        if (unifiSelectionQuantity) unifiSelectionQuantity.textContent = ticketQuantityLabel(currentQuantity);
        if (unifiSelectionPrice) unifiSelectionPrice.innerHTML = 'RM ' + Number(price).toFixed(2) + ' <small>per ticket</small>';
        if (unifiSelectionAvailability) unifiSelectionAvailability.textContent = isSection
            ? numericStock.toLocaleString() + ' available in section'
            : numericStock.toLocaleString() + ' category tickets';
        if (unifiSelectionStatus) {
            unifiSelectionStatus.textContent = numericStock >= currentQuantity ? 'Available' : (numericStock > 0 ? 'Only ' + numericStock + ' left' : 'Sold out');
            unifiSelectionStatus.classList.toggle('is-limited', numericStock < currentQuantity && numericStock > 0);
            unifiSelectionStatus.classList.toggle('is-sold-out', numericStock === 0);
        }
        if (unifiSelectionNote) {
            if (type.toLowerCase().includes('no reserved seat') || option?.dataset.optionLocation?.toLowerCase().includes('no reserved seat')) {
                unifiSelectionNote.textContent = 'This is an entry area. No reserved seat will be issued.';
            } else if (exact) {
                unifiSelectionNote.textContent = 'Exact seats can be chosen in the cart for RM ' + Number(fee).toFixed(2) + ' per ticket. Automatic allocation has no seat-choice fee.';
            } else {
                unifiSelectionNote.textContent = 'Seats are allocated within the selected category and confirmed again during checkout.';
            }
        }
    }

    function applyTicketFilter(filter) {
        filterChips.forEach((chip) => chip.classList.toggle('selected', filter === 'all' ? chip.dataset.ticketFilter === 'all' : chip.dataset.ticketFilter === String(filter)));
        optionCards.forEach((card) => {
            card.hidden = filter !== 'all' && card.dataset.tierFilterId !== String(filter);
        });
        const matchingMapCards = mapSectionCards.filter((card) => filter === 'all' || card.dataset.mapTierId === String(filter));
        mapSectionCards.forEach((card) => {
            card.hidden = filter !== 'all' && card.dataset.mapTierId !== String(filter);
        });
        const sectionResults = document.querySelector('[data-unifi-section-results], [data-national-section-results]');
        const emptyMessage = sectionResults?.querySelector('[data-map-section-empty]');
        // Standing and general-admission categories use named zones, not
        // reserved section cards. Hide the section panel for those filters so
        // unrelated reserved cards cannot look like the current selection.
        if (sectionResults) sectionResults.hidden = filter !== 'all' && matchingMapCards.length === 0;
        if (emptyMessage) emptyMessage.hidden = filter === 'all' || matchingMapCards.length > 0;
        updateUnifiSelectionCard(null, filter === 'all' ? mapCurrentTierId : filter);
    }

    function setMapSectionHighlight(node) {
        const tierId = node?.dataset.mapTierId || null;
        const label = node?.dataset.mapSectionLabel || null;
        mapSectionNodes.forEach((section) => {
            const sameSection = section === node;
            const sameTier = tierId && section.dataset.mapTierId === String(tierId);
            section.classList.toggle('map-section-selected', sameSection);
            section.classList.toggle('map-tier-selected', Boolean(sameTier));
        });
        mapSectionCards.forEach((card) => card.classList.toggle('is-selected', Boolean(tierId && card.dataset.mapTierId === String(tierId) && card.dataset.mapSectionLabel === String(label))));
        if (mapFilterStatus) mapFilterStatus.textContent = node ? `Showing ${node.dataset.mapSectionLabel} · ${node.dataset.mapSectionCategory}` : 'All illustrative sections';
        if (mapSelectionDetail) {
            const sectionPrice = node?.dataset.mapSectionPrice || '';
            const categoryPrice = node?.dataset.mapPrice || '';
            const sectionStock = node?.dataset.mapSectionStock || '';
            const categoryStock = node?.dataset.mapAvailable || '';
            const priceLabel = sectionPrice ? `section price RM ${sectionPrice}` : (categoryPrice ? `category price RM ${categoryPrice}` : 'price not configured');
            const stockLabel = sectionStock ? `${Number(sectionStock).toLocaleString()} section tickets available` : (categoryStock ? `${Number(categoryStock).toLocaleString()} category-wide stock` : 'availability not configured');
            mapSelectionDetail.textContent = node
                ? `${node.dataset.mapSectionLabel} · ${node.dataset.mapSectionCategory} · ${priceLabel} · ${stockLabel} · ${node.dataset.mapSectionType}. ${mapContainer?.classList.contains('map-is-illustrative') ? 'Illustrative filter only; exact location is not assigned.' : 'This section is mapped to the selected category.'}`
                : 'Select a numbered section or named zone to see its category, price scope, and current availability.';
        }
        updateUnifiSelectionCard(node, tierId);
    }

    function selectMapSection(node, shouldFilter = true) {
        if (!node) return;
        if (node.dataset.mapTierId && node.dataset.mapTierId !== String(mapCurrentTierId) && node.dataset.mapTierUrl) {
            window.location.assign(node.dataset.mapTierUrl + '#ticket-options');
            return;
        }
        selectedMapSection = node;
        const tierId = node.dataset.mapTierId;
        setSelectedTier(tierId);
        setMapSectionHighlight(node);
        if (shouldFilter) applyTicketFilter(tierId);
    }

    function highlightMapTier(tierId) {
        mapSectionNodes.forEach((section) => section.classList.toggle('map-tier-hover', section.dataset.mapTierId === String(tierId)));
        mapGroups.forEach((group) => group.classList.toggle('map-tier-hover', group.dataset.mapTierId === String(tierId)));
    }

    function selectVerifiedMapSection(option) {
        if (!option) return;
        if (option.dataset.mapTierId !== String(mapCurrentTierId)) {
            window.location.assign(option.dataset.mapSectionUrl);
            return;
        }

        verifiedSectionOptions.forEach((item) => item.classList.toggle('is-selected', item === option));
        const label = option.dataset.mapSectionLabel;
        const group = mapGroups.find((candidate) => candidate.dataset.mapTierId === String(mapCurrentTierId) && candidate.dataset.mapSectionLabel === label);
        mapGroups.forEach((candidate) => candidate.classList.toggle('map-section-active', candidate === group));
        if (group) centerMapOnGroup(group);
        if (verifiedSectionDetail) verifiedSectionDetail.textContent = `Section ${label} · ${option.dataset.mapSectionName} · ${option.dataset.mapSectionPrice} · ${option.dataset.mapSectionAvailable} available · ${option.dataset.mapSectionType}. This verified section is eligible for the selected category.`;
    }

    function updateSectionOptions(fitting) {
        if (!sectionOptions.length) return;
        let fittingSections = 0;
        sectionOptions.forEach((option) => {
            const row = option.dataset.sectionRow;
            const rowButtons = Array.from(picker?.querySelector(`[data-seat-row="${row}"]`)?.querySelectorAll('[data-seat-toggle]') || []);
            const rowFitLabels = new Set(rowButtons.map((button) => button.dataset.seatLabel).filter((label) => fitting.has(label)));
            const fits = rowFitLabels.size >= currentQuantity;
            option.classList.toggle('section-not-fit', !fits);
            option.classList.toggle('selected', option.dataset.sectionRow === activeSection);
            option.setAttribute('aria-pressed', option.dataset.sectionRow === activeSection ? 'true' : 'false');
            option.disabled = !fits;
            const fitLabel = option.querySelector('[data-section-fit-label]');
            if (fitLabel) fitLabel.textContent = fits ? `${currentQuantity} ticket${currentQuantity === 1 ? '' : 's'} together` : `Not enough for ${currentQuantity}`;
            if (fits) fittingSections++;
        });
        if (activeSection !== null && !sectionOptions.some((option) => option.dataset.sectionRow === activeSection && !option.disabled)) {
            activeSection = sectionOptions.find((option) => !option.disabled)?.dataset.sectionRow || null;
        }
        sectionOptions.forEach((option) => {
            option.classList.toggle('selected', option.dataset.sectionRow === activeSection);
            option.setAttribute('aria-pressed', option.dataset.sectionRow === activeSection ? 'true' : 'false');
        });
        const count = document.querySelector('[data-section-results-count]');
        if (count) count.textContent = `${fittingSections} row${fittingSections === 1 ? '' : 's'} fit ${currentQuantity} together`;
    }

    function updateTierFit() {
        tierOptions.forEach((option) => {
            const stock = Math.min(Number(option.dataset.tierStock || 0), Number(option.dataset.tierAllowance || 0));
            const fits = stock >= currentQuantity;
            option.classList.toggle('tier-not-fit', !fits);
            option.setAttribute('aria-disabled', fits ? 'false' : 'true');
            option.title = fits ? '' : `Not enough tickets together for ${currentQuantity}`;
            const line = option.querySelector('[data-card-line-one]');
            if (line && option.dataset.optionSeated === '1') line.textContent = option.dataset.optionExact === '1'
                ? `${currentQuantity} ticket${currentQuantity === 1 ? '' : 's'} together`
                : 'Reserved seating';
            const lineTwo = option.querySelector('[data-card-line-two]');
            if (lineTwo && option.dataset.optionSeated === '1') lineTwo.textContent = option.dataset.optionExact === '1'
                ? `Choose ${currentQuantity} seat${currentQuantity === 1 ? '' : 's'} in your cart`
                : 'Automatic allocation; exact location pending';
            const message = option.querySelector('[data-option-fit-message]');
            if (message) message.textContent = fits ? '' : (stock === 0 ? 'Sold out' : `Only ${stock} left, you chose ${currentQuantity}`);
        });
        mapGroups.forEach((group) => {
            const stock = Number(group.dataset.mapAvailable ?? group.dataset.mapSectionStock ?? 0);
            const fits = stock >= currentQuantity;
            group.classList.toggle('map-tier-not-fit', !fits);
            group.setAttribute('aria-disabled', fits ? 'false' : 'true');
            group.title = fits ? '' : `Not enough seats together for ${currentQuantity}`;
        });
        updateMapPins();
    }

    function showSeatDetail() {
        if (!detailView) return;
        if (detailTitle) detailTitle.textContent = ownSeatsMode() ? (activeSection ? `Choose seats in row ${activeSection}` : 'Choose your seats') : 'Automatic seat preview';
        if (detailCount) detailCount.textContent = `${currentQuantity} ticket${currentQuantity === 1 ? '' : 's'}`;
        if (listView) listView.hidden = true;
        detailView.hidden = false;
        refresh();
        detailView.querySelector('.detail-back-button')?.focus({ preventScroll: true });
    }

    function hideSeatDetail() {
        if (!detailView) return;
        detailView.hidden = true;
        if (listView) listView.hidden = false;
    }

    function updateSeats() {
        if (!picker) return;
        const ownSeats = ownSeatsMode();
        const selected = selectedButtons();
        const fitting = fitLabels();
        const availableCount = seatButtons.filter((button) => button.dataset.seatStatus === 'available').length;
        const canFit = fitting.size > 0;
        const previewLabels = automaticPreviewLabels();

        updateSectionOptions(fitting);
        if (sectionResults) sectionResults.hidden = !ownSeats;
        if (autoPreview) autoPreview.hidden = ownSeats;
        if (autoPreviewSeats) autoPreviewSeats.textContent = previewLabels.length === currentQuantity ? previewLabels.join(' · ') : 'Not enough seats available';
        methodOptions.forEach((option) => option.classList.toggle('selected', option.dataset.allocationOption === (ownSeats ? 'own' : 'auto')));
        if (seatPlanIntro) seatPlanIntro.textContent = ownSeats ? 'Choose adjacent seats in one row. Dark seats are your selection.' : 'Highlighted seats are only a preview; availability is checked again at checkout.';
        if (seatFeeLabel) seatFeeLabel.textContent = ownSeats ? `+ RM ${fee.toFixed(2)} per ticket` : 'Included · no seat-choice fee';

        picker.classList.toggle('own-seat-mode', ownSeats);
        if (gridViewport) gridViewport.hidden = false;
        if (toolbar) toolbar.hidden = !ownSeats;
        if (bestAvailable) bestAvailable.hidden = !ownSeats;
        if (fitMessage) fitMessage.textContent = canFit ? `${currentQuantity} ticket${currentQuantity === 1 ? '' : 's'} together available in highlighted rows` : `Not enough seats together for ${currentQuantity}`;

        picker.querySelectorAll('[data-seat-row]').forEach((row) => {
            const rowButtons = Array.from(row.querySelectorAll('[data-seat-toggle]'));
            const rowFits = rowButtons.some((button) => fitting.has(button.dataset.seatLabel));
            row.classList.toggle('seat-row-not-fit', ownSeats && !rowFits);
            row.hidden = ownSeats && activeSection !== null && row.dataset.seatRow !== activeSection;
            row.title = ownSeats && !rowFits ? `Not enough seats together for ${currentQuantity}` : '';
        });

        seatButtons.forEach((button) => {
            const selectedNow = button.getAttribute('aria-pressed') === 'true';
            const unavailable = button.dataset.seatStatus !== 'available';
            const cannotFit = ownSeats && !selectedNow && !fitting.has(button.dataset.seatLabel);
            const quantityReached = selected.length >= currentQuantity && !selectedNow;
            button.classList.toggle('auto-preview-seat', !ownSeats && previewLabels.includes(button.dataset.seatLabel));
            button.classList.toggle('seat-not-fit', ownSeats && !selectedNow && !fitting.has(button.dataset.seatLabel));
            button.disabled = !ownSeats || unavailable || cannotFit || quantityReached;
        });

        seatInputs.forEach((input) => {
            const selectedInput = selectedLabels().includes(input.value);
            input.disabled = !ownSeats || !selectedInput;
            input.checked = selectedInput;
        });

        if (summary) {
            summary.textContent = ownSeats
                ? `${selected.length}/${currentQuantity} seats selected${selected.length ? ` · ${selectedLabels().join(', ')}` : ''}${selected.length ? ` · + RM ${(selected.length * fee).toFixed(2)}` : ''}`
                : 'Automatic assignment is included. The preview is not a reservation; final seats are allocated at checkout.';
            summary.classList.toggle('warning', ownSeats && selected.length !== currentQuantity);
        }
        if (continueButton) continueButton.disabled = maxSelectable === 0 || (ownSeats && selected.length !== currentQuantity);
        if (holdStatus) holdStatus.textContent = ownSeats && selected.length === currentQuantity ? 'Seats are checked and locked transactionally at checkout' : 'Availability rechecked at checkout';
        if (availableCount < currentQuantity && ownSeats && summary) summary.textContent = `Only ${availableCount} seat${availableCount === 1 ? '' : 's'} remain available. Choose a smaller quantity.`;
        if (dialogSelection) dialogSelection.textContent = ownSeats ? (selected.length ? `Selected: ${selectedLabels().join(', ')}` : `Choose ${currentQuantity} seat${currentQuantity === 1 ? '' : 's'}`) : `Possible seats: ${previewLabels.join(', ') || 'not available'}`;
    }

    function updateSummary() {
        const ownSeats = ownSeatsMode();
        const selected = selectedLabels();
        if (selectedCount) selectedCount.textContent = `${currentQuantity} ticket${currentQuantity === 1 ? '' : 's'}`;
        if (selectedSeatsText) selectedSeatsText.textContent = ownSeats ? (selected.length === currentQuantity ? selected.join(', ') : `Choose ${currentQuantity} exact seat${currentQuantity === 1 ? '' : 's'}`) : `${ticketQuantityLabel(currentQuantity)} · seats chosen in cart`;
        const total = price * currentQuantity + (ownSeats ? currentQuantity * fee : 0);
        if (selectedTotal) selectedTotal.textContent = `RM ${total.toFixed(2)}`;
        if (ticketSubtotal) ticketSubtotal.textContent = `RM ${(price * currentQuantity).toFixed(2)}`;
        if (seatFeeTotal) seatFeeTotal.textContent = ownSeats ? `RM ${(fee * currentQuantity).toFixed(2)}` : 'Included';
        if (methodTotal) methodTotal.textContent = `RM ${total.toFixed(2)}`;
    }

    function refresh() {
        updateTierFit();
        updateSeats();
        updateSummary();
    }

    function syncQuantityControls(value) {
        if (dropdown) dropdown.value = String(value);
        if (stepper) {
            stepper.hidden = value < 6;
            stepper.value = Math.max(6, value);
        }
        updateQuantityDialog();
    }

    function setQuantity(value, askToClear = true) {
        const next = clampQuantity(value);
        if (next !== currentQuantity && askToClear && selectedLabels().length > 0 && !window.confirm('Changing the quantity will clear your current seat selection. Continue?')) {
            syncQuantityControls(currentQuantity);
            return false;
        }
        if (next !== currentQuantity) clearSelection();
        currentQuantity = next;
        if (quantity) quantity.value = next;
        rememberQuantity(next);
        syncQuantityControls(next);
        refresh();
        return true;
    }

    function focusNextSeat(button, direction) {
        const row = button.closest('[data-seat-row]');
        const rowButtons = row ? Array.from(row.querySelectorAll('[data-seat-toggle]')) : seatButtons;
        const next = rowButtons[rowButtons.indexOf(button) + direction];
        if (next) next.focus();
    }

    function applySeatZoom(next) {
        seatZoom = Math.max(1, Math.min(1.6, next));
        if (grid) grid.style.transform = `scale(${seatZoom})`;
        const resetButton = picker?.querySelector('[data-seat-zoom="reset"]');
        if (resetButton) resetButton.textContent = `${Math.round(seatZoom * 100)}%`;
    }

    function mapPointFromClient(clientX, clientY) {
        if (!mapSvg) return { x: mapViewBox.centerX, y: mapViewBox.centerY };
        const point = mapSvg.createSVGPoint();
        point.x = clientX;
        point.y = clientY;
        const matrix = mapSvg.getScreenCTM();
        if (!matrix) return { x: mapViewBox.centerX, y: mapViewBox.centerY };
        const local = point.matrixTransform(matrix.inverse());
        return { x: local.x, y: local.y };
    }

    function clampMapPan(tx, ty, zoom) {
        if (zoom <= 1.001) return { x: 0, y: 0 };
        const contentWidth = mapViewBox.width * zoom;
        const contentHeight = mapViewBox.height * zoom;
        const baseLeft = mapViewBox.centerX - zoom * mapViewBox.centerX;
        const baseTop = mapViewBox.centerY - zoom * mapViewBox.centerY;
        const baseRight = mapViewBox.centerX + zoom * (mapViewBox.width - mapViewBox.centerX);
        const baseBottom = mapViewBox.centerY + zoom * (mapViewBox.height - mapViewBox.centerY);
        const minX = contentWidth * 0.25 - baseRight;
        const maxX = mapViewBox.width - contentWidth * 0.25 - baseLeft;
        const minY = contentHeight * 0.25 - baseBottom;
        const maxY = mapViewBox.height - contentHeight * 0.25 - baseTop;
        return { x: Math.max(minX, Math.min(maxX, tx)), y: Math.max(minY, Math.min(maxY, ty)) };
    }

    function updateMapAnnotations() {
        const inverse = (1 / mapZoom).toFixed(5);
        mapPins.forEach((pin) => {
            const base = pin.dataset.mapBaseTransform;
            if (base) pin.setAttribute('transform', `${base} scale(${inverse})`);
            pin.querySelector('.pin-availability')?.classList.toggle('is-visible', mapZoom >= 1.5);
        });
        mapLabels.forEach((label) => {
            const x = Number(label.dataset.mapLabelX);
            const y = Number(label.dataset.mapLabelY);
            label.setAttribute('transform', `translate(${x} ${y}) scale(${inverse}) translate(${-x} ${-y})`);
        });
    }

    function updateMapPins() {
        if (!mapContainer || !mapPins.length) return;
        updateMapAnnotations();
        window.requestAnimationFrame(() => {
            const visible = mapPins.filter((pin) => {
                const owner = pin.closest('[data-map-tier-id]');
                const hidden = owner?.classList.contains('map-tier-not-fit');
                pin.classList.toggle('map-pin-not-fit', Boolean(hidden));
                return !hidden;
            }).sort((left, right) => {
                const leftOwner = left.closest('[data-map-tier-id]');
                const rightOwner = right.closest('[data-map-tier-id]');
                const leftSelected = leftOwner?.classList.contains('map-tier-selected') ? 1 : 0;
                const rightSelected = rightOwner?.classList.contains('map-tier-selected') ? 1 : 0;
                if (leftSelected !== rightSelected) return rightSelected - leftSelected;
                return Number(right.dataset.mapPrice || 0) - Number(left.dataset.mapPrice || 0);
            });
            const placed = [];
            visible.forEach((pin) => {
                pin.classList.remove('map-pin-overlap');
                const rect = pin.getBoundingClientRect();
                const overlaps = placed.some((other) => !(rect.right + 3 < other.left || rect.left - 3 > other.right || rect.bottom + 3 < other.top || rect.top - 3 > other.bottom));
                if (overlaps) pin.classList.add('map-pin-overlap');
                else placed.push(rect);
            });
        });
    }

    function setMapTransform() {
        if (!mapViewport) return;
        const clamped = clampMapPan(mapTx, mapTy, mapZoom);
        mapTx = clamped.x;
        mapTy = clamped.y;
        mapViewport.setAttribute('transform', `translate(${mapTx} ${mapTy}) translate(${mapViewBox.centerX} ${mapViewBox.centerY}) scale(${mapZoom}) translate(${-mapViewBox.centerX} ${-mapViewBox.centerY})`);
        updateMapPins();
    }

    function animateMapTo(nextZoom, nextTx, nextTy) {
        const targetPan = clampMapPan(nextTx, nextTy, nextZoom);
        if (mapAnimation) window.cancelAnimationFrame(mapAnimation);
        if (reducedMotion) {
            mapZoom = nextZoom;
            mapTx = targetPan.x;
            mapTy = targetPan.y;
            setMapTransform();
            return;
        }
        const start = { zoom: mapZoom, tx: mapTx, ty: mapTy, time: performance.now() };
        const duration = 250;
        const step = (now) => {
            const progress = Math.min(1, (now - start.time) / duration);
            const eased = 1 - Math.pow(1 - progress, 3);
            mapZoom = start.zoom + (nextZoom - start.zoom) * eased;
            mapTx = start.tx + (targetPan.x - start.tx) * eased;
            mapTy = start.ty + (targetPan.y - start.ty) * eased;
            setMapTransform();
            if (progress < 1) mapAnimation = window.requestAnimationFrame(step);
        };
        mapAnimation = window.requestAnimationFrame(step);
    }

    function resetMap() {
        animateMapTo(1, 0, 0);
    }

    function zoomMapAt(factor, clientX, clientY) {
        if (!mapSvg) return;
        const nextZoom = Math.max(1, Math.min(4, mapZoom * factor));
        if (nextZoom === mapZoom) return;
        const cursor = mapPointFromClient(clientX, clientY);
        const contentPoint = {
            x: (cursor.x - mapTx - mapViewBox.centerX) / mapZoom + mapViewBox.centerX,
            y: (cursor.y - mapTy - mapViewBox.centerY) / mapZoom + mapViewBox.centerY,
        };
        const nextTx = cursor.x - (mapViewBox.centerX + nextZoom * (contentPoint.x - mapViewBox.centerX));
        const nextTy = cursor.y - (mapViewBox.centerY + nextZoom * (contentPoint.y - mapViewBox.centerY));
        animateMapTo(nextZoom, nextTx, nextTy);
    }

    function panMapBy(dx, dy) {
        mapTx += dx;
        mapTy += dy;
        setMapTransform();
    }

    function centerMapOnGroup(group) {
        if (!group || !mapViewport) return;
        const box = group.getBBox();
        const targetZoom = Math.max(mapZoom, 1.65);
        const nextTx = mapViewBox.centerX - (mapViewBox.centerX + targetZoom * (box.x + box.width / 2 - mapViewBox.centerX));
        const nextTy = mapViewBox.centerY - (mapViewBox.centerY + targetZoom * (box.y + box.height / 2 - mapViewBox.centerY));
        animateMapTo(targetZoom, nextTx, nextTy);
    }

    function showSectionForMap(group, event) {
        if (!group) return;
        const mapSection = group.matches?.('[data-map-section]') ? group : group.closest?.('[data-map-section]');
        if (mapSection) {
            event.preventDefault();
            selectMapSection(mapSection);
            return;
        }
        if (group.classList.contains('map-tier-not-fit')) {
            event.preventDefault();
            return;
        }
        if (group.dataset.mapTierId !== mapCurrentTierId) return;
        event.preventDefault();
        setSelectedTier(group.dataset.mapTierId);
        centerMapOnGroup(group);
        const rowMatch = group.dataset.mapGroup?.match(/[A-H]/i)?.[0]?.toUpperCase();
        const option = sectionOptions.find((item) => item.dataset.sectionRow === rowMatch && !item.disabled);
        if (option) {
            activeSection = option.dataset.sectionRow;
            const ownMode = modes.find((mode) => mode.value === '1');
            if (ownMode) ownMode.checked = true;
        }
        if (group.dataset.mapTierId === mapCurrentTierId && optionCards.find((card) => card.dataset.tierFilterId === mapCurrentTierId)?.dataset.optionExact === '1') showSeatDetail();
    }

    function wireMapInteractions() {
        if (!mapContainer || !mapSvg || !mapViewport) return;
        const pointers = new Map();
        let gesture = null;
        let suppressClick = false;

        const pointerDistance = () => {
            const values = Array.from(pointers.values());
            return Math.hypot(values[0].x - values[1].x, values[0].y - values[1].y);
        };
        const pointerCenter = () => {
            const values = Array.from(pointers.values());
            return { x: (values[0].x + values[1].x) / 2, y: (values[0].y + values[1].y) / 2 };
        };

        mapContainer.addEventListener('wheel', (event) => {
            event.preventDefault();
            zoomMapAt(event.deltaY < 0 ? 1.18 : 1 / 1.18, event.clientX, event.clientY);
        }, { passive: false });
        mapContainer.addEventListener('dblclick', (event) => {
            event.preventDefault();
            zoomMapAt(1.35, event.clientX, event.clientY);
        });
        mapContainer.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight' || event.key === 'ArrowUp' || event.key === 'ArrowDown') {
                event.preventDefault();
                const amount = 32 / mapZoom;
                panMapBy(event.key === 'ArrowLeft' ? amount * -1 : event.key === 'ArrowRight' ? amount : 0, event.key === 'ArrowUp' ? amount * -1 : event.key === 'ArrowDown' ? amount : 0);
            } else if (event.key === '+' || event.key === '=') {
                event.preventDefault();
                zoomMapAt(1.25, mapContainer.getBoundingClientRect().left + mapContainer.clientWidth / 2, mapContainer.getBoundingClientRect().top + mapContainer.clientHeight / 2);
            } else if (event.key === '-') {
                event.preventDefault();
                zoomMapAt(1 / 1.25, mapContainer.getBoundingClientRect().left + mapContainer.clientWidth / 2, mapContainer.getBoundingClientRect().top + mapContainer.clientHeight / 2);
            } else if (event.key === '0') {
                event.preventDefault();
                resetMap();
            }
        });

        mapSvg.addEventListener('pointerdown', (event) => {
            if (event.button !== undefined && event.button !== 0) return;
            pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
            const interactiveSection = event.target.closest?.('[data-map-section]');
            if (!interactiveSection) mapSvg.setPointerCapture?.(event.pointerId);
            if (pointers.size === 1) {
                const point = mapPointFromClient(event.clientX, event.clientY);
                gesture = { type: 'drag', startPoint: point, startTx: mapTx, startTy: mapTy, moved: false };
            } else if (pointers.size === 2) {
                gesture = { type: 'pinch', lastDistance: pointerDistance(), lastCenter: pointerCenter(), moved: false };
            }
            if (!event.target.closest?.('[data-map-section]')) event.preventDefault();
        });
        mapSvg.addEventListener('pointermove', (event) => {
            if (!pointers.has(event.pointerId)) return;
            pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
            if (pointers.size === 1 && gesture?.type === 'drag') {
                const current = mapPointFromClient(event.clientX, event.clientY);
                const dx = current.x - gesture.startPoint.x;
                const dy = current.y - gesture.startPoint.y;
                gesture.moved ||= Math.hypot(dx, dy) > 5;
                mapTx = gesture.startTx + dx;
                mapTy = gesture.startTy + dy;
                mapContainer.classList.toggle('is-dragging', gesture.moved);
                setMapTransform();
            } else if (pointers.size >= 2 && gesture?.type === 'pinch') {
                const center = pointerCenter();
                const previousCenter = gesture.lastCenter;
                const previousPoint = mapPointFromClient(previousCenter.x, previousCenter.y);
                const currentPoint = mapPointFromClient(center.x, center.y);
                mapTx += currentPoint.x - previousPoint.x;
                mapTy += currentPoint.y - previousPoint.y;
                zoomMapAt(pointerDistance() / gesture.lastDistance, center.x, center.y);
                gesture.lastDistance = pointerDistance();
                gesture.lastCenter = center;
                gesture.moved = true;
            }
            event.preventDefault();
        });
        const finishPointer = (event) => {
            const moved = Boolean(gesture?.moved);
            pointers.delete(event.pointerId);
            mapContainer.classList.remove('is-dragging');
            if (moved) {
                suppressClick = true;
                window.setTimeout(() => { suppressClick = false; }, 80);
            }
            if (!pointers.size) gesture = null;
        };
        mapSvg.addEventListener('pointerup', finishPointer);
        mapSvg.addEventListener('pointercancel', finishPointer);
        mapSvg.addEventListener('click', (event) => {
            if (suppressClick) {
                event.preventDefault();
                event.stopPropagation();
                suppressClick = false;
                return;
            }
            showSectionForMap(event.target.closest('[data-map-tier-id]'), event);
        });

        mapContainer.querySelectorAll('[data-map-zoom]').forEach((button) => button.addEventListener('click', (event) => {
            event.stopPropagation();
            const rect = mapContainer.getBoundingClientRect();
            if (button.dataset.mapZoom === 'reset') resetMap();
            else zoomMapAt(button.dataset.mapZoom === 'in' ? 1.25 : 1 / 1.25, rect.left + rect.width / 2, rect.top + rect.height / 2);
        }));
    }

    seatButtons.forEach((button) => {
        button.addEventListener('click', () => {
            if (button.disabled) return;
            const wasSelected = button.getAttribute('aria-pressed') === 'true';
            if (!wasSelected && selectedButtons().length >= currentQuantity) return;
            button.setAttribute('aria-pressed', wasSelected ? 'false' : 'true');
            button.classList.toggle('selected', !wasSelected);
            const labels = selectedLabels();
            if (labels.length > 0 && labels.length <= currentQuantity) {
                const selectedRows = new Set(selectedButtons().map((seat) => seat.dataset.seatRowLabel));
                const numbers = selectedButtons().map((seat) => Number(seat.dataset.seatNumber)).sort((left, right) => left - right);
                const adjacent = selectedRows.size === 1 && numbers.every((number, index) => index === 0 || number === numbers[index - 1] + 1);
                if (!adjacent) {
                    button.setAttribute('aria-pressed', 'false');
                    button.classList.remove('selected');
                    if (summary) summary.textContent = 'Choose adjacent seats in the same row so your group can sit together.';
                }
            }
            refresh();
        });
        button.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                event.preventDefault();
                focusNextSeat(button, event.key === 'ArrowRight' ? 1 : -1);
            } else if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
                event.preventDefault();
                const row = button.closest('[data-seat-row]');
                const rows = row ? Array.from(picker.querySelectorAll('[data-seat-row]')) : [];
                const nextRow = rows[rows.indexOf(row) + (event.key === 'ArrowDown' ? 1 : -1)];
                const next = nextRow?.querySelector(`[data-seat-number="${button.dataset.seatNumber}"]`);
                if (next) next.focus();
            }
        });
    });

    modes.forEach((mode) => mode.addEventListener('change', () => {
        if (mode.value === '0') clearSelection();
        refresh();
    }));
    form.querySelector('[data-preview-auto]')?.addEventListener('click', showSeatDetail);
    form.querySelector('[data-open-seat-plan]')?.addEventListener('click', () => { activeSection = null; showSeatDetail(); });
    form.querySelector('[data-seat-done]')?.addEventListener('click', hideSeatDetail);
    form.querySelector('[data-seat-back]')?.addEventListener('click', hideSeatDetail);
    picker?.querySelectorAll('[data-seat-zoom]').forEach((button) => button.addEventListener('click', () => {
        applySeatZoom(button.dataset.seatZoom === 'in' ? seatZoom + .2 : button.dataset.seatZoom === 'out' ? seatZoom - .2 : 1);
    }));
    bestAvailable?.addEventListener('click', () => {
        clearSelection();
        const fitting = fitLabels();
        const rows = Array.from(picker.querySelectorAll('[data-seat-row]')).filter((row) => activeSection === null || row.dataset.seatRow === activeSection);
        let selected = [];
        for (const row of rows) {
            const available = Array.from(row.querySelectorAll('[data-seat-toggle]')).filter((button) => button.dataset.seatStatus === 'available').sort((left, right) => Number(left.dataset.seatNumber) - Number(right.dataset.seatNumber));
            for (let index = 0; index <= available.length - currentQuantity; index++) {
                const window = available.slice(index, index + currentQuantity);
                if (window.length === currentQuantity && window.every((seat, seatIndex) => fitting.has(seat.dataset.seatLabel) && (seatIndex === 0 || Number(seat.dataset.seatNumber) === Number(window[seatIndex - 1].dataset.seatNumber) + 1))) { selected = window; break; }
            }
            if (selected.length) break;
        }
        selected.forEach((button) => { button.setAttribute('aria-pressed', 'true'); button.classList.add('selected'); });
        if (!selected.length && summary) summary.textContent = `No ${currentQuantity} adjacent seats are currently available.`;
        refresh();
    });

    tierOptions.forEach((option) => option.addEventListener('click', (event) => {
        if (option.classList.contains('tier-not-fit')) event.preventDefault();
    }));
    sectionOptions.forEach((option) => option.addEventListener('click', () => {
        if (option.disabled) return;
        activeSection = option.dataset.sectionRow;
        clearSelection();
        const ownMode = modes.find((mode) => mode.value === '1');
        if (ownMode) ownMode.checked = true;
        showSeatDetail();
    }));

    optionCards.forEach((card) => {
        card.addEventListener('mouseenter', () => highlightMapTier(card.dataset.tierFilterId));
        card.addEventListener('focus', () => highlightMapTier(card.dataset.tierFilterId));
        card.addEventListener('mouseleave', () => setMapSectionHighlight(selectedMapSection));
        card.addEventListener('blur', () => setMapSectionHighlight(selectedMapSection));
        card.addEventListener('click', (event) => {
            if (card.classList.contains('tier-not-fit')) { event.preventDefault(); return; }
            setSelectedTier(card.dataset.tierFilterId);
            if (card.dataset.optionCurrent === '1' && card.dataset.optionSeated === '1' && card.dataset.optionExact === '1') {
                event.preventDefault();
                activeSection = null;
                showSeatDetail();
                const group = mapGroups.find((candidate) => candidate.dataset.mapTierId === card.dataset.tierFilterId);
                if (group) centerMapOnGroup(group);
            } else if (card.dataset.optionCurrent === '1') {
                event.preventDefault();
                applyTicketFilter(card.dataset.tierFilterId);
                const section = mapSectionNodes.find((candidate) => candidate.dataset.mapTierId === card.dataset.tierFilterId);
                if (section) selectMapSection(section, false);
            }
        });
    });
    mapSectionCards.forEach((card) => {
        const matchingSection = () => mapSectionNodes.find((section) => section.dataset.mapTierId === card.dataset.mapTierId && section.dataset.mapSectionLabel === card.dataset.mapSectionLabel);
        card.addEventListener('mouseenter', () => highlightMapTier(card.dataset.mapTierId));
        card.addEventListener('focus', () => highlightMapTier(card.dataset.mapTierId));
        card.addEventListener('mouseleave', () => setMapSectionHighlight(selectedMapSection));
        card.addEventListener('blur', () => setMapSectionHighlight(selectedMapSection));
        card.addEventListener('click', () => {
            const section = matchingSection();
            if (section) selectMapSection(section);
        });
    });
    mapSectionNodes.forEach((section) => section.addEventListener('click', (event) => {
        event.preventDefault();
        selectMapSection(section);
    }));
    mapTierFilters.forEach((filter) => filter.addEventListener('click', () => {
        const tierId = filter.dataset.mapTierFilter;
        const section = mapSectionNodes.find((candidate) => candidate.dataset.mapTierId === String(tierId));
        if (tierId !== String(mapCurrentTierId) && section?.dataset.mapTierUrl) {
            window.location.assign(section.dataset.mapTierUrl + '#ticket-options');
            return;
        }
        setSelectedTier(tierId);
        applyTicketFilter(tierId);
        if (section) selectMapSection(section);
        else if (mapFilterStatus) mapFilterStatus.textContent = `Showing ${filter.querySelector('small')?.textContent || 'selected category'}`;
    }));
    verifiedSectionOptions.forEach((option) => option.addEventListener('click', () => selectVerifiedMapSection(option)));
    mapGroups.forEach((group) => {
        group.addEventListener('mouseenter', () => {
            optionCards.forEach((card) => card.classList.toggle('tier-card-hover', card.dataset.tierFilterId === group.dataset.mapTierId));
            highlightMapTier(group.dataset.mapTierId);
        });
        group.addEventListener('mouseleave', () => {
            optionCards.forEach((card) => card.classList.remove('tier-card-hover'));
            setMapSectionHighlight(selectedMapSection);
        });
    });
    filterChips.forEach((chip) => chip.addEventListener('click', () => applyTicketFilter(chip.dataset.ticketFilter)));
    document.querySelector('[data-filter-toggle]')?.addEventListener('click', () => document.querySelector('[data-ticket-filters]')?.classList.toggle('filter-open'));
    quantityDialogOpeners.forEach((opener) => opener.addEventListener('click', openQuantityDialog));
    quantityDialogOptions.forEach((option) => option.addEventListener('click', () => {
        if (option.disabled) return;
        setQuantity(option.dataset.quantityValue);
        updateQuantityDialog();
    }));
    quantityDialogContinue?.addEventListener('click', () => closeQuantityDialog(true));
    quantityDialogClose?.addEventListener('click', () => closeQuantityDialog(true));
    quantityDialog?.addEventListener('cancel', () => closeQuantityDialog(true));
    dropdown?.addEventListener('change', () => setQuantity(dropdown.value));
    stepper?.addEventListener('change', () => setQuantity(stepper.value));
    quantity?.addEventListener('change', () => setQuantity(quantity.value));
    form.addEventListener('submit', (event) => {
        if (ownSeatsMode() && selectedLabels().length !== currentQuantity) {
            event.preventDefault();
            summary?.focus();
        }
    });

    syncQuantityControls(currentQuantity);
    if (storedQuantity !== null && storedQuantity !== currentQuantity) rememberQuantity(currentQuantity);
    setSelectedTier(mapCurrentTierId);
    // Keep the ticket list and configured section list in sync with the
    // category that opened this event page. This is especially important for
    // named standing/GA zones, which do not have numbered section cards.
    applyTicketFilter(mapCurrentTierId || 'all');
    if (mapSectionNodes.length) {
        const initialSection = mapSectionNodes.find((section) => section.dataset.mapTierId === String(mapCurrentTierId));
        if (initialSection) {
            selectedMapSection = initialSection;
            setMapSectionHighlight(initialSection);
            mapSectionCards.find((card) => card.dataset.mapTierId === String(mapCurrentTierId))?.scrollIntoView({ block: 'nearest' });
        }
    }
    refresh();
    if (quantityDialog && maxSelectable > 0 && !quantityDialogSeen && storedQuantity === null) {
        window.setTimeout(openQuantityDialog, 80);
    }
    wireMapInteractions();
    setMapTransform();
    if (mapScrollCanvas && window.innerWidth <= 1024 && mapScrollCanvas.scrollWidth > mapScrollCanvas.clientWidth) {
        mapScrollCanvas.scrollLeft = (mapScrollCanvas.scrollWidth - mapScrollCanvas.clientWidth) / 2;
    }
})();
