'use strict';

document.querySelectorAll('[data-gp-entry]').forEach((group) => {
    const form = group.closest('form');
    const target = form.elements.namedItem(group.dataset.gpEntry);
    const inputs = [...group.querySelectorAll('[data-gp-part]')];
    const feedback = group.querySelector('[data-gp-feedback]');
    const isPrescription = group.dataset.gpEntry === 'prescription';

    function addEntry() {
        const missing = inputs.find((input) => !input.hasAttribute('data-gp-optional') && !input.value.trim());
        if (missing) {
            feedback.textContent = 'Enter ' + missing.dataset.gpPart.toLowerCase() + '.';
            missing.focus();
            return;
        }

        const details = inputs.slice(1).filter((input) => input.value.trim());
        const entry = [inputs[0].value.trim(), ...details.map((input) =>
            input.dataset.gpPart + ': ' + input.value.trim()
        )].join('\n');
        const previous = target.value.trimEnd();
        const value = previous ? previous + (isPrescription ? '\n\n' : '\n') + entry : entry;

        if (value.length > target.maxLength) {
            feedback.textContent = 'The record is full. Shorten the existing text before adding this entry.';
            target.focus();
            return;
        }

        target.value = value;
        inputs.forEach((input) => { input.value = ''; });
        feedback.textContent = isPrescription ? 'Medicine added to prescription.' : 'Symptom added to history.';
        inputs[0].focus();
    }

    group.querySelector('[data-gp-add]').addEventListener('click', addEntry);
    group.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.isComposing && inputs.includes(event.target)) {
            event.preventDefault();
            addEntry();
        }
    });
    form.addEventListener('submit', (event) => {
        if (event.defaultPrevented || !inputs.some((input) => input.value.trim())) return;
        event.preventDefault();
        feedback.textContent = isPrescription
            ? 'Add the medicine to the prescription or clear the medicine fields before saving.'
            : 'Add the symptom to the history or clear the symptom field before saving.';
        inputs[0].focus();
    });
    group.hidden = false;
});
