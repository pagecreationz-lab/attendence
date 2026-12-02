document.querySelectorAll('[data-open]').forEach((button) => {
    button.addEventListener('click', () => document.getElementById(button.dataset.open).showModal());
});

document.querySelectorAll('[data-close]').forEach((button) => {
    button.addEventListener('click', () => button.closest('dialog').close());
});

document.querySelector('[data-reopen]')?.showModal();

document.querySelectorAll('[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
});

document.querySelectorAll('.attendance-form').forEach((form) => {
    const status = form.elements.status;
    const checkIn = form.elements.checked_in;
    const timeFields = ['checked_in', 'checked_out', 'break_started', 'break_ended', 'permission_started', 'permission_ended']
        .map((name) => form.elements[name]).filter(Boolean);

    function updateTimeFields() {
        const worked = ['Present', 'Late'].includes(status.value);
        timeFields.forEach((field) => field.disabled = !worked);
        checkIn.required = worked;
    }

    status.addEventListener('change', updateTimeFields);
    updateTimeFields();
});
