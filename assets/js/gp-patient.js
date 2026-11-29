(() => {
    const input = document.querySelector('[data-gp-barcode]');
    if (input && !input.hasAttribute('data-lookup')) {
        // A scanner's Enter suffix must not save an unfinished consultation.
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });
    }
    const scan = document.querySelector('[data-focus-scanner]');
    const status = document.querySelector('[data-scan-status]');
    if (scan && status) {
        scan.hidden = false;
        scan.addEventListener('click', () => {
            input.focus();
            input.select();
            status.textContent = 'Scanner ready. Scan the barcode now, then confirm the patient details.';
        });
        input.addEventListener('input', () => {
            if (/^[1-9][0-9]{11}$/.test(input.value)) {
                status.textContent = 'Patient ID entered. Verify the patient’s identity before saving.';
            }
        });
    }

    const printButton = document.querySelector('[data-print-patient]');
    printButton?.addEventListener('click', () => {
        document.body.setAttribute('data-print-card', '');
        window.print();
    });
    window.addEventListener('afterprint', () => document.body.removeAttribute('data-print-card'));
})();
