'use strict';

document.querySelectorAll('[data-gp-entry]').forEach((group) => {
    const form = group.closest('form');
    const target = form.elements.namedItem(group.dataset.gpEntry);
    const inputs = [...group.querySelectorAll('[data-gp-part]')];
    const feedback = group.querySelector('[data-gp-feedback]');
    const isPrescription = group.dataset.gpEntry === 'prescription';

    const selected = new Map();
    const add = group.querySelector('[data-gp-add]');
    const key = text => text.trim().toLowerCase();
    const buttons = [];
    function refreshSelection() {
        for (const button of buttons) {
            const active = selected.has(key(button.value));
            button.setAttribute('aria-pressed', String(active));
            button.textContent = (active ? '✓ ' : '+ ') + button.value;
            button.style.background = active ? '#00685e' : '';
            button.style.color = active ? '#fff' : '';
        }
        add.textContent = selected.size ? 'Add selected symptoms to history' : 'Add symptom to history';
        feedback.textContent = selected.size ? 'Selected: ' + [...selected.values()].join(', ') : '';
    }
    if (!isPrescription) {
        const symptom = inputs[0];
        const panel = document.createElement('div');
        const more = document.createElement('details');
        const title = document.createElement('summary');
        title.textContent = 'More symptoms';
        more.append(title);
        const hint = document.createElement('p');
        hint.textContent = 'Select multiple symptoms or type another below. Duration and severity apply to all selected symptoms. Add separately if they differ.';
        const common = ['Fever','Cough','Headache','Fatigue','Abdominal pain','Rash'];
        const names = [...new Set([...common, ...Array.from(symptom.list?.options || [], o => o.value)])];
        const rows = [panel, more].map(parent => {
            const row = document.createElement('div');
            row.className = 'rx-shortcuts';
            parent.append(row);
            return row;
        });
        function toggle(name) {
            const id = key(name);
            if (selected.has(id)) selected.delete(id);
            else selected.set(id, name);
            refreshSelection();
        }
        names.forEach((name, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.value = name;
            button.addEventListener('click', () => toggle(name));
            rows[Number(index >= common.length)].append(button);
            buttons.push(button);
        });
        symptom.closest('label').before(hint, panel, more);
        function collectSuggestion() {
            const match = names.find(name => key(name) === key(symptom.value));
            if (!match) return;
            selected.set(key(match), match);
            symptom.value = '';
            refreshSelection();
        }
        symptom.addEventListener('change', collectSuggestion);
        symptom.addEventListener('input', event => {
            if (!event.isComposing && (!event.inputType || event.inputType === 'insertReplacementText')) collectSuggestion();
        });
        refreshSelection();
    }

    function addEntry() {
        const missing = inputs.find((input) => !input.hasAttribute('data-gp-optional') && !input.value.trim());
        if (missing && !selected.size) {
            feedback.textContent = 'Enter ' + missing.dataset.gpPart.toLowerCase() + '.';
            missing.focus();
            return;
        }

        const details = inputs.slice(1).filter((input) => input.value.trim());
        const names = new Map(selected);
        const typed = inputs[0].value.trim();
        if (typed && !names.has(key(typed))) names.set(key(typed), typed);
        const entry = [...names.values()].map(name => [name, ...details.map(input =>
            input.dataset.gpPart + ': ' + input.value.trim()
        )].join('\n')).join('\n');
        const previous = target.value.trimEnd();
        const value = previous ? previous + (isPrescription ? '\n\n' : '\n') + entry : entry;

        if (value.length > target.maxLength) {
            feedback.textContent = 'The record is full. Shorten the existing text before adding this entry.';
            target.focus();
            return;
        }

        if (isPrescription && previous.split('\n').some(line =>
            line.trim().toLowerCase() === inputs[0].value.trim().toLowerCase()) &&
            !window.confirm('This exact medicine name already appears in the prescription. Add another entry?')) return;
        target.value = value;
        target.dispatchEvent(new Event('input', { bubbles: true }));
        inputs.forEach((input) => { input.value = ''; });
        if (!isPrescription) { selected.clear(); refreshSelection(); }
        feedback.textContent = isPrescription ? 'Medicine added to prescription.' : names.size + ' symptom(s) added to history.';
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
        if (event.defaultPrevented || (!selected.size && !inputs.some((input) => input.value.trim()))) return;
        event.preventDefault();
        feedback.textContent = isPrescription
            ? 'Add the medicine to the prescription or clear the medicine fields before saving.'
            : 'Add the symptom to the history or clear the symptom field before saving.';
        inputs[0].focus();
    });
    group.hidden = false;
});
document.querySelectorAll('[data-gp-entry="history"]').forEach(history => {
    const form = history.closest('form');
    const field = name => form.elements.namedItem(name);
    const review = field('prescription_reviewed');
    const rx = field('prescription');
    const next = form.querySelector('[value="share"]');
    function resize() {
        if (!rx) return;
        rx.style.height = 'auto';
        rx.style.height = Math.min(550, rx.scrollHeight + 12) + 'px';
        if (next) next.hidden = false;
    }
    resize();
    form.addEventListener('input', event => {
        if (event.target === rx) resize();
        if (rx && review?.checked && event.target.name && event.target !== review) {
            review.checked = false;
            const notice = form.querySelector('.gp-review-notice');
            if (notice) notice.textContent = rx.value.trim()
                ? 'The consultation changed. Review the prescription again before saving.' : '';
        }
    });
    const choices = {
        Severity: ['Mild', 'Moderate', 'Severe'],
        Route: ['Oral', 'Topical', 'Inhaled', 'Intranasal', 'Ophthalmic', 'Otic', 'Subcutaneous', 'Intramuscular', 'Intravenous'],
        Frequency: ['Once daily', 'Twice daily', 'Three times daily', 'At bedtime', 'Every morning'],
        'Additional instructions': ['Before meals', 'With meals', 'After meals', 'Shake well before use'],
        Duration: ['1 day', '2 days', '3 days', '5 days', '1 week', '2 weeks', '1 month']
    };
    const units = { Dose: ['mg','mL','micrograms','tablet(s)','drop(s)','puff(s)'], Quantity: ['tablets','capsules','mL','bottles'], Duration: ['hours','days','weeks','months'] };
    form.querySelectorAll('[data-gp-part]').forEach((input, index) => {
        const key = input.dataset.gpPart;
        if (!choices[key] && !units[key]) return;
        const list = document.createElement('datalist');
        list.id = 'rx-options-' + index;
        input.after(list);
        input.setAttribute('list', list.id);
        input.placeholder ||= units[key] ? 'Type a number or text' : 'Select or type';
        function refresh() {
            const number = input.value.trim();
            const options = units[key] && /^\d+(\.\d+)?$/.test(number)
                ? units[key].map(unit => number + ' ' + unit) : choices[key] || [];
            list.replaceChildren(...options.map(value => new Option(value, value)));
        }
        refresh();
        input.addEventListener('input', refresh);
        input.addEventListener('focus', refresh);
    });
    function shortcuts(anchor, options, apply) {
        const row = document.createElement('div');
        row.className = 'rx-shortcuts';
        options.forEach(text => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = text;
            button.addEventListener('click', () => apply(text));
            row.append(button);
        });
        anchor.after(row);
    }
    const meds = form.querySelector('#gp-medicines');
    if (meds) {
        const picker = document.createElement('select');
        picker.setAttribute('aria-label', 'Browse all medicines');
        const populate = () => picker.replaceChildren(new Option('Browse medicine list (' + meds.options.length + ')', ''),
            ...Array.from(meds.options, o => new Option(o.value, o.value)));
        populate();
        new MutationObserver(populate).observe(meds, {childList:true});
        meds.after(picker);
        picker.addEventListener('change', () => {
            const input = form.querySelector('[list="gp-medicines"]');
            if (picker.value && picker.value !== input.value && (![...meds.closest('fieldset').querySelectorAll('[data-gp-part]')].some(part => part.value.trim()) ||
                window.confirm('Replace the medicine and clear its previous directions?'))) {
                const group = meds.closest('fieldset');
                group.querySelector('[data-rx-clear]').click();
                input.value = picker.value;
                group.querySelector('[data-gp-part="Dose"]').focus();
            }
            picker.value = '';
        });
    }
    for (const [name, items] of Object.entries({
        allergies: ['None known','Unknown'],
        current_medicines: ['None reported','Unknown'],
        assessment: ['Working diagnosis','Examination findings','Differential diagnosis'],
        recommendations: ['Investigations','Referral','Advice','Return precautions']
    })) {
        const target = field(name);
        if (!target) continue;
        const single = ['allergies','current_medicines'].includes(name);
        shortcuts(target.closest('label'), items, text => {
            if (single && target.value.trim() && !confirm('Replace the current entry?')) return;
            if (!single) {
                const start = target.value.split('\n').findIndex(line => line.startsWith(text + ':'));
                if (start >= 0) {
                    const end = target.value.split('\n').slice(0,start+1).join('\n').length;
                    target.focus();
                    target.setSelectionRange(end,end);
                    return;
                }
            }
            const entry = single ? text : (target.value.trimEnd() ? target.value.trimEnd() + '\n' : '') + text + ': ';
            if (entry.length <= target.maxLength) {
                target.value = entry;
                target.dispatchEvent(new Event('input', { bubbles:true }));
            }
            target.focus();
        });
    }
    const date = field('follow_up');
    if (date) shortcuts(date.closest('label'), ['3 days','7 days','14 days','30 days','Clear'], text => {
        const day = new Date();
        day.setDate(day.getDate() + (parseInt(text, 10) || 0));
        date.value = text === 'Clear' ? '' : [day.getFullYear(), String(day.getMonth()+1).padStart(2,'0'), String(day.getDate()).padStart(2,'0')].join('-');
        date.dispatchEvent(new Event('input', { bubbles:true }));
    });
});

function consultationLibrary(anchor, form) {
    const topics = [
        ['General visit', 'General', 'Main concern, onset and course'],
        ['Follow-up', 'Review', 'Changes since the previous visit'],
        ['Fever', 'Symptoms', 'Temperature readings, timing and symptoms'],
        ['Cough & cold', 'Symptoms', 'Duration, cough pattern and associated symptoms'],
        ['Headache', 'Symptoms', 'Onset, location, severity and pattern'],
        ['Digestive concerns', 'Symptoms', 'Abdominal symptoms, intake and bowel changes'],
        ['Skin concerns', 'Symptoms', 'Site, appearance, spread and exposures'],
        ['Joint & back pain', 'Symptoms', 'Location, movement and impact on daily life'],
        ['Diabetes review', 'Review', 'Glucose log and concerns since last review'],
        ['Blood pressure', 'Review', 'Home readings and measurement dates'],
        ['Child health', 'General', 'Caregiver concerns, feeding and activity'],
        ['Report review', 'Review', 'Test names, dates and reported findings']
    ];
    const targets = ['history', 'assessment', 'recommendations'].map(key => form.elements.namedItem(key));
    if (targets.some(field => !field)) return;
    const box = document.createElement('section');
    box.className = 'visit-library';
    box.innerHTML = `
    <style>
    .visit-library{background:#f4f9f9;border:1px solid #c9e1df;border-radius:18px;padding:clamp(12px,3vw,24px);margin:18px 0;color:#163a42;grid-column:1/-1;min-width:0}
    .visit-library header{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;background:none;color:inherit;padding:0;position:static}
    .visit-library h3{font-size:1.22rem;margin:0;color:inherit}
    .visit-library input[type=search]{width:min(100%,240px);background:white;border:1px solid #96bdb9;border-radius:10px;padding:10px;box-sizing:border-box}
    .visit-library .visit-options{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,170px),1fr));gap:9px;margin:16px 0}
    .visit-library button.visit-card{display:grid;gap:5px;text-align:left;background:white;color:#173e48;border:1px solid #cfdfdf;border-radius:11px;padding:12px;line-height:1.35;font-size:.96rem;font-weight:600;white-space:normal;box-shadow:0 2px 3px #103b4510}
    .visit-library .visit-card small{font-size:.69rem;letter-spacing:.08em;text-transform:uppercase;color:var(--ink)}
    .visit-library button.visit-card:hover,.visit-library button.visit-card[aria-pressed=true]{border-color:#00786e;background:#dcf5ef;box-shadow:inset 0 0 0 1px #00786e}
    .visit-library [hidden]{display:none!important}
    .visit-library .visit-editor{background:white;padding:16px;border-radius:12px;border-left:4px solid #00786e}
    .visit-library textarea{width:100%;box-sizing:border-box;min-height:66px;margin:5px 0 10px}
    .visit-library p{margin:8px 0;font-size:.92rem}
    </style>
    <header><h3>Consultation templates</h3><input type="search" aria-label="Search consultation templates" placeholder="Search 12 templates"></header>
    <p>Choose a visit type to open guided notes. Your existing notes stay in place.</p>
    <div class="visit-options"></div>
    <div class="visit-editor" hidden>
        <h3></h3>
        <label>History<textarea rows="2"></textarea></label>
        <label>Assessment<textarea rows="2" placeholder="Record your findings and impression"></textarea></label>
        <label>Recommendations<textarea rows="2" placeholder="Document your plan and follow-up"></textarea></label>
        <button type="button">Add to consultation</button>
        <button type="button">Cancel</button>
    </div>
    <p role="status"></p>`;
    anchor.before(box);
    const search = box.querySelector('input');
    const grid = box.querySelector('.visit-options');
    const editor = box.querySelector('.visit-editor');
    const notes = [...editor.querySelectorAll('textarea')];
    const status = box.querySelector('[role=status]');
    const dirty = () => notes.some(note => note.value.trim());
    let selected;
    function closeEditor() {
        notes.forEach(note => note.value = '');
        selected?.setAttribute('aria-pressed', 'false');
        selected = null;
        editor.hidden = true;
        status.textContent = '';
    }
    topics.forEach(([title, category, hint]) => {
        const card = document.createElement('button');
        card.type = 'button';
        card.className = 'visit-card';
        card.setAttribute('aria-pressed', 'false');
        const label = document.createElement('small');
        label.style.setProperty('--ink', {General:'#00685e',Review:'#5945a1',Symptoms:'#92510b'}[category]);
        label.textContent = category;
        card.append(label, title);
        grid.append(card);
        card.onclick = () => {
            if (selected !== card) {
                if (dirty() && !confirm('Discard unfinished template notes and switch?')) return;
                closeEditor();
                selected = card;
                card.setAttribute('aria-pressed', 'true');
                editor.hidden = false;
                editor.querySelector('h3').textContent = title;
                notes[0].placeholder = hint;
            }
            notes[0].focus();
        };
    });
    search.onkeydown = event => { if (event.key === 'Enter') event.preventDefault(); };
    search.oninput = () => {
        const query = search.value.trim().toLowerCase();
        [...grid.children].forEach((card,i) => {
            card.hidden = !topics[i].join(' ').toLowerCase().includes(query);
        });
        status.textContent = grid.querySelector('button:not([hidden])') ? '' : 'No matches. Try another visit type.';
    };
    const [apply, cancel] = editor.querySelectorAll('button');
    cancel.onclick = () => {
        if (!dirty() || confirm('Discard unfinished template notes?')) closeEditor();
    };
    apply.onclick = () => {
        if (!dirty()) {
            status.textContent = 'Enter at least one note first.';
            return;
        }
        const title = editor.querySelector('h3').textContent;
        const values = notes.map((note,i) => {
            const old = targets[i].value;
            return note.value.trim() ? (old ? old + '\n' : '') + title + ': ' + note.value.trim() : old;
        });
        const over = targets.findIndex((field,i) => field.maxLength >= 0 && values[i].length > field.maxLength);
        if (over >= 0) {
            status.textContent = 'Too long for ' + targets[over].name + '. Shorten the note and try again.';
            notes[over].focus();
            return;
        }
        targets.forEach((field,i) => {
            if (field.value === values[i]) return;
            field.value = values[i];
            field.dispatchEvent(new Event('input', {bubbles:true}));
        });
        closeEditor();
        status.textContent = title + ' notes added. Review the consultation before saving.';
    };
    form.addEventListener('submit', event => {
        if (!dirty()) return;
        event.preventDefault();
        status.textContent = 'Add your template notes or cancel them before saving.';
        apply.focus();
    });
}
document.querySelectorAll('[data-gp-entry="history"]').forEach(anchor => {
    consultationLibrary(anchor, anchor.closest('form'));
});

function visitAge(value, now) {
    if (!value) return '';
    const [year, month, day] = value.split('-').map(Number);
    const today = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate());
    const born = Date.UTC(year, month - 1, day);
    if (born > today) return 'Check date of birth — future date';
    const months = (now.getFullYear() - year) * 12 + now.getMonth() + 1 - month - Number(now.getDate() < day);
    const count = months >= 24 ? Math.floor(months / 12) : months >= 1 ? months : (today - born) / 86400000;
    const unit = months >= 24 ? 'year' : months >= 1 ? 'month' : 'day';
    return 'Age · ' + count + ' ' + unit + (count === 1 ? '' : 's');
}

document.querySelectorAll('form.workflow-form').forEach(form => {
    const field = name => form.elements.namedItem(name);
    const history = form.querySelector('[data-gp-entry="history"]');
    if (!history || !field('assessment')) return;
    form.classList.add('gp-visit');
    const top = document.createElement('div');
    top.className = 'gp-guide';
    top.innerHTML = `
    <style>
    form.gp-visit{max-width:60rem;margin-inline:auto;gap:1rem;padding:clamp(12px,2vw,26px);border:1px solid #cee0df;border-radius:20px;background:#fff;box-shadow:0 8px 32px #0b3d450b}
    .gp-visit .gp-guide{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:18px;border-radius:14px;background:linear-gradient(115deg,#103748,#09685d);color:white}
    .gp-guide div{flex:1 1 200px}
    .gp-guide strong{font-size:1.12rem}
    .gp-guide progress{display:block;margin-top:9px;width:100%;height:8px;accent-color:#53e1bf}
    .gp-guide button{background:white;color:#104f48;border:0;border-radius:9px}
    .gp-visit h3.gp-step{display:flex;align-items:center;gap:12px;margin:14px 0 0;color:#123f48;border-top:1px solid #d8e7e6;padding-top:20px;font-size:1.2rem}
    .gp-step span{background:#dcf4ed;color:#05614e;padding:6px 10px;font-size:.9rem;border-radius:8px}
    .gp-visit label{font-weight:600;color:#21434a}
    .gp-visit :is(input:not([type=checkbox]),textarea,select){box-sizing:border-box;min-width:0;max-width:100%;border:1px solid #91afa9;border-radius:9px;padding:11px;font:400 1rem/1.5 system-ui;background:#fcfefe;color:#172b36}
    .gp-visit :focus-visible{outline:3px solid #128478;outline-offset:3px}
    .gp-visit small.gp-note{color:#326259;font-size:.88rem;font-weight:500}
    .gp-visit .gp-lookup{display:flex;gap:8px;flex-wrap:wrap}
    .gp-lookup input{flex:1 1 16rem}
    .gp-visit .visit-library{margin:0}
    .gp-visit .visit-card{width:100%}
    .gp-visit .gp-create-id{padding:12px;background:#f0f7f7;border-radius:10px}
    .gp-visit .gp-create-id input{flex:none}
    .gp-visit .gp-save-error{outline:2px solid #ae2424;outline-offset:2px}
    .gp-visit .gp-review-notice:empty{display:none}
    .gp-visit [readonly]{background:#ecf2f2}
    .gp-visit [data-gp-feedback]{overflow-wrap:anywhere}
    .gp-visit textarea{resize:vertical}
    </style>
    <div><strong></strong><progress aria-label="Required fields completed"></progress></div>
    <button type="button">Next missing field ↓</button>`;
    form.prepend(top);
    const bar = top.querySelector('progress');
    const next = top.querySelector('button');
    const rx = field('prescription');
    const review = field('prescription_reviewed');
    if (rx && review) {
        const notice = document.createElement('p');
        notice.className = 'gp-review-notice';
        notice.setAttribute('role', 'status');
        const actions = form.querySelector('#rx-review');
        (actions || review.closest('label') || review).before(notice);
        const alert = document.createElement('p');
        alert.setAttribute('role', 'alert');
        alert.className = 'notice error';
        alert.hidden = true;
        let highlighted;
        function clearError() {
            alert.hidden = true;
            highlighted?.classList.remove('gp-save-error');
        }
        function showError(control, message) {
            clearError();
            highlighted = control;
            control.classList.add('gp-save-error');
            const anchor = control.closest('label') || control;
            anchor.before(alert);
            alert.textContent = message;
            alert.hidden = false;
            control.focus();
            alert.scrollIntoView({block: 'center'});
        }
        function syncReview() {
            review.required = !!rx.value.trim();
            const summary = form.querySelector('[data-rx-summary]');
            if (summary) {
                summary.hidden = !review.required;
                summary.querySelector('strong').textContent = [field('patient_name').value, field('patient_number')?.value, field('birth_date').value].filter(Boolean).join(' · ');
                summary.querySelector('.rx-copy').textContent = rx.value.trim() +
                    (field('follow_up').value ? '\n\nFollow-up · ' + field('follow_up').value : '');
                form.querySelector('[data-visit-save]').hidden = review.required;
            }
            if (review.checked || !review.required) notice.textContent = '';
        }
        syncReview();
        form.addEventListener('input', () => { clearError(); syncReview(); });
        let reporting = false;
        form.addEventListener('invalid', event => {
            if (reporting) return;
            reporting = true;
            setTimeout(() => { reporting = false; }, 0);
            showError(event.target, event.target === review
                ? 'Review the prescription and tick the confirmation before saving.'
                : event.target.validationMessage);
        }, true);
        form.addEventListener('submit', event => {
            if (event.defaultPrevented) return;
            if (event.submitter?.value === 'share' && !rx.value.trim()) {
                event.preventDefault();
                showError(rx, 'Enter the prescription here or use + Add medicine first.');
                return;
            }
            const missing = update();
            if (missing) {
                event.preventDefault();
                showError(missing, 'Complete this required field before saving.');
            }
        });
    }
    function update() {
        const items = [...form.querySelectorAll('[required]')];
        const missing = items.filter(el => el.type === 'checkbox' ? !el.checked : !el.value.trim() || !el.validity.valid);
        bar.max = items.length;
        bar.value = items.length - missing.length;
        top.querySelector('strong').textContent = bar.value + ' of ' + bar.max + ' required fields complete';
        next.hidden = !missing.length;
        return missing[0];
    }
    next.onclick = () => update()?.focus();
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    update();

    let step = 0;
    function heading(anchor, title) {
        if (!anchor) return;
        const h = document.createElement('h3');
        h.className = 'gp-step';
        const number = document.createElement('span');
        number.textContent = String(++step).padStart(2,'0');
        h.append(number, title);
        anchor.before(h);
    }
    heading(form.querySelector('.gp-id-panel, .gp-create-id'), 'Identity & consent');
    heading(field('allergies')?.closest('label'), 'Allergies & current medicines');
    heading(field('patient_name')?.closest('label'), 'Patient details');
    heading(form.querySelector('.visit-library') || history, 'Symptoms & history');
    heading(field('assessment').closest('label'), 'Assessment & plan');
    heading(form.querySelector('[data-gp-entry="prescription"]'), 'Prescription');
    heading(field('follow_up')?.closest('label'), 'Follow-up & review');

    function note(after) {
        const el = document.createElement('small');
        el.className = 'gp-note';
        after.after(el);
        return el;
    }
    for (const name of ['birth_date','follow_up']) {
        const input = field(name);
        if (!input) continue;
        const info = note(input);
        const refresh = () => {
            if (!input.value) { info.textContent = ''; return; }
            info.textContent = name === 'birth_date' ? visitAge(input.value, new Date()) :
                new Date(input.value + 'T12:00:00').toLocaleDateString('en-GB', {dateStyle:'full'});
        };
        input.addEventListener('input', refresh);
        refresh();
    }
    form.querySelectorAll('textarea[name]').forEach(area => {
        const count = note(area);
        const refresh = () => {
            count.textContent = area.value.length + ' / ' + area.maxLength;
            if (area !== rx) {
                area.style.height = 'auto';
                area.style.height = Math.min(area.scrollHeight + 4, 450) + 'px';
            }
        };
        area.addEventListener('input', refresh);
        refresh();
    });
    const meds = field('current_medicines');
    if (meds && form.querySelector('#gp-medicines')) {
        const row = document.createElement('div');
        row.className = 'gp-lookup';
        row.innerHTML = '<input list="gp-medicines" autocomplete="off" maxlength="200" placeholder="Find a current medicine by name" aria-label="Current medicine to add"><button type="button" class="rx-secondary">Add to current medicines</button>';
        meds.closest('label').before(row);
        const input = row.querySelector('input');
        const feedback = note(row);
        function append() {
            const value = input.value.trim();
            if (!value) { input.focus(); return; }
            const old = meds.value.trimEnd();
            if (old.split('\n').some(line => line.trim().toLowerCase() === value.toLowerCase())) {
                feedback.textContent = 'Already listed. Edit the existing entry or clear the search.';
                input.focus();
                return;
            }
            const replace = /^(none reported|unknown)$/i.test(old.trim());
            if (replace && !confirm('Replace the current medicine status with this medicine?')) return;
            const result = old && !replace ? old + '\n' + value : value;
            if (result.length > meds.maxLength) {
                feedback.textContent = 'Shorten the current medicines list before adding another.';
                return;
            }
            meds.value = result;
            meds.dispatchEvent(new Event('input', {bubbles:true}));
            input.value = '';
            feedback.textContent = 'Added to current medicines.';
            input.focus();
        }
        row.querySelector('button').onclick = append;
        input.oninput = () => { feedback.textContent = ''; };
        input.onkeydown = event => {
            if (event.key === 'Enter' && !event.isComposing) { event.preventDefault(); }
        };
        form.addEventListener('submit', event => {
            if (event.defaultPrevented || !input.value.trim()) return;
            event.preventDefault();
            feedback.textContent = 'Add or clear this current medicine before saving.';
            input.focus();
        });
    }
});

/* Local writing aid. Only fixed vocabulary is offered, never text from another record. */
const gpEnglishPhrases = [
    'the patient reports', 'the patient describes', 'the patient presents with',
    'the patient has been experiencing', 'the patient was seen for',
    'the patient states that', 'the patient would like to discuss',
    'patient reports', 'patient presents with', 'patient complains of',
    'according to the patient', 'according to the caregiver', 'as reported by',
    'a history of', 'history of present illness', 'past medical history',
    'family history of', 'previous history of', 'associated with',
    'accompanied by', 'aggravated by', 'relieved by', 'in relation to',
    'for the last', 'for the past', 'over the past', 'since the last visit',
    'at the time of', 'at the previous visit', 'in the morning',
    'in the evening', 'during the day', 'during the night', 'on both sides',
    'on the left side', 'on the right side', 'compared with the previous visit',
    'on examination', 'on physical examination', 'examination findings',
    'clinical assessment', 'working diagnosis', 'differential diagnosis',
    'general appearance', 'blood pressure', 'heart rate', 'respiratory rate',
    'oxygen saturation', 'body temperature', 'abdominal pain', 'joint pain',
    'shortness of breath', 'sore throat', 'loss of appetite', 'lower back pain',
    'duration of symptoms', 'onset of symptoms', 'severity of symptoms',
    'reported reaction to', 'current concern', 'reason for referral',
    'results of the', 'based on the', 'in view of', 'with respect to',
    'discussed with the patient', 'questions about', 'further evaluation',
    'follow-up visit', 'follow-up appointment', 'follow-up plan',
    'at the next visit', 'review of records', 'in addition to', 'as well as',
    'there is', 'there are', 'has been', 'have been', 'it was', 'it is',
    'would like to', 'with a history of', 'because of', 'related to'
];
const gpEnglishWords = [...new Set((gpEnglishPhrases.join(' ') + ' ' + `
    about above across after again against all almost along already also always
    among another any anything around asked available before began between both
    brought but can cannot change changes child children comes concerning continue
    could currently daily days describes did different difficult does during each
    early either end especially even every family feels first following frequently
    from further getting given gradual gradually had happens having help here hours
    however important information initial instead intermittent into issue keep known
    later less longer made main many may might minutes months more most much needs
    next normal noticed now often only other otherwise our past people person please
    possible previously problem problems recent recently recurrent reports requested
    same several should shows sometimes started still such than that their them then
    these they this those through time today together twice under until usually very
    weeks well were what when where which while will within without would years yesterday
    abdomen abnormal activity acute additional admission advice allergies allergy
    appetite assessment attention breathing cardiovascular caregiver chest chronic
    comfortable complaint complaints condition concerns congestion constipation
    consultation cough coughing dehydration development discomfort disease dizziness
    documentation episodes evaluation examination exercise fatigue fever findings
    frequency headache illness improvement increased infection inflammation injury
    investigations itching laboratory location medical medication medicines mild
    moderate movement nausea observation occasional onset patient persistent physical
    present pressure previous progress pulse rash reaction recommendations records
    referral regular relevant respiratory response results return review severe sleep
    sleeping stable stomach sudden swelling symptom symptoms tenderness throat treatment
    urinary vaccination vomiting weakness weight worsening
`).trim().split(/\s+/))].filter(word => word.length > 2);

function gpWritingMatches(value, cursor) {
    const left = value.slice(0, cursor);
    const part = left.match(/[a-z]+(?:-[a-z]*)?$/i)?.[0];
    if (!part || /[a-z0-9_@-]/i.test(value[cursor] || '') ||
        /[0-9_@-]$/.test(left.slice(0, -part.length))) return [];
    const candidates = [];
    const lower = left.toLowerCase();
    for (const phrase of gpEnglishPhrases) {
        for (let n = Math.min(phrase.length - 1, left.length); n >= Math.max(2, part.length); n--) {
            if (/[a-z0-9_@-]/i.test(left[left.length - n - 1] || '')) continue;
            if (!lower.endsWith(phrase.slice(0, n))) continue;
            candidates.push({text: phrase, n});
            break;
        }
    }
    const words = gpEnglishWords.filter(word => part.length >= 2 && word.startsWith(part.toLowerCase()) && word.length > part.length)
        .map(text => ({text, n:part.length}));
    candidates.sort((a,b) => b.n - a.n);
    return [...candidates.slice(0, 3), ...words, ...candidates.slice(3)].slice(0, 5).map(({text,n}) => {
        const suffix = text.slice(n);
        const prefix = left.slice(-n);
        return {label:prefix + suffix, suffix};
    });
}

document.querySelectorAll('form.gp-visit').forEach(form => {
    const guide = form.querySelector('.gp-guide');
    if (!guide) return;
    const tools = document.createElement('div');
    tools.className = 'gp-writing';
    tools.innerHTML = `<style>
    .gp-writing{display:flex;flex-wrap:wrap;align-items:center;gap:8px 16px;font-size:.88rem;color:#305d62}
    .gp-writing label{display:flex;align-items:center;gap:8px}
    .gp-writing input{width:18px;height:18px;accent-color:#076657}
    .gp-visit .gp-complete{display:flex;gap:6px;flex-wrap:wrap;background:#edf6f5;padding:9px;border-radius:10px;margin-top:-6px}
    .gp-visit .gp-complete[hidden]{display:none}
    .gp-visit .gp-complete button{background:white;color:#07574f;font:500 .94rem/1.4 system-ui;border:1px solid #95c8bf;border-radius:8px;padding:7px 11px;text-align:left;white-space:normal;overflow-wrap:anywhere}
    .gp-visit .gp-complete button:is(:hover,:focus){background:#096858;color:white}
    </style><label><input type="checkbox" checked> English writing suggestions</label>
    <span>Type in your notes. Alt + ↓ opens choices. Enter inserts a focused choice. Esc closes.</span>`;
    guide.after(tools);
    const enabled = tools.querySelector('input');
    const selector = 'textarea[name="history"],textarea[name="assessment"],textarea[name="recommendations"],textarea[name="allergies"],.visit-editor textarea';
    form.querySelectorAll(selector).forEach(area => {
        const row = document.createElement('div');
        row.className = 'gp-complete';
        row.hidden = true;
        row.setAttribute('role','group');
        row.setAttribute('aria-label','English completions');
        area.closest('label').after(row);
        const close = () => { row.hidden = true; row.replaceChildren(); };
        enabled.addEventListener('change', close);
        let composing = false;
        function show() {
            close();
            if (composing || !enabled.checked || document.activeElement !== area ||
                area.selectionStart !== area.selectionEnd) return;
            const at = area.selectionStart;
            const matches = gpWritingMatches(area.value, at);
            for (const match of matches) {
                if (area.maxLength >= 0 && area.value.length + match.suffix.length > area.maxLength) continue;
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = match.label;
                button.addEventListener('mousedown', event => event.preventDefault());
                button.onclick = () => {
                    if (area.selectionStart !== at || area.selectionEnd !== at || !enabled.checked) return close();
                    const space = at === area.value.length &&
                        (area.maxLength < 0 || area.value.length + match.suffix.length < area.maxLength) ? ' ' : '';
                    area.focus();
                    area.setRangeText(match.suffix + space, at, at, 'end');
                    area.dispatchEvent(new Event('input',{bubbles:true}));
                    close();
                };
                row.append(button);
            }
            row.hidden = !row.childElementCount;
        }
        area.addEventListener('compositionstart', () => { composing = true; close(); });
        area.addEventListener('compositionend', () => { composing = false; show(); });
        area.addEventListener('input', show);
        area.addEventListener('click', show);
        area.addEventListener('keydown', event => {
            if (event.isComposing || composing) return;
            if (event.altKey && event.key === 'ArrowDown') {
                show();
                if (!row.hidden) { event.preventDefault(); row.firstElementChild.focus(); }
            } else if (['Escape','ArrowLeft','ArrowRight','ArrowUp','ArrowDown','Home','End'].includes(event.key)) close();
        });
        row.addEventListener('keydown', event => {
            if (event.key === 'Escape') { area.focus(); close(); }
            if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                event.preventDefault();
                const item = event.key === 'ArrowRight' ? event.target.nextElementSibling : event.target.previousElementSibling;
                item?.focus();
            }
        });
        function leave() {
            setTimeout(() => {
                if (document.activeElement !== area && !row.contains(document.activeElement)) close();
            }, 0);
        }
        area.addEventListener('blur', leave);
        row.addEventListener('focusout', leave);
    });
});
