<?php
require_once __DIR__ . '/program_workflow.php';

function ngoStages(): array
{
    return [
        1 => ['Local registration', 'Confirm the registration route and current requirements with the Narayanganj district office. Start with their dated checklist.', [
            'checklist' => 'District checklist and registration route',
            'name' => 'Name clearance and founding resolution',
            'constitution' => 'Constitution and membership register',
            'office' => 'Office evidence and area of work',
            'filing' => 'Application, payment receipts and correspondence',
            'certificate' => 'Issued registration certificate and conditions',
        ]],
        2 => ['Governance', 'Use the Board Committee register to prepare approved extracts. Record the next date each policy needs review.', [
            'board' => 'Board appointments and member profiles',
            'interests' => 'Conflict declarations and code of conduct',
            'safety' => 'Safeguarding and complaint procedures',
            'privacy' => 'Data protection and retention policy',
        ]],
        3 => ['Local projects and finance', 'Document a pilot in Narayanganj. Use aggregate results and redact beneficiary details before uploading.', [
            'bank' => 'Banking and tax documentation',
            'controls' => 'Budget, procurement and anti-fraud rules',
            'pilot' => 'Pilot proposal and local cooperation agreement',
            'impact' => 'Activity report and measured outcomes',
            'audit' => 'Annual statements and audit evidence',
        ]],
        4 => ['National expansion', 'Before entering another district, confirm which permissions apply to the proposed work.', [
            'scope' => 'Geographic permissions and board decision',
            'plan' => 'Expansion plan, staffing and risk assessment',
            'national' => 'Partner agreements and regional results',
        ]],
        5 => ['International partnerships', 'Check each partner’s due diligence requirements. Confirm applicable NGO Affairs Bureau permissions before receiving foreign donations.', [
            'english' => 'English organization profile and annual report',
            'partner' => 'Partner checks and proposal',
            'funding' => 'Foreign funding assessment and applicable approvals',
            'agreement' => 'Signed agreement and reporting obligations',
        ]],
        6 => ['Overseas operations', 'Only for work abroad. Label each file with the country and year. Confirm local obligations separately in each jurisdiction.', [
            'country' => 'Country assessment and board authorization',
            'overseas' => 'Local registration, tax and operating permissions',
            'crossborder' => 'Cross-border controls and safeguarding review',
            'renewals' => 'Reporting, renewals and local impact reports',
        ]],
    ];
}

function ngoStatus(array $row, string $today): string
{
    if (!empty($row['review_on']) && $row['review_on'] <= $today) return 'Review due';
    return ['done'=>'Reviewed','skip'=>'Not applicable','open'=>'In progress'][$row['state'] ?? ''] ?? 'To do';
}

function ngoFileType(string $bytes): string
{
    if ($bytes === '' || strlen($bytes) > 2097152) throw new InvalidArgumentException('Choose a nonempty file up to 2 MiB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if ($mime === 'application/pdf' && substr($bytes, 0, 5) === '%PDF-' && strpos(substr($bytes, -1024), '%%EOF') !== false) return 'pdf';
    if (in_array($mime, ['image/jpeg','image/png'], true) && @getimagesizefromstring($bytes)) {
        return $mime === 'image/png' ? 'png' : 'jpg';
    }
    throw new InvalidArgumentException('Choose a valid PDF, JPEG or PNG file.');
}

function ngoSave(PDO $db, string $task, int $actor, array $post, ?string $bytes): void
{
    $input = workflowFields([
        'note'=>['Notes must fit within 800 characters.',800,false],
        'label'=>['Provide a document title up to 120 characters.',120,$bytes !== null],
        'review_on'=>['Check the review date.',10,false],
    ], $post);
    $date = $input['review_on'];
    if (!workflowDate($date)) throw new InvalidArgumentException('Check the review date.');
    $ext = $bytes === null ? null : ngoFileType($bytes);
    $state = $post['state'] ?? '';
    $revision = filter_var($post['revision'] ?? null, FILTER_VALIDATE_INT);
    if (!in_array($state, ['open','done','skip'], true) || $revision === false || $revision < 0) {
        throw new InvalidArgumentException('Check the status or reload the page.');
    }
    if ($state === 'skip' && !$input['note']) throw new InvalidArgumentException('Explain why this item does not apply.');
    $db->beginTransaction();
    try {
        $params = [$state, $input['note'] ?? '', $date, $actor, $task];
        if ($revision === 0) {
            $db->prepare('INSERT INTO tmth_ngo_steps(state,note,review_on,updated_by,task,revision) VALUES(?,?,?,?,?,1)')->execute($params);
        } else {
            $q = $db->prepare('UPDATE tmth_ngo_steps SET state=?,note=?,review_on=?,updated_by=?,revision=revision+1 WHERE task=? AND revision=?');
            $q->execute([...$params, $revision]);
            if (!$q->rowCount()) throw new InvalidArgumentException('Another admin updated this step. Reload before saving.');
        }
        if ($bytes !== null) {
            $q = $db->prepare('INSERT INTO tmth_ngo_files(task,label,extension,uploaded_by,contents) VALUES(?,?,?,?,?)');
            $q->execute([$task,$input['label'],$ext,$actor,$bytes]);
        }
        if ($state === 'done') {
            $q = $db->prepare('SELECT id FROM tmth_ngo_files WHERE task=? LIMIT 1');
            $q->execute([$task]);
            if (!$q->fetchColumn()) throw new InvalidArgumentException('Upload evidence before marking this item reviewed.');
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
