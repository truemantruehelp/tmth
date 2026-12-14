'use strict';

document.querySelectorAll('[data-gp-prescription-tools]').forEach((panel) => {
    const group = panel.closest('[data-gp-entry="prescription"]');
    const form = group && group.closest('form');
    const prescription = form && form.elements.namedItem('prescription');
    const token = panel.dataset.token;
    const templates = panel.querySelector('[data-gp-template-select]');
    const nameInput = panel.querySelector('[data-gp-template-name]');
    const templateFeedback = panel.querySelector('[data-gp-template-feedback]');
    const medicineFeedback = group.querySelector('[data-gp-medicine-feedback]');
    const medicineInput = group.querySelector('[data-gp-part]');
    const datalist = group.querySelector('datalist#gp-medicines');

    const preview = panel.querySelector('[data-rx-preview]');
    function updatePreview() {
        preview.textContent = templates.selectedOptions[0]?.dataset.content || '';
        preview.hidden = !preview.textContent;
    }
    templates.addEventListener('change', updatePreview);
    updatePreview();
    group.querySelector('[data-rx-clear]').addEventListener('click', () => {
        group.querySelectorAll('[data-gp-part]').forEach(input => { input.value = ''; });
        group.querySelector('[data-gp-feedback]').textContent = '';
        medicineInput.focus();
    });

    async function save(payload) {
        const response = await fetch('gp_prescription_tools.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({ ...payload, token })
        });
        const result = await response.json();
        if (!response.ok || !result.ok) {
            throw new Error(result.error || 'Could not save. Try again.');
        }
        return result;
    }

    function showMessage(node, message, isError = false) {
        node.textContent = message;
        node.classList.toggle('error', isError);
    }

    panel.querySelector('[data-gp-template-use]').addEventListener('click', () => {
        const option = templates.selectedOptions[0];
        if (!option || !option.value || !prescription) {
            showMessage(templateFeedback, 'Choose a saved template first.', true);
            return;
        }
        if (prescription.value.trim() && !window.confirm('Replace the current prescription text with this template?')) {
            return;
        }
        if (option.dataset.content.length > prescription.maxLength) {
            showMessage(templateFeedback, 'This template is longer than the prescription field allows.', true);
            return;
        }
        prescription.value = option.dataset.content;
        prescription.dispatchEvent(new Event('input', { bubbles: true }));
        showMessage(templateFeedback, 'Template added. Review every medicine and instruction before saving.');
        prescription.focus();
    });

    panel.querySelector('[data-gp-template-save]').addEventListener('click', async () => {
        const name = nameInput.value.trim();
        const content = prescription ? prescription.value.trim() : '';
        if (!name || !content) {
            showMessage(templateFeedback, 'Enter a template name and prescription text first.', true);
            return;
        }
        try {
            const result = await save({ action: 'save_template', name, content });
            let option = [...templates.options].find((item) => item.value === String(result.id));
            if (!option) {
                option = document.createElement('option');
                templates.add(option);
            }
            option.value = String(result.id);
            option.textContent = result.name;
            option.dataset.name = result.name;
            option.dataset.content = result.content;
            templates.value = option.value;
            updatePreview();
            showMessage(templateFeedback, 'Template saved to your doctor account.');
        } catch (error) {
            showMessage(templateFeedback, error.message, true);
        }
    });

    panel.querySelector('[data-gp-template-delete]').addEventListener('click', async () => {
        const id = templates.value;
        if (!id) {
            showMessage(templateFeedback, 'Choose a saved template first.', true);
            return;
        }
        if (!window.confirm('Delete this personal prescription template?')) return;
        try {
            await save({ action: 'delete_template', id });
            templates.selectedOptions[0].remove();
            templates.value = '';
            updatePreview();
            showMessage(templateFeedback, 'Template deleted.');
        } catch (error) {
            showMessage(templateFeedback, error.message, true);
        }
    });

    group.querySelector('[data-gp-save-medicine]').addEventListener('click', async () => {
        const medicine = medicineInput.value.trim();
        if (!medicine) {
            showMessage(medicineFeedback, 'Enter a medicine name, strength and form first.', true);
            medicineInput.focus();
            return;
        }
        try {
            const result = await save({ action: 'save_medicine', medicine });
            const exists = [...datalist.options].some((option) => option.value.toLowerCase() === result.medicine.toLowerCase());
            if (!exists) {
                const option = document.createElement('option');
                option.value = result.medicine;
                datalist.append(option);
            }
            showMessage(medicineFeedback, 'Medicine name saved to your personal list. Verify the product and details before use.');
        } catch (error) {
            showMessage(medicineFeedback, error.message, true);
        }
    });
});
