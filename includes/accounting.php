<?php

require_once __DIR__ . '/program_access.php';
require_once __DIR__ . '/program_workflow.php';

function accountingAccess(PDO $pdo): ?string
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['password_authenticated']) || isGuestUser()) {
        return null;
    }

    $statement = $pdo->prepare(
        "SELECT u.role, a.user_id AS accountant FROM users u
         LEFT JOIN tmth_accountants a ON a.user_id = u.id
         WHERE u.id = ? AND u.status = 'active' AND COALESCE(u.is_guest, 0) = 0"
    );
    $statement->execute([$_SESSION['user_id']]);
    $user = $statement->fetch(PDO::FETCH_ASSOC);
    if ($user && $user['role'] === 'admin') {
        return 'admin';
    }
    return $user && $user['accountant'] !== null ? 'accountant' : null;
}

function accountingToday(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
}

function accountingEvents(): string
{
    return "SELECT l.*, entry_date AS event_date, amount AS movement, 'Posting' AS event
            FROM tmth_ledger l WHERE posted_at IS NOT NULL
            UNION ALL
            SELECT l.*, reversal_date, -amount, 'Reversal'
            FROM tmth_ledger l WHERE reversal_at IS NOT NULL";
}

function accountingImpact(PDO $pdo): array
{
    return $pdo->query(
        "SELECT
            (SELECT SUM(CASE WHEN reversal_at IS NULL THEN amount ELSE 0 END) FROM tmth_ledger
             WHERE kind = 'donation' AND posted_at IS NOT NULL) AS received,
            (SELECT COALESCE(SUM(amount), 0) FROM tmth_ledger
             WHERE kind = 'expense' AND posted_at IS NOT NULL AND reversal_at IS NULL) AS expenses,
            (SELECT MIN(entry_date) FROM tmth_ledger
             WHERE kind = 'donation' AND posted_at IS NOT NULL) AS donation_start,
            (SELECT MIN(completed_on) FROM tmth_completed_activities) AS activity_start,
            (SELECT COUNT(DISTINCT donor_id) FROM tmth_ledger
             WHERE kind = 'donation' AND posted_at IS NOT NULL AND reversal_at IS NULL) AS donors,
            (SELECT COUNT(*) FROM tmth_completed_activities) AS activities,
            (SELECT COUNT(*) FROM campaigns WHERE status = 'completed') AS projects"
    )->fetch(PDO::FETCH_ASSOC);
}

function accountingOptionalId(array $input, string $key): ?int
{
    if (($input[$key] ?? '') === '') {
        return null;
    }
    $id = filter_var($input[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) {
        throw new InvalidArgumentException('Enter a valid project, donor or donation ID.');
    }
    return $id;
}

function accountingSaveDraft(PDO $pdo, array $input, int $actor, string $submissionKey, bool $quick = false): void
{
    $entry = workflowFields([
        'entry_date' => ['Enter a transaction date.', 10, true, 'date'],
        'kind' => ['', 10, true, 'text'],
        'category' => ['Enter a category of up to 80 characters.', 80, true, 'text'],
        'amount' => ['', 13, false, 'text'],
        'method' => ['', 24, false, 'text'],
        'reference' => ['Enter a receipt reference of up to 255 characters.', 255, false, 'text'],
        'notes' => ['', 2000, false, 'textarea'],
    ], $input);
    $methods = ['bank_transfer', 'cash', 'bikash', 'paypal', 'stripe', 'other'];
    $source = accountingOptionalId($input, 'donation_id');
    $campaign = accountingOptionalId($input, 'campaign_id');
    $donor = accountingOptionalId($input, 'donor_id');
    if (!workflowDate($entry['entry_date']) || $entry['entry_date'] > accountingToday()
        || !in_array($entry['kind'], ['donation', 'income', 'expense'], true)
        || ($entry['kind'] !== 'donation' && ($source || $donor))) {
        throw new InvalidArgumentException('Check the date, entry type and donation fields.');
    }

    if ($source) {
        $statement = $pdo->prepare(
            "SELECT campaign_id, donor_id, amount, payment_method, transaction_id
             FROM donations WHERE id = ? AND status IN ('pending', 'completed') FOR UPDATE"
        );
        $statement->execute([$source]);
        $record = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$record) {
            throw new InvalidArgumentException('Select an eligible website donation.');
        }

        $campaign = $record['campaign_id'];
        $donor = $donor ?: $record['donor_id'];
        $entry['amount'] = $record['amount'];
        $entry['method'] = $record['payment_method'];
        $entry['reference'] = trim($record['transaction_id'] ?? '') ?: $entry['reference'];
    }

    $internalReference = $quick && $entry['reference'] === null;
    if ($internalReference) {
        $entry['reference'] = 'Internal TMTH-' . strtoupper(substr($submissionKey, 0, 24));
    }
    if ($entry['reference'] === null) {
        throw new InvalidArgumentException('Enter the payment receipt or transaction reference.');
    }
    if (!preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/', $entry['amount'] ?? '')
        || (float) $entry['amount'] <= 0 || !in_array($entry['method'], $methods, true)) {
        throw new InvalidArgumentException('Enter a positive BDT amount and a payment method.');
    }

    $title = null;
    if ($campaign) {
        $statement = $pdo->prepare('SELECT title FROM campaigns WHERE id = ?');
        $statement->execute([$campaign]);
        $title = $statement->fetchColumn();
        if ($title === false) {
            throw new InvalidArgumentException('Select an existing project.');
        }
    }

    $receiptKey = null;
    if ($entry['kind'] === 'donation') {
        if (!$quick || $donor) {
            $statement = $pdo->prepare('SELECT id FROM users WHERE id = ?');
            $statement->execute([$donor ?: 0]);
            if (!$statement->fetchColumn()) {
                throw new InvalidArgumentException('Use the existing donor account ID to identify this donor.');
            }
        }
        if (!$internalReference) {
            $receiptKey = hash('sha256', $entry['method'] . ':' . strtolower(trim($entry['reference'])));
        }
        if (!$source && !$internalReference) {
            $statement = $pdo->prepare(
                'SELECT id FROM donations WHERE payment_method = ? AND LOWER(TRIM(transaction_id)) = LOWER(?) LIMIT 1'
            );
            $statement->execute([$entry['method'], $entry['reference']]);
            if ($statement->fetchColumn()) {
                throw new InvalidArgumentException('This receipt belongs to a website donation. Enter its donation ID.');
            }
        }
    }

    $statement = $pdo->prepare(
        'INSERT INTO tmth_ledger
         (entry_date, kind, category, amount, payment_method, reference, notes, campaign_id, campaign_title,
          donor_id, donation_id, receipt_key, submission_key, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([$entry['entry_date'], $entry['kind'], $entry['category'], $entry['amount'],
        $entry['method'], $entry['reference'], $entry['notes'] ?? '', $campaign ?: null, $title,
        $donor ?: null, $source ?: null, $receiptKey, $submissionKey, $actor]);
}

function accountingUpdate(PDO $pdo, string $action, int $id, int $actor, string $reason): void
{
    $statement = $pdo->prepare('SELECT * FROM tmth_ledger WHERE id = ? FOR UPDATE');
    $statement->execute([$id]);
    $entry = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$entry) {
        throw new InvalidArgumentException('Ledger entry unavailable.');
    }

    if ($action === 'discard' && $entry['posted_at'] === null) {
        $pdo->prepare('DELETE FROM tmth_ledger WHERE id = ?')->execute([$id]);
        return;
    }

    $posting = $action === 'post' && $entry['posted_at'] === null;
    $reversing = $action === 'reverse' && $entry['posted_at'] !== null && $entry['reversal_at'] === null;
    if (!$posting && !$reversing) {
        throw new InvalidArgumentException('The action is unavailable for this entry.');
    }
    if ($reversing && ($reason === '' || strlen($reason) > 500)) {
        throw new InvalidArgumentException('Enter a reversal reason of up to 500 bytes.');
    }

    if ($entry['donation_id'] !== null) {
        $statement = $pdo->prepare('SELECT status, amount, campaign_id FROM donations WHERE id = ? FOR UPDATE');
        $statement->execute([$entry['donation_id']]);
        $donation = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$donation || !in_array($donation['status'], $posting ? ['pending', 'completed'] : ['completed'], true)
            || $donation['amount'] !== $entry['amount']) {
            throw new InvalidArgumentException('The linked donation changed. Review it before continuing.');
        }

        $newStatus = $posting ? 'completed' : 'refunded';
        $pdo->prepare('UPDATE donations SET status = ? WHERE id = ?')->execute([$newStatus, $entry['donation_id']]);
        if ($donation['campaign_id'] && $donation['status'] !== $newStatus) {
            $movement = $posting ? $entry['amount'] : '-' . $entry['amount'];
            $pdo->prepare('UPDATE campaigns SET raised_amount = raised_amount + ? WHERE id = ?')
                ->execute([$movement, $donation['campaign_id']]);
        }
    }

    if ($posting) {
        $pdo->prepare('UPDATE tmth_ledger SET posted_by = ?, posted_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([$actor, $id]);
        return;
    }

    $pdo->prepare(
        'UPDATE tmth_ledger SET reversal_by = ?, reversal_at = CURRENT_TIMESTAMP,
         reversal_date = ?, reversal_reason = ? WHERE id = ?'
    )->execute([$actor, accountingToday(), $reason, $id]);
}

function accountingConfirmWebsiteDonation(PDO $pdo, array $donation, int $actor): void
{
    $statement = $pdo->prepare(
        'SELECT c.name FROM campaigns p LEFT JOIN categories c ON c.id = p.category_id WHERE p.id = ?'
    );
    $statement->execute([$donation['campaign_id']]);
    $category = trim((string) $statement->fetchColumn());
    $id = (int) $donation['id'];
    $key = hash('sha256', 'website-donation:' . $id);
    accountingSaveDraft($pdo, [
        'entry_date' => accountingToday(),
        'kind' => 'donation',
        'category' => preg_match('/\A.{1,80}\z/us', $category) && strlen($category) <= 80 ? $category : 'General donation',
        'donation_id' => (string) $id,
    ], $actor, $key, true);
    accountingUpdate($pdo, 'post', (int) $pdo->lastInsertId(), $actor, '');
}

function requireUnreconciledDonation(PDO $pdo, int $id): void
{
    $statement = $pdo->prepare('SELECT id FROM tmth_ledger WHERE donation_id = ?');
    $statement->execute([$id]);
    if ($statement->fetchColumn()) {
        throw new DomainException('Manage this donation through the accounting ledger.');
    }
}

function accountingCsvCell($value): string
{
    $value = (string) $value;
    return preg_match('/\A(?:[\x00-\x20]|[=+@-])/', $value) ? "'" . $value : $value;
}
