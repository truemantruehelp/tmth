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
    <?php foreach (['Dose', 'Route', 'Frequency', 'Duration', 'Quantity', 'Additional instructions'] as $part): ?>
        <label><?= programEscape($part) ?>
            <input type="text" maxlength="150" autocomplete="off" data-gp-part="<?= programEscape($part) ?>"
                   <?= in_array($part, ['Quantity', 'Additional instructions'], true) ? 'data-gp-optional' : '' ?>>
        </label>
    <?php endforeach; ?>
    <button type="button" data-gp-add>Add medicine to prescription</button>
    <p role="status" data-gp-feedback></p>
</fieldset>
