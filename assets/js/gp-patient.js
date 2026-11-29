(() => {
    const input = document.querySelector('[data-gp-barcode]');
    if (!input) return;
    if (!input.hasAttribute('data-lookup')) {
        // A scanner's Enter suffix must not save an unfinished consultation.
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });
    }
    const printButton = document.querySelector('[data-print-patient]');
    printButton?.addEventListener('click', () => {
        document.body.setAttribute('data-print-card', '');
        window.print();
    });
    window.addEventListener('afterprint', () => document.body.removeAttribute('data-print-card'));
})();
