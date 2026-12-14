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
    <div class="rx-grid">
        <label>Duration (optional)<input data-gp-part="Duration" data-gp-optional maxlength="60" placeholder="Time since onset"></label>
        <label>Severity (optional)<input data-gp-part="Severity" data-gp-optional maxlength="60" placeholder="Select or type"></label>
    </div>
    <button type="button" data-gp-add>Add symptom to history</button>
    <p role="status" data-gp-feedback></p>
</fieldset>
