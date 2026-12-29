<?php
require_once __DIR__ . '/accounting.php';

const HUB_TOPICS = ['annual'=>'Annual report','finance'=>'Financial statement','registration'=>'Registration',
    'governance'=>'Governance','policy'=>'Policy'];
const HUB_CHANNELS = [
    'concerns'=>['Complaint','Safeguarding','Whistleblowing','Fraud or misconduct','Other concern'],
    'partners'=>['Community project','International collaboration','Training','Research','Other partnership']
];
const HUB_STATES = [
    'concerns'=>['New','In review','Escalated','Resolved','Closed'],
    'partners'=>['New','In review','Contacted','Accepted','Declined','Closed']
];

function hubHeaders(): void
{
    header('Cache-Control: no-store, private');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    header('Content-Type: text/html; charset=UTF-8');
}

function hubQuery(PDO $db, string $sql, array $args = []): PDOStatement
{
    $q = $db->prepare($sql);
    $q->execute($args);
    return $q;
}

function hubReviewer(PDO $db, ?int $actor = null): bool
{
    $sql = "SELECT u.id FROM tmth_concern_reviewers r JOIN users u ON r.user_id=u.id
        WHERE u.status='active' AND u.role='admin' AND COALESCE(u.is_guest,0)=0";
    if ($actor === null) return (bool) hubQuery($db,$sql)->fetchColumn();
    return (bool) hubQuery($db,$sql.' AND u.id=?',[$actor])->fetchColumn();
}

function hubToken(string $scope): string
{
    $token = $_SESSION['hub_token'][$scope] ??= bin2hex(random_bytes(32));
    if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
        (!is_string($_POST['token'] ?? null) || !hash_equals($token,$_POST['token']))) {
        http_response_code(403);
        exit('Please reload the page before submitting.');
    }
    return $token;
}

function hubReceive(PDO $db, string $channel, array $post): string
{
    if (!isset(HUB_CHANNELS[$channel]) || !in_array($post['topic'] ?? '',HUB_CHANNELS[$channel],true)
        || ($post['agree'] ?? '') !== 'yes') {
        throw new InvalidArgumentException('Select a topic and confirm the privacy notice.');
    }
    $partner = $channel === 'partners';
    if (!$partner && !hubReviewer($db)) throw new InvalidArgumentException('Reporting is currently unavailable.');
    $data = workflowFields([
        'organization'=>['Enter your organization and country (160 characters maximum).',160,$partner],
        'contact'=>['Enter a contact email.',254,$partner],
        'message'=>['Enter a message of up to 4,000 characters.',4000,true]
    ], $post);
    if ($data['contact'] !== null && !filter_var($data['contact'], FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Check your email address.');
    }
    $reference = strtoupper(bin2hex(random_bytes(8)));
    hubQuery($db,'INSERT INTO tmth_inquiries(reference_code,channel,topic,organization,contact,message)
        VALUES(?,?,?,?,?,?)',[$reference,$channel,$post['topic'],$partner ? $data['organization'] : null,
        $data['contact'],$data['message']]);
    return $reference;
}

function hubAction(PDO $db, string $channel, int $actor, array $post): void
{
    if (!isset(HUB_STATES[$channel]) || !in_array($post['state'] ?? '',HUB_STATES[$channel],true)
        || ($channel === 'concerns' && !hubReviewer($db,$actor))) {
        throw new InvalidArgumentException('This action is unavailable.');
    }
    $data = workflowFields(['note'=>['Record the action taken in up to 800 characters.',800,true]],$post);
    $id = filter_var($post['id'] ?? null,FILTER_VALIDATE_INT);
    $revision = filter_var($post['revision'] ?? null,FILTER_VALIDATE_INT);
    $db->beginTransaction();
    try {
        $q = hubQuery($db,'UPDATE tmth_inquiries SET state=?,revision=revision+1 WHERE id=? AND revision=? AND channel=?',
            [$post['state'],$id,$revision,$channel]);
        if (!$q->rowCount()) throw new InvalidArgumentException('Record changed or unavailable. Reload the inbox.');
        hubQuery($db,'INSERT INTO tmth_inquiry_actions(inquiry_id,actor_id,state,note) VALUES(?,?,?,?)',
            [$id,$actor,$post['state'],$data['note']]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function hubPublish(PDO $db, int $actor, array $post, string $today): void
{
    $action = $post['action'] ?? '';
    if ($action === 'draft') {
        $data = workflowFields([
            'title'=>['Enter a title of up to 180 characters.',180,true],
            'body'=>['Enter the public text (up to 12,000 characters).',12000,true],
            'version_label'=>['Enter a version or reporting year.',40,true],
            'review_on'=>['Enter a review date.',10,true]
        ], $post);
        if (!isset(HUB_TOPICS[(string) ($post['topic'] ?? '')]) || !workflowDate($data['review_on']) || $data['review_on'] <= $today) {
            throw new InvalidArgumentException('Choose a category and a future review date.');
        }
        hubQuery($db,'INSERT INTO tmth_publications(topic,title,body,version_label,review_on,author_id)
            VALUES(?,?,?,?,?,?)',[$post['topic'],...array_values($data),$actor]);
        return;
    }
    $id = filter_var($post['id'] ?? null,FILTER_VALIDATE_INT);
    if ($action === 'publish' && ($post['checked'] ?? '') === 'yes') {
        $q = hubQuery($db,"UPDATE tmth_publications SET state='published',approved_by=?,published_at=CURRENT_TIMESTAMP
            WHERE id=? AND state='draft' AND author_id<>? AND review_on>?",[$actor,$id,$actor,$today]);
    } elseif ($action === 'archive') {
        $q = hubQuery($db,"UPDATE tmth_publications SET state='archived',archived_by=?,archived_at=CURRENT_TIMESTAMP
            WHERE id=? AND state IN ('published','draft')",[$actor,$id]);
    } else {
        throw new InvalidArgumentException('Confirm that the content is safe for publication.');
    }
    if (!$q->rowCount()) throw new InvalidArgumentException('Check the record status, review date and independent approval.');
}
