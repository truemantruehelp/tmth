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
        if (next) next.hidden = !rx.value.trim();
    }
    resize();
    form.addEventListener('input', event => {
        if (event.target === rx) resize();
        if (review && event.target.name && event.target !== review) review.checked = false;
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
            if (picker.value && (!input.value || input.value === picker.value ||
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
