<?php

function tmthManualKnowledgeAnswer(PDO $pdo, string $question, bool $bangla): ?array
{
    $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', strtolower($question), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $words = array_values(array_diff(array_unique($words), [
        'what', 'where', 'when', 'how', 'who', 'which', 'can', 'does', 'this', 'the', 'about', 'tell',
        'me', 'a', 'in', 'to', 'is', 'of', 'and', 'tmth', 'you', 'please', 'কী', 'কি', 'বলুন', 'সম্পর্কে',
    ]));
    if (!$words) {
        return null;
    }

    try {
        $search = $pdo->prepare('SELECT title, keywords, source_url, answer, answer_bn FROM tmth_chat_knowledge
                                WHERE active = 1 AND (' .
            implode(' OR ', array_fill(0, count($words), '(title LIKE ? OR keywords LIKE ?)')) .
            ') ORDER BY updated_at DESC, id DESC LIMIT 100');
        $params = [];
        foreach ($words as $word) {
            array_push($params, '%' . $word . '%', '%' . $word . '%');
        }
        $search->execute($params);
        $best = null;
        $bestScore = 0;
        foreach ($search as $entry) {
            $terms = preg_split('/[^\p{L}\p{M}\p{N}]+/u', strtolower($entry['title'] . ' ' . $entry['keywords']),
                -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $score = count(array_intersect($words, $terms));
            if ($score > $bestScore && ($score >= 2 || count($words) === 1)) {
                $best = $entry;
                $bestScore = $score;
            }
        }
        if ($best === null) {
            return null;
        }

        return [
            'text' => $bangla && $best['answer_bn'] !== null ? $best['answer_bn'] : $best['answer'],
            'links' => [['label' => $best['title'], 'url' => $best['source_url']]],
        ];
    } catch (PDOException $exception) {
        // Other chat features remain available before this optional migration is installed.
        if ($exception->getCode() !== '42S02') {
            error_log('TMTH manual knowledge lookup unavailable');
        }
        return null;
    }
}
