<?php
require_once '../includes/config.php';
require_once '../includes/program_access.php';
require_once '../includes/program_workflow.php';

requireProgramAccess($pdo, true);
$page_title = 'Funding Opportunities';
$_SESSION['funding_token'] ??= bin2hex(random_bytes(32));
$fields = [
    'funder' => ['Funder', 160, true, 'text'],
    'opportunity' => ['Opportunity title or reference', 200, true, 'text'],
    'application_url' => ['Official application URL (HTTPS)', 500, true, 'url'],
    'deadline' => ['Application deadline', 10, false, 'date'],
    'budget_amount' => ['Amount requested', 14, false, 'text'],
    'next_step' => ['Concept note or next action', 2000, false, 'textarea'],
];
$programmes = ['school' => 'TMTH School', 'training' => 'Vocational Training Centre', 'other' => 'Other TMTH project'];
$stages = ['research' => 'Researching eligibility', 'partner' => 'Partner needed', 'draft' => 'Drafting', 'review' => 'Board review', 'ready' => 'Ready for submission', 'submitted' => 'Submitted', 'awarded' => 'Awarded', 'closed' => 'Closed'];
$currencies = ['BDT', 'GBP', 'USD', 'AUD', 'JPY', 'EUR'];
$portals = [
    ['UK Foreign, Commonwealth & Development Office', 'United Kingdom', 'Funding finder', 'Filter for Bangladesh, education or livelihoods. Read the call to see who can lead an application.', 'https://www.gov.uk/international-development-funding?location=bangladesh'],
    ['UK Aid Match', 'United Kingdom', 'UK lead required', 'Find a qualifying UK charity to lead if there is a round that fits your project.', 'https://www.gov.uk/international-development-funding/uk-aid-match'],
    ['Grants.gov', 'United States', 'Call-specific eligibility', 'Search for education or workforce training. Check whether a Bangladesh organisation can apply in the specific notice.', 'https://www.grants.gov/search-grants'],
    ['GlobalGiving', 'United States / international', 'Fundraising platform', 'Read the nonprofit joining process and prepare the documentation requested by the platform.', 'https://support.globalgiving.org/hc/en-us/articles/39772852954132-How-can-a-nonprofit-join-GlobalGiving'],
    ['Australian Direct Aid Program', 'Australia', 'Check local application round', 'Review education and livelihoods priorities and ask the Australian mission about the Bangladesh application window.', 'https://www.dfat.gov.au/people-to-people/direct-aid-program/direct-aid-program'],
    ['Embassy of Japan Grass-Roots Grants', 'Japan', 'Bangladesh guidelines and form', 'Review the country guidelines for primary education and community infrastructure before drafting a proposal.', 'https://www.bd.emb-japan.go.jp/itpr_ja/11_000001_00179.html'],
];
$edit = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$error = '';
$values = [];

function fundingHttpsUrl(string $url): bool
{
    return filter_var($url, FILTER_VALIDATE_URL) !== false
        && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https'
        && parse_url($url, PHP_URL_USER) === null
        && parse_url($url, PHP_URL_PASS) === null;
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['funding_token'], (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('Refresh the page and try again.');
        }
        foreach (array_merge(array_keys($fields), ['programme', 'stage', 'currency']) as $name) {
            $values[$name] = (string) filter_input(INPUT_POST, $name);
        }
        try {
            $data = workflowFields($fields);
            if (!fundingHttpsUrl($data['application_url']) || !workflowDate($data['deadline'])
                || !isset($programmes[$values['programme']], $stages[$values['stage']])
                || !in_array($values['currency'], $currencies, true)
                || ($data['budget_amount'] !== null && !preg_match('/\A[0-9]{1,11}(?:\.[0-9]{1,2})?\z/', $data['budget_amount']))) {
                throw new InvalidArgumentException('Check the HTTPS link, deadline, amount and selections.');
            }
            $params = [...array_values($data), $values['programme'], $values['stage'], $values['currency']];
            if ($edit) {
                $query = $pdo->prepare('UPDATE tmth_funding_opportunities SET funder=?, opportunity=?, application_url=?, deadline=?, budget_amount=?, next_step=?, programme=?, stage=?, currency=? WHERE id=?');
                $query->execute([...$params, $edit]);
            } else {
                $query = $pdo->prepare('INSERT INTO tmth_funding_opportunities (funder, opportunity, application_url, deadline, budget_amount, next_step, programme, stage, currency, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)');
                $query->execute([...$params, $_SESSION['user_id']]);
            }
            unset($_SESSION['funding_token']);
            $_SESSION['funding_saved'] = true;
            header('Location: funding.php#funding-pipeline', true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }
    }
    if ($edit && !$values) {
        $query = $pdo->prepare('SELECT * FROM tmth_funding_opportunities WHERE id = ?');
        $query->execute([$edit]);
        $values = $query->fetch(PDO::FETCH_ASSOC) ?: [];
        if (!$values) {
            http_response_code(404);
            exit('Funding opportunity not found.');
        }
    }
    $records = $pdo->query('SELECT * FROM tmth_funding_opportunities ORDER BY deadline IS NULL, deadline, id DESC')->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('TMTH funding register database operation failed');
    http_response_code(503);
    exit('Funding Opportunities is temporarily unavailable.');
}
$saved = !empty($_SESSION['funding_saved']);
unset($_SESSION['funding_saved']);
include 'header.php';
?>
<div class="container-fluid py-3">
    <h1>Funding Opportunities</h1>
    <p>Find funding for TMTH School and the Vocational Training Centre. Track proposals here and submit them through the funder’s own application channel.</p>
    <section aria-labelledby="funding-portals">
        <h2 class="h4" id="funding-portals">Official funding routes</h2>
        <div class="row g-3 mb-4">
            <?php foreach ($portals as [$name, $country, $route, $note, $url]): ?>
                <div class="col-md-6 col-xl-4">
                    <article class="card h-100 p-3">
                        <p class="mb-1 text-muted"><?= programEscape($country) ?> · <?= programEscape($route) ?></p>
                        <h3 class="h6"><?= programEscape($name) ?></h3>
                        <p><?= programEscape($note) ?></p>
                        <a class="mt-auto" href="<?= programEscape($url) ?>" target="_blank" rel="noopener noreferrer">Open official site <span class="visually-hidden">for <?= programEscape($name) ?> (new tab)</span></a>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
    <section class="card p-3 mb-4" aria-labelledby="funding-preparation">
        <h2 class="h4" id="funding-preparation">Proposal preparation</h2>
        <ol class="mb-0">
            <li>Confirm the deadline, whether TMTH can apply directly, and which costs the funder accepts.</li>
            <li>Draft the case for support, beneficiary numbers, expected outcomes, timeline and itemised budget.</li>
            <li>Gather the registration, financial records and board approvals requested by the funder. Check guidance from the <a href="https://ngoab.gov.bd/" target="_blank" rel="noopener noreferrer">Bangladesh NGO Affairs Bureau</a> on foreign funding.</li>
            <li>Submit through the official channel and record the confirmation reference as your next action.</li>
        </ol>
    </section>
    <section class="card p-3 mb-4" aria-labelledby="funding-form-title">
        <h2 class="h4" id="funding-form-title"><?= $edit ? 'Edit funding application' : 'Track a funding application' ?></h2>
        <?php if ($error): ?><p class="alert alert-danger" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
        <form method="post" class="d-grid gap-3">
            <input type="hidden" name="token" value="<?= programEscape($_SESSION['funding_token']) ?>">
            <?php workflowFieldInputs($fields, $values, true); ?>
            <div class="row g-2">
                <?php foreach (['programme' => ['Project', $programmes], 'stage' => ['Application stage', $stages], 'currency' => ['Currency', array_combine($currencies, $currencies)]] as $key => [$label, $options]): ?>
                    <label class="col-md-4"><?= $label ?>
                        <select name="<?= $key ?>" class="form-select">
                            <?php foreach ($options as $value => $text): ?>
                                <option value="<?= programEscape($value) ?>" <?= ($values[$key] ?? '') === $value ? 'selected' : '' ?>><?= programEscape($text) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endforeach; ?>
            </div>
            <div><button class="btn btn-primary">Save funding application</button> <?php if ($edit): ?><a href="funding.php">Cancel</a><?php endif; ?></div>
        </form>
    </section>
    <section id="funding-pipeline" aria-labelledby="funding-pipeline-heading">
        <h2 class="h4" id="funding-pipeline-heading">Application pipeline</h2>
        <?php if ($saved): ?><p class="alert alert-success" role="status">Funding application saved.</p><?php endif; ?>
        <?php if (!$records): ?><p>No funding applications have been recorded.</p><?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead><tr><th scope="col">Opportunity</th><th scope="col">Project</th><th scope="col">Deadline</th><th scope="col">Requested</th><th scope="col">Stage</th><th scope="col">Next action</th><th scope="col">Edit</th></tr></thead>
                    <tbody>
                    <?php foreach ($records as $record): ?>
                        <tr>
                            <td>
                                <?php if (fundingHttpsUrl($record['application_url'])): ?>
                                    <a href="<?= programEscape($record['application_url']) ?>" target="_blank" rel="noopener noreferrer"><?= programEscape($record['opportunity']) ?></a>
                                <?php else: ?><?= programEscape($record['opportunity']) ?><?php endif; ?>
                                <div class="small text-muted"><?= programEscape($record['funder']) ?></div>
                            </td>
                            <td><?= programEscape($programmes[$record['programme']] ?? $record['programme']) ?></td>
                            <td><?= programEscape($record['deadline'] ?? '—') ?></td>
                            <td><?= $record['budget_amount'] === null ? '—' : programEscape($record['currency']) . ' ' . number_format((float) $record['budget_amount'], 2) ?></td>
                            <td><?= programEscape($stages[$record['stage']] ?? $record['stage']) ?></td>
                            <td><?= nl2br(programEscape($record['next_step'] ?? '—')) ?></td>
                            <td><a href="?edit=<?= (int) $record['id'] ?>#funding-form-title">Edit<span class="visually-hidden"> <?= programEscape($record['opportunity']) ?></span></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php include 'footer.php'; ?>
