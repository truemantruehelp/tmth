<?php
$symptoms = [
    'Abdominal pain', 'Back pain', 'Blood in stool', 'Blurred vision', 'Chest pain',
    'Chills', 'Constipation', 'Cough', 'Diarrhoea', 'Difficulty swallowing', 'Dizziness',
    'Ear pain', 'Fatigue', 'Fever', 'Headache', 'Heartburn', 'Itching', 'Joint pain',
    'Loss of appetite', 'Muscle pain', 'Nasal congestion', 'Nausea', 'Painful urination',
    'Palpitations', 'Rash', 'Runny nose', 'Shortness of breath', 'Sore throat', 'Vomiting',
    'Weight loss', 'Wheezing',
];

?>
<fieldset data-gp-entry="history" hidden>
    <legend>Add a symptom</legend>
    <label>Symptom
        <input type="text" list="gp-symptoms" maxlength="150" autocomplete="off" data-gp-part="Symptom">
    </label>
    <datalist id="gp-symptoms">
        <?php foreach ($symptoms as $symptom): ?>
            <option value="<?= programEscape($symptom) ?>"></option>
        <?php endforeach; ?>
    </datalist>
    <button type="button" data-gp-add>Add symptom to history</button>
    <p role="status" data-gp-feedback></p>
</fieldset>
