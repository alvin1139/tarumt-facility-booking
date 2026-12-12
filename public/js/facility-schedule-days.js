document.querySelectorAll('[data-opening-days]').forEach(group => {
    const presets = group.querySelector('[data-opening-day-presets]');
    const dayCheckboxes = group.querySelectorAll('input[name="days_of_week[]"]');

    presets.querySelectorAll('[data-opening-day-count]').forEach(button => {
        button.addEventListener('click', () => {
            const lastDay = Number(button.dataset.openingDayCount);

            dayCheckboxes.forEach(checkbox => {
                checkbox.checked = Number(checkbox.value) <= lastDay;
            });
        });
    });

    presets.hidden = false;
});
