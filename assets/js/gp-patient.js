(() => {
    const input = document.querySelector('[data-gp-barcode]');
    const normalize = value => value.replace(/[০-৯]/g, digit => String(digit.charCodeAt(0) - 0x09e6))
        .replace(/[\s-]/g, '');
    if (input) {
        input.addEventListener('input', () => { input.value = normalize(input.value); });
    }
    const find = document.querySelector('[data-check-patient]');
    const scan = document.querySelector('[data-focus-scanner]');
    const status = document.querySelector('[data-scan-status]');
    if (input && find && scan && status) {
        const form = input.form;
        const field = name => form.elements.namedItem(name);
        const first = field('register_patient');
        const name = field('patient_name');
        const dob = field('birth_date');
        let revision = 0;
        let loaded = null;
        const valid = () => /^[1-9][0-9]{11}$/.test(input.value);
        function invalidate() {
            revision++;
            for (const key of ['identity_confirmed', 'consent_confirmed', 'prescription_reviewed']) {
                const box = field(key);
                if (box?.checked) {
                    box.checked = false;
                    box.dispatchEvent(new Event('change', {bubbles:true}));
                }
            }
        }
        function refresh() {
            input.required = !first?.checked;
            find.disabled = first?.checked || !valid();
            input.setCustomValidity(first?.checked && input.value ? 'Clear the ID for a first visit or untick First visit.' : '');
            status.textContent = input.validationMessage && first?.checked ? input.validationMessage :
                first?.checked ? 'A new ID will be created when the visit is saved.' :
                valid() ? 'Choose Find patient or verify the recorded name and birth date manually.' :
                first ? 'Enter the 12-digit Patient ID from the card, or select First visit for a new patient.' : 'Enter the 12-digit ID already linked to this appointment.';
        }
        function changePatient() {
            invalidate();
            if (loaded && loaded.id !== input.value) {
                if (name.value === loaded.name) name.value = '';
                if (dob.value === loaded.dob) dob.value = '';
                loaded = null;
            }
            refresh();
        }
        input.addEventListener('input', changePatient);
        first?.addEventListener('input', changePatient);
        for (const control of [name, dob]) control.addEventListener('input', invalidate);
        scan.hidden = find.hidden = false;
        scan.onclick = () => {
            input.focus();
            input.select();
            status.textContent = 'Scan the barcode, then verify the patient details.';
        };
        refresh();
        find.onclick = async () => {
            if (!valid() || first?.checked) return;
            const number = input.value;
            const version = ++revision;
            find.disabled = true;
            status.textContent = 'Checking your consultation history…';
            try {
                const body = new URLSearchParams({action:'lookup_patient', patient_number:number,
                    token:field('token').value, nonce:field('nonce').value});
                const response = await fetch(form.action, {method:'POST', body, cache:'no-store', mode:'same-origin'});
                if (!response.ok) throw new Error();
                const result = await response.json();
                if (version !== revision || number !== input.value || first?.checked) return;
                if (!result.found) {
                    status.textContent = 'No match in your consultation history for this request. Verify the ID, name and recorded birth date manually. Do not issue a new ID for a returning patient.';
                    return;
                }
                if ((name.value && name.value !== result.name) || (dob.value && dob.value !== result.dob)) {
                    if (!window.confirm('Patient details differ. Replace the name and birth date with the saved details for this ID?')) {
                        status.textContent = 'No details replaced. Check the patient card before saving.';
                        return;
                    }
                }
                loaded = {id:number, name:result.name, dob:result.dob || ''};
                name.value = loaded.name;
                dob.value = loaded.dob;
                for (const control of [name, dob]) control.dispatchEvent(new Event('input', {bubbles:true}));
                status.textContent = 'Name and birth date loaded. Verify the patient, consent and all visit details before saving.';
                name.focus();
            } catch {
                if (version === revision) status.textContent = 'Lookup unavailable. Check your session or verify the details manually.';
            } finally {
                find.disabled = first?.checked || !valid();
            }
        };
        input.addEventListener('keydown', event => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            if (!find.disabled) find.click();
        });
    }

    const printButton = document.querySelector('[data-print-patient]');
    printButton?.addEventListener('click', () => {
        document.body.setAttribute('data-print-card', '');
        window.print();
    });
    window.addEventListener('afterprint', () => document.body.removeAttribute('data-print-card'));
})();
