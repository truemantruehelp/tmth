<?php
// One layout for the review screen, patient copy, print and PDF.
function gpDocument(array $record, int $id): string
{
    $letter = isset($record['institution']);
    $title = $letter ? 'Recommendation letter' : 'Prescription';
    $ref = ($letter ? 'RL-' : 'RX-') . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    $v = static fn(string $key): string => nl2br(programEscape((string) ($record[$key] ?? '')), false);
    ob_start();
    ?>
    <div class="gp-paper" style="color:#183847;line-height:1.55">
        <table style="width:100%;border-collapse:collapse;border-top:5px solid #007560">
            <tr>
                <td style="width:62%;padding:12px 0;border:0;color:#076453">
                    <strong style="font-size:15pt">True Man True Help</strong><br>
                    <span style="font-size:10pt">General Practice &nbsp; / &nbsp; Bangladesh</span>
                </td>
                <td style="text-align:right;padding:12px 0;border:0;font-size:10pt">
                    <strong>TMTH &nbsp; <?= $ref ?></strong><br><?= $v('created_at') ?>
                </td>
            </tr>
        </table>
        <h1 style="font-size:21pt;margin:10px 0 15px;color:#143a49"><?= $title ?></h1>
        <table style="width:100%;border-collapse:collapse">
            <tr>
                <td style="width:50%;background-color:#eaf6f3;padding:12px;vertical-align:top;border:0;border-left:3px solid #007560">
                    <div style="font-size:9pt;color:#076453">PATIENT</div>
                    <strong><?= $v('patient_name') ?></strong>
                    <?php if (!empty($record['birth_date'])): ?><br>Date of birth &nbsp; <?= $v('birth_date') ?><?php endif; ?>
                    <?php if (!empty($record['patient_number'])): ?><br>Patient ID &nbsp; <?= $v('patient_number') ?><?php endif; ?>
                </td>
                <td style="width:50%;background-color:#f0f4f7;padding:12px;vertical-align:top;border:0">
                    <div style="font-size:9pt;color:#34566a"><?= $letter ? 'REFERRING DOCTOR' : 'PRESCRIBER' ?></div>
                    <strong><?= $v('doctor_name') ?></strong><br>
                    BMDC &nbsp; <?= $v('registration_number') ?>
                    <?php if (!empty($record['contact'])): ?><br><?= $v('contact') ?><?php endif; ?>
                </td>
            </tr>
        </table>
        <?php if ($letter): ?>
            <p><strong>To &nbsp; <?= $v('recipient') ?></strong><br><?= $v('institution') ?></p>
            <p style="border-bottom:1px solid #b6d6d0;padding-bottom:10px"><strong>Re &nbsp; <?= $v('subject') ?></strong></p>
            <p>Dear <?= $v('recipient') ?>,</p>
            <?php foreach (['reason'=>'Reason for referral','summary'=>'Relevant clinical information','precautions'=>'Allergies and current medicines','request_text'=>'Requested assessment or support','reply'=>'Follow-up and feedback'] as $key=>$heading): ?>
                <?php if (!empty($record[$key])): ?>
                    <h3 style="color:#076453;font-size:11pt;margin:14px 0 3px"><?= $heading ?></h3>
                    <div><?= $v($key) ?></div>
                <?php endif; ?>
            <?php endforeach; ?>
            <p>Yours sincerely,</p>
        <?php else: ?>
            <?php if (isset($record['prescription_reviewed']) && !$record['prescription_reviewed']): ?>
                <p>Historical record · issued before review controls were introduced.</p>
            <?php endif; ?>
            <h2 style="font-size:14pt;color:#076453;margin:22px 0 10px">Rx &nbsp; Medication instructions</h2>
            <?php foreach (preg_split('/\R\s*\R/u', trim($record['prescription'])) as $block): ?>
                <div style="border-top:1px solid #c6ddd8;padding:10px 0;line-height:1.65"><?= nl2br(programEscape($block), false) ?></div>
            <?php endforeach; ?>
            <?php if (!empty($record['follow_up'])): ?><p style="background-color:#fff5dd;padding:10px"><strong>Follow-up</strong> &nbsp; <?= $v('follow_up') ?></p><?php endif; ?>
        <?php endif; ?>
        <div style="page-break-inside:avoid;margin-top:32px">
            <div style="border-top:1px solid #53727a;width:220px;padding-top:5px;font-size:10pt">Doctor’s signature</div>
            <strong><?= $v('doctor_name') ?></strong>
            <p style="font-size:9pt;color:#47606a;border-top:1px solid #c6ddd8;padding-top:8px">Confidential &nbsp; · &nbsp; tmth.online &nbsp; · &nbsp; <?= $ref ?></p>
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
}
