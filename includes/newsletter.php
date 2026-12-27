<?php
require_once __DIR__ . '/program_notifications.php';

function newsletterReady(PDO $db): void
{
    try {
        $db->query('SELECT email FROM tmth_newsletter WHERE 1=0');
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') throw $e;
        $db->exec("CREATE TABLE IF NOT EXISTS tmth_newsletter (
            email VARCHAR(254) CHARACTER SET ascii PRIMARY KEY,
            challenge CHAR(64) UNIQUE,
            stop_key CHAR(64) NOT NULL UNIQUE,
            source_hash CHAR(64),
            requested BIGINT NOT NULL,
            confirmed BIGINT NULL,
            INDEX (source_hash,requested), INDEX (confirmed), INDEX (requested)
        ) ENGINE=InnoDB");
    }
}

function newsletterJoin(PDO $db, string $email): bool
{
    $now = time();
    $db->prepare('DELETE FROM tmth_newsletter WHERE confirmed IS NULL AND requested < ?')
        ->execute([$now - 86400]);
    $source = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . gmdate('Y-m-d'));
    $recent = $db->prepare('SELECT COUNT(*) FROM tmth_newsletter WHERE source_hash=? AND requested>?');
    $recent->execute([$source, $now - 3600]);
    if ($recent->fetchColumn() >= 10) throw new RuntimeException('Signup limit reached');
    $token = bin2hex(random_bytes(32));
    $challenge = hash('sha256', $token);
    // A duplicate request must never reset a confirmed subscription.
    try {
        $db->prepare('INSERT INTO tmth_newsletter (email,challenge,stop_key,requested,source_hash) VALUES (?,?,?,?,?)')
            ->execute([$email, $challenge, bin2hex(random_bytes(32)), $now, $source]);
    } catch (PDOException $e) {
        if ($e->getCode() !== '23000') throw $e;
        return true;
    }
    $body = "টিএমটিএইচের নিউজলেটার পেতে ২৪ ঘণ্টার মধ্যে নিচের লিংকে গিয়ে সদস্যতা নিশ্চিত করুন।\n\n"
        . "https://tmth.online/newsletter.php?confirm=$token\n\n"
        . "আপনি অনুরোধ না করে থাকলে ইমেইলটি উপেক্ষা করুন।";
    if (sendTmthEmail(tmthMailConfig(), $email, 'TMTH | নিউজলেটার সদস্যতা নিশ্চিত করুন', $body)) return true;
    $db->prepare('DELETE FROM tmth_newsletter WHERE challenge=? AND confirmed IS NULL')->execute([$challenge]);
    return false;
}

function newsletterChange(PDO $db, string $action, string $key): bool
{
    if (!preg_match('/^[a-f0-9]{64}$/D', $key)) return false;
    if ($action === 'confirm') {
        $stmt = $db->prepare('UPDATE tmth_newsletter SET confirmed=?, challenge=NULL, source_hash=NULL
            WHERE challenge=? AND confirmed IS NULL AND requested>=?');
        $stmt->execute([time(), hash('sha256', $key), time()-86400]);
    } elseif ($action === 'stop') {
        $stmt = $db->prepare('DELETE FROM tmth_newsletter WHERE stop_key=? AND confirmed IS NOT NULL');
        $stmt->execute([$key]);
    } else return false;
    return $stmt->rowCount() === 1;
}
