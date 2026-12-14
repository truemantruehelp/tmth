<?php
// Bangladesh starter catalogue. Each product is listed by exact strength and form.
// Square product listings: pid=147 (Ace), pid=33 (Fexo), pid=662 (Seclo MUPS),
// and barcode 894001220033 (Alatrol). Beximco's Napa product leaflet covers both Napa entries.
$medicines = [
    'Cetirizine 10 mg tablet (Alatrol)',
    'Fexofenadine hydrochloride 120 mg tablet (Fexo)',
    'Fexofenadine hydrochloride 180 mg tablet (Fexo)',
    'Omeprazole 20 mg gastro-resistant tablet (Seclo MUPS)',
    'Paracetamol 120 mg/5 mL syrup (Napa)',
    'Paracetamol 500 mg tablet (Ace)',
    'Paracetamol 500 mg tablet (Napa)',
    'Paracetamol 665 mg extended-release tablet (Ace XR)',
];
$medicines = array_values(array_unique(array_merge($medicines, $doctorMedicines ?? [])));
?>
<fieldset data-gp-entry="prescription" hidden>
    <legend>Add a medicine</legend>
    <p id="gp-medicine-help">Search the starter catalogue by generic or Bangladesh brand name, or type a medicine name with its strength and form.</p>
    <label>Medicine name, strength and form
        <input type="text" list="gp-medicines" maxlength="200" autocomplete="off"
               aria-describedby="gp-medicine-help" data-gp-part="Medicine name, strength and form">
    </label>
    <datalist id="gp-medicines">
        <?php foreach ($medicines as $medicine): ?>
            <option value="<?= programEscape($medicine) ?>"></option>
        <?php endforeach; ?>
    </datalist>
    <div class="rx-grid">
    <?php foreach (['Dose', 'Route', 'Frequency', 'Duration', 'Quantity', 'Additional instructions'] as $part): ?>
        <label><?= programEscape($part) ?>
            <input type="text" maxlength="150" autocomplete="off" data-gp-part="<?= programEscape($part) ?>"
                   <?= in_array($part, ['Quantity', 'Additional instructions'], true) ? 'data-gp-optional' : '' ?>>
        </label>
    <?php endforeach; ?>
    </div>
    <div class="gp-template-actions">
        <button type="button" data-gp-add>+ Add medicine</button>
        <button type="button" class="rx-secondary" data-rx-clear>Clear fields</button>
    </div>
    <p role="status" data-gp-feedback></p>
    <button type="button" class="rx-secondary" data-gp-save-medicine>Save name to my medicine list</button>
    <p data-gp-medicine-feedback role="status" aria-live="polite"></p>

    <details><summary>My prescription templates</summary>
    <section class="gp-prescription-tools" data-gp-prescription-tools
             data-token="<?= programEscape($prescriptionToolsToken ?? '') ?>">

        <p>Templates are private to your doctor account. Do not include patient-identifying details. Check each medicine and instruction before issuing.</p>
        <label>Saved templates
            <select data-gp-template-select>
                <option value="">Choose a template</option>
                <?php foreach ($prescriptionTemplates ?? [] as $template): ?>
                    <option value="<?= (int) $template['id'] ?>"
                            data-name="<?= programEscape($template['name']) ?>"
                            data-content="<?= programEscape($template['content']) ?>"><?= programEscape($template['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="rx-preview" data-rx-preview hidden></div>
        <div class="gp-template-actions">
            <button type="button" data-gp-template-use>Use selected template</button>
            <button type="button" data-gp-template-delete>Delete selected template</button>
        </div>
        <label>Template name
            <input type="text" maxlength="100" autocomplete="off" data-gp-template-name>
        </label>
        <button type="button" data-gp-template-save>Save current prescription as template</button>
        <p data-gp-template-feedback role="status" aria-live="polite"></p>
    </section></details>
</fieldset>
