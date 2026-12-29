<?php
// Local extractive retrieval. Only use the submitted work history and job criteria.
function opsTerms(string $line): array
{
    preg_match_all('/[\p{L}\p{M}\p{N}+#]+/u',strtolower($line),$words);
    return array_count_values(array_diff($words[0],['with','and','the','for','a','an','of','in','at','to','or','on','is','i','ও','এবং']));
}
function opsEvidence(string $criteria, string $cv): array
{
    $lines = preg_split('/[\r\n।]+|(?<=[.!?])\s+/u',$cv,-1,PREG_SPLIT_NO_EMPTY);
    $vectors = array_map('opsTerms',$lines);
    $df = [];
    foreach ($vectors as $vector) foreach ($vector as $word=>$count) $df[$word]=($df[$word]??0)+1;
    $weight = static function ($terms) use ($df,$lines) {
        $norm = 0;
        foreach ($terms as $word=>$count) {
            $terms[$word]=(1+log($count))*(1+log((count($lines)+1)/(1+($df[$word]??0))));
            $norm += $terms[$word]**2;
        }
        foreach ($terms as $word=>$value) $terms[$word]=$value/sqrt($norm);
        return $terms;
    };
    $vectors = array_map($weight,$vectors);
    $results = [];
    foreach (preg_split('/[\r\n]+/',trim($criteria),-1,PREG_SPLIT_NO_EMPTY) as $criterion) {
        $query = $weight(opsTerms($criterion));
        $best = 0;
        $excerpt = null;
        foreach ($vectors as $index=>$vector) {
            $similarity = 0;
            foreach (array_intersect_key($query,$vector) as $term=>$score) $similarity += $score*$vector[$term];
            if ($similarity>$best) { $best=$similarity; $excerpt=$lines[$index]; }
        }
        $results[] = [$criterion,$excerpt];
    }
    return $results;
}
