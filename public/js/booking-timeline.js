const bookingTimeline = document.querySelector('[data-booking-timeline]');

if (bookingTimeline) {
    const filters = bookingTimeline.querySelector('[data-booking-filters]');
    const form = bookingTimeline.querySelector('[data-booking-form]');
    const slots = form.querySelector('[data-booking-slots]');
    const loadMessage = form.querySelector('[data-booking-load-message]');
    const loading = form.querySelector('[data-booking-loading]');
    const retry = form.querySelector('[data-booking-retry]');
    const endControl = form.querySelector('[data-booking-end-control]');
    const selection = form.querySelector('[data-booking-selection]');
    const summary = form.querySelector('[data-booking-summary]');
    const summaryFacility = summary.querySelector('[data-booking-summary-facility]');
    const summaryDate = summary.querySelector('[data-booking-summary-date]');
    const duration = summary.querySelector('[data-booking-duration]');
    const submit = form.querySelector('button[type="submit"]');
    const start = form.elements.start_time;
    const end = form.elements.end_time;
    const dateFormatter = new Intl.DateTimeFormat('en-GB', {
        weekday: 'short', day: 'numeric', month: 'short', year: 'numeric',
    });
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let pendingRequest;
    let selectionAnimation;

    function toMinutes(time) {
        const [hours, minutes] = time.split(':').map(Number);
        return hours * 60 + minutes;
    }

    function formatDuration(minutes) {
        const hours = Math.floor(minutes / 60);
        const remainder = minutes % 60;
        return [hours && hours + ' hr', remainder && remainder + ' min'].filter(Boolean).join(' ');
    }

    function updateSelection() {
        const hasSelection = Boolean(start.value && end.value);
        const message = hasSelection
            ? start.value + '–' + end.value + ' MYT'
            : 'Select an available time slot.';

        summary.toggleAttribute('data-has-selection', hasSelection);
        duration.hidden = !hasSelection;
        duration.textContent = hasSelection ? formatDuration(toMinutes(end.value) - toMinutes(start.value)) : '';
        if (selection.textContent !== message) {
            selection.textContent = message;
            selectionAnimation?.cancel();
            if (hasSelection && !reduceMotion.matches) {
                selectionAnimation = selection.animate?.(
                    [{ opacity: 0.55, transform: 'translateY(5px)' }, { opacity: 1, transform: 'translateY(0)' }],
                    { duration: 240, easing: 'cubic-bezier(.2,.7,.2,1)' },
                );
            }
        }

        slots.querySelectorAll('input[name="slot"]:enabled').forEach((input) => {
            const [slotStart, slotEnd] = input.value.split('/');
            input.closest('.booking-slot').classList.toggle(
                'booking-slot--in-range',
                hasSelection && slotStart >= start.value && slotEnd <= end.value,
            );
        });
    }

    function selectSlot() {
        const selected = slots.querySelector('input[name="slot"]:checked:enabled');
        const endTimes = selected ? selected.dataset.endTimes.split(',').filter(Boolean) : [];
        const hasSelection = endTimes.length > 0;

        start.value = hasSelection ? selected.value.split('/')[0] : '';
        start.disabled = !hasSelection;
        end.replaceChildren(...endTimes.map((time) => new Option(time, time)));
        if (hasSelection && endTimes.includes(selected.dataset.selectedEnd)) {
            end.value = selected.dataset.selectedEnd;
            delete selected.dataset.selectedEnd;
        }
        end.disabled = !hasSelection;
        endControl.hidden = endTimes.length < 2;
        submit.disabled = !hasSelection;
        updateSelection();
    }

    function showMessage(message) {
        loadMessage.textContent = message;
        loadMessage.hidden = !message;
    }

    function setLoading(isLoading) {
        loading.hidden = !isLoading;
        if (isLoading) {
            slots.setAttribute('aria-busy', 'true');
        } else {
            slots.removeAttribute('aria-busy');
        }
    }

    async function loadSlots() {
        pendingRequest?.abort();
        pendingRequest = undefined;
        slots.replaceChildren();
        selectSlot();
        retry.hidden = true;
        const facility = filters.elements.facility_id.value;
        const date = filters.elements.date.value;
        form.elements.facility_id.value = facility;
        form.elements.date.value = date;
        const selectedOption = filters.elements.facility_id.selectedOptions[0];
        summaryFacility.textContent = selectedOption?.dataset.facilityName || 'Choose a facility';
        const selectedDate = new Date(date + 'T00:00:00');
        summaryDate.textContent = Number.isNaN(selectedDate.getTime()) ? 'Choose a date' : dateFormatter.format(selectedDate);

        if (!facility || !date || !filters.elements.date.validity.valid) {
            setLoading(false);
            showMessage('Choose a facility and a date today or later.');
            return;
        }

        const request = new AbortController();
        pendingRequest = request;
        setLoading(true);
        showMessage('Loading time slots…');

        const pageUrl = new URL(filters.action);
        pageUrl.searchParams.set('facility_id', facility);
        pageUrl.searchParams.set('date', date);

        const url = new URL(bookingTimeline.dataset.bookingTimeline, window.location.href);
        url.search = pageUrl.search;
        url.searchParams.set('format', 'html');

        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                mode: 'same-origin',
                signal: request.signal,
            });
            if (request.signal.aborted) {
                return;
            }
            if (response.status === 401 || response.redirected) {
                window.location.assign(pageUrl);
                return;
            }
            if (!response.ok || !response.headers.get('Content-Type')?.includes('text/html')) {
                showMessage('Time slots could not be loaded.');
                retry.hidden = false;
                return;
            }

            const fragment = await response.text();
            if (request.signal.aborted) {
                return;
            }
            slots.innerHTML = fragment;
            showMessage('');
            history.replaceState(null, '', pageUrl);
        } catch {
            if (!request.signal.aborted) {
                showMessage('Time slots could not be loaded.');
                retry.hidden = false;
            }
        } finally {
            if (pendingRequest === request) {
                setLoading(false);
            }
        }
    }

    filters.addEventListener('change', loadSlots);
    filters.addEventListener('submit', (event) => {
        event.preventDefault();
        loadSlots();
    });
    slots.addEventListener('change', selectSlot);
    end.addEventListener('change', updateSelection);
    retry.addEventListener('click', loadSlots);
    selectSlot();
}
