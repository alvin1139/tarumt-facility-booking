(() => {
    const form = document.querySelector('[data-availability-form]');

    if (!form) {
        return;
    }

    const minutesPerDay = 24 * 60;
    const halfHours = Array.from({length: 48}, (_, index) => index * 30);
    const quickDuration = form.querySelector('[data-duration-picker]');
    const durationButtons = Array.from(quickDuration.querySelectorAll('[data-duration-minutes]'));
    const result = document.getElementById('availability-result');

    function toMinutes(value) {
        if (!/^([01]\d|2[0-3]):[0-5]\d$/.test(value)) {
            return null;
        }

        const [hours, minutes] = value.split(':').map(Number);

        return hours * 60 + minutes;
    }

    function toTime(minutes) {
        return [
            String(Math.floor(minutes / 60)).padStart(2, '0'),
            String(minutes % 60).padStart(2, '0'),
        ].join(':');
    }

    function enhanceTimeInput(input) {
        const field = input.closest('[data-time-field]');
        const label = field.querySelector('label');
        const selector = document.createElement('select');
        let useExactTime = false;

        selector.id = input.id + '-picker';
        selector.required = true;
        label.htmlFor = selector.id;
        for (const attribute of ['aria-invalid', 'aria-describedby']) {
            if (input.hasAttribute(attribute)) {
                selector.setAttribute(attribute, input.getAttribute(attribute));
            }
        }
        input.setAttribute('aria-label', 'Exact ' + label.textContent.trim().toLowerCase());
        input.before(selector);

        function showExactInput(visible) {
            input.hidden = !visible;
            input.required = visible;
        }

        function refresh(after = null) {
            const selectedTime = toMinutes(input.value);
            const validSelection = selectedTime !== null && (after === null || selectedTime > after);
            const choices = new Set(halfHours.filter((time) => after === null || time > after));
            const daytime = document.createElement('optgroup');
            const otherTimes = document.createElement('optgroup');

            if (validSelection) {
                choices.add(selectedTime);
            }

            daytime.label = '08:00–21:00';
            otherTimes.label = 'Other times';

            for (const minutes of [...choices].sort((a, b) => a - b)) {
                const time = toTime(minutes);
                const group = minutes >= 8 * 60 && minutes <= 21 * 60 ? daytime : otherTimes;
                group.append(new Option(time, time));
            }

            selector.replaceChildren(new Option('Select a time', ''));
            for (const group of [daytime, otherTimes]) {
                if (group.children.length > 0) {
                    selector.append(group);
                }
            }
            selector.append(new Option('Enter exact time…', 'exact'));

            useExactTime ||= selectedTime !== null && !validSelection;
            selector.value = useExactTime ? 'exact' : input.value;
            showExactInput(useExactTime);
        }

        selector.addEventListener('change', () => {
            useExactTime = selector.value === 'exact';
            showExactInput(useExactTime);

            if (useExactTime) {
                input.focus();
            } else {
                input.value = selector.value;
                input.dispatchEvent(new Event('change', {bubbles: true}));
            }
        });

        return {
            refresh,
            set(minutes) {
                useExactTime = false;
                input.value = minutes === null ? '' : toTime(minutes);
            },
        };
    }

    const startInput = form.elements.start_time;
    const endInput = form.elements.end_time;
    const startPicker = enhanceTimeInput(startInput);
    const endPicker = enhanceTimeInput(endInput);

    function refreshEndChoices() {
        const start = toMinutes(startInput.value);
        const end = toMinutes(endInput.value);
        endPicker.refresh(start);

        for (const button of durationButtons) {
            const minutes = Number(button.dataset.durationMinutes);
            button.disabled = start === null || start + minutes >= minutesPerDay;
            button.setAttribute('aria-pressed', String(!button.disabled && end === start + minutes));
        }
    }

    startInput.addEventListener('change', () => {
        const start = toMinutes(startInput.value);
        const end = toMinutes(endInput.value);
        if (start !== null && (end === null || end <= start)) {
            const suggestedEnd = Math.min(start + 60, minutesPerDay - 1);
            endPicker.set(suggestedEnd > start ? suggestedEnd : null);
        }
        refreshEndChoices();
    });

    endInput.addEventListener('change', refreshEndChoices);
    form.addEventListener('change', () => {
        if (result) {
            result.hidden = true;
        }
    });

    for (const button of durationButtons) {
        button.addEventListener('click', () => {
            const start = toMinutes(startInput.value);
            const duration = Number(button.dataset.durationMinutes);

            if (start !== null && start + duration < minutesPerDay) {
                endPicker.set(start + duration);
                endInput.dispatchEvent(new Event('change', {bubbles: true}));
            }
        });
    }

    startPicker.refresh();
    refreshEndChoices();
    quickDuration.hidden = false;
})();
