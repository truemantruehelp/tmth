<?php
$values = $story ?? [];
$currentDisplayName = $values['display_name'] ?? 'TMTH applicant';
$currentSummary = $values['summary'] ?? '';
$currentApplication = (int) ($values['application_id'] ?? 0);
if ($currentApplication < 1 && empty($story)) {
    $requestedApplicationId = filter_input(INPUT_GET, 'application_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $currentApplication = $requestedApplicationId ? (int) $requestedApplicationId : 0;
}
?>
<label>Existing assistance application ID (optional; enter only an ID you are authorized to use)<small lang="bn">বিদ্যমান সহায়তা আবেদনের আইডি (ঐচ্ছিক)</small>
    <input name="application_id" type="number" min="1" step="1" value="<?= $currentApplication ?: '' ?>">
</label>
<label>Public display name (use “TMTH applicant” for an anonymous story)<small lang="bn">প্রকাশের নাম (পরিচয় গোপন রাখতে “TMTH applicant” লিখুন)</small>
    <input name="display_name" maxlength="100" value="<?= tmthStoryEsc($currentDisplayName) ?>" required>
</label>
<label>Short, factual public summary<small lang="bn">সংক্ষিপ্ত ও তথ্যনির্ভর প্রকাশযোগ্য বিবরণ</small>
    <textarea name="summary" maxlength="3000" rows="5" required><?= tmthStoryEsc($currentSummary) ?></textarea>
</label>
<p class="notice">Do not include NID numbers, phone numbers, email addresses, addresses, bank details, private medical details, or identifying information the applicant has not approved.<br><span lang="bn">এনআইডি, ফোন, ইমেইল, ঠিকানা, ব্যাংক তথ্য, ব্যক্তিগত চিকিৎসা-তথ্য বা আবেদনকারীর অনুমোদনহীন পরিচয় প্রকাশকারী তথ্য লিখবেন না।</span></p>
<fieldset>
    <legend>Applicant consent · আবেদনকারীর সম্মতি</legend>
    <label><input type="checkbox" name="consent_recorded" value="1" <?= !empty($values['consent_recorded']) ? 'checked' : '' ?>>
        The applicant explicitly agreed to be interviewed or photographed. Required before adding media.<br><span lang="bn">ভিডিও বা ছবি ধারণের আগে আবেদনকারীর স্পষ্ট সম্মতি নিন।</span>
    </label>
    <label>How was consent recorded?
        <select name="consent_method">
            <option value="">Choose if consent was given</option>
            <option value="verbal" <?= ($values['consent_method'] ?? '') === 'verbal' ? 'selected' : '' ?>>Verbal confirmation recorded by staff</option>
            <option value="written" <?= ($values['consent_method'] ?? '') === 'written' ? 'selected' : '' ?>>Written consent</option>
        </select>
    </label>
    <label><input type="checkbox" name="consent_summary_public" value="1" <?= !empty($values['consent_summary_public']) ? 'checked' : '' ?>>
        The applicant agreed to publish the administrator-approved summary.<br><span lang="bn">প্রশাসকের অনুমোদিত বিবরণ প্রকাশে আবেদনকারী সম্মতি দিয়েছেন।</span>
    </label>
    <label><input type="checkbox" name="consent_photos_public" value="1" <?= !empty($values['consent_photos_public']) ? 'checked' : '' ?>>
        The applicant agreed to publish the selected photos.<br><span lang="bn">নির্বাচিত ছবি প্রকাশে আবেদনকারী সম্মতি দিয়েছেন।</span>
    </label>
    <label><input type="checkbox" name="consent_video_public" value="1" <?= !empty($values['consent_video_public']) ? 'checked' : '' ?>>
        The applicant agreed to publish the selected video.<br><span lang="bn">নির্বাচিত ভিডিও প্রকাশে আবেদনকারী সম্মতি দিয়েছেন।</span>
    </label>
</fieldset>
<p>Consent choices are saved with the staff account and timestamp. Uncheck a choice if consent is withdrawn; a previously published story will be unpublished when saved.</p>
