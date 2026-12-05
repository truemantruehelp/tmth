<?php
$values = $story ?? [];
$currentDisplayName = $values['display_name'] ?? 'TMTH applicant';
$currentSummary = $values['summary'] ?? '';
$currentApplication = (int) ($values['application_id'] ?? 0);
?>
<label>Link to an existing assistance application (optional)
    <select name="application_id">
        <option value="">No linked application</option>
        <?php foreach ($applications as $application): ?>
            <option value="<?= (int) $application['id'] ?>" <?= $currentApplication === (int) $application['id'] ? 'selected' : '' ?>>
                #<?= (int) $application['id'] ?> · <?= tmthStoryEsc($application['name'] ?: 'Applicant') ?> ·
                <?= tmthStoryEsc($application['fund_purpose'] ?: 'General assistance') ?> ·
                <?= tmthStoryEsc(substr((string) $application['application_date'], 0, 10)) ?>
            </option>
        <?php endforeach; ?>
    </select>
</label>
<label>Public display name (use “TMTH applicant” for an anonymous story)
    <input name="display_name" maxlength="100" value="<?= tmthStoryEsc($currentDisplayName) ?>" required>
</label>
<label>Short, factual public summary
    <textarea name="summary" maxlength="3000" rows="5" required><?= tmthStoryEsc($currentSummary) ?></textarea>
</label>
<p class="notice">Do not include NID numbers, phone numbers, email addresses, addresses, bank details, private medical details, or identifying information the applicant has not approved.</p>
<fieldset>
    <legend>Applicant consent</legend>
    <label><input type="checkbox" name="consent_recorded" value="1" <?= !empty($values['consent_recorded']) ? 'checked' : '' ?>>
        The applicant explicitly agreed to be interviewed or photographed. Required before adding media.
    </label>
    <label>How was consent recorded?
        <select name="consent_method">
            <option value="">Choose if consent was given</option>
            <option value="verbal" <?= ($values['consent_method'] ?? '') === 'verbal' ? 'selected' : '' ?>>Verbal confirmation recorded by staff</option>
            <option value="written" <?= ($values['consent_method'] ?? '') === 'written' ? 'selected' : '' ?>>Written consent</option>
        </select>
    </label>
    <label><input type="checkbox" name="consent_summary_public" value="1" <?= !empty($values['consent_summary_public']) ? 'checked' : '' ?>>
        The applicant agreed to publish the administrator-approved summary.
    </label>
    <label><input type="checkbox" name="consent_photos_public" value="1" <?= !empty($values['consent_photos_public']) ? 'checked' : '' ?>>
        The applicant agreed to publish the selected photos.
    </label>
    <label><input type="checkbox" name="consent_video_public" value="1" <?= !empty($values['consent_video_public']) ? 'checked' : '' ?>>
        The applicant agreed to publish the selected video.
    </label>
</fieldset>
<p>Consent choices are saved with the staff account and timestamp. Uncheck a choice if consent is withdrawn; a previously published story will be unpublished when saved.</p>
