<?php

function tmthResearchAnswer(PDO $pdo, string $question, bool $bangla): ?array
{
    $path = __DIR__ . '/research_directory.txt';
    if (!is_readable($path)) {
        return null;
    }
    $research = preg_match('/\b(?:research|organisations?|organizations?|publications?|papers?|manuscripts?|published|partners?|partnerships?|collaboration|institutes?)\b|গবেষণা|প্রকাশনা|গবেষক|সহযোগিতা/u', strtolower($question));
    $question = strtolower($question);
    $directory = [];
    $region = '';
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if ($line[0] === '[') {
            $region = trim($line, '[]');
            $directory[$region] = [];
        } else {
            $directory[$region][] = explode('|', $line);
        }
    }

    $directoryLink = ['label' => $bangla ? 'গবেষণা ডিরেক্টরি' : 'Research directory', 'url' => 'international_research.php'];
    $publicationLink = ['label' => $bangla ? 'TMTH গবেষণা প্রকাশনা' : 'TMTH Research Publications', 'url' => 'research_publications.php'];
    if ($research && preg_match('/\b(?:submit|publish|submission)\b|জমা|প্রকাশ.{0,12}কর/u', $question)) {
        return [
            'text' => $bangla
                ? 'গবেষণার শিরোনাম, লেখকের তথ্য, সারসংক্ষেপ ও পান্ডুলিপির HTTPS লিংক জমা দিন। TMTH পর্যালোচনা করে অনুমোদিত কাজ প্রকাশ করে। যোগাযোগের ইমেইল ব্যক্তিগত থাকে।'
                : 'Submit your title, author details, abstract and an HTTPS manuscript link on the Publications page. TMTH reviews submissions before publishing. Your contact email stays private.',
            'links' => [['label' => $bangla ? 'গবেষণা জমা দিন' : 'Submit research', 'url' => 'research_publications.php#submit-research']],
        ];
    }

    foreach ($directory as $entries) {
        foreach ($entries as $entry) {
            [$name, $domain] = $entry;
            $focus = $entry[2] ?? null;
            $url = $entry[3] ?? null;
            if (!preg_match('/(?<![\p{L}\p{N}])' . preg_quote(strtolower($name), '/') . '(?![\p{L}\p{N}])/u', $question) &&
                !str_contains($question, $domain)) {
                continue;
            }
            return [
                'text' => $name . ($focus ? ' — ' . $focus . '.' : '') . ($bangla
                    ? ' গবেষণা ও সহযোগিতার সুযোগ জানতে প্রতিষ্ঠানটির ওয়েবসাইট দেখুন।'
                    : ' Visit the organisation’s website to explore its research and collaboration opportunities.'),
                'links' => [['label' => $name, 'url' => $url ?: 'https://' . $domain], $directoryLink],
            ];
        }
    }
    if (!$research) {
        return null;
    }

    $regions = [
        'United Kingdom' => '/\b(?:uk|united kingdom|britain|england)\b|যুক্তরাজ্য/u',
        'United States' => '/\b(?:usa|united states|america)\b|যুক্তরাষ্ট্র|আমেরিকা/u',
        'Canada' => '/\bcanada\b|কানাডা/u',
        'New Zealand' => '/\bnew zealand\b|নিউজিল্যান্ড/u',
        'Thailand' => '/\bthailand\b|থাইল্যান্ড/u',
        'Indonesia' => '/\bindonesia\b|ইন্দোনেশিয়া|ইন্দোনেশিয়া/u',
        'Europe' => '/\beurope\b|ইউরোপ/u',
        'Bangladesh' => '/\bbangladesh\b|বাংলাদেশ/u',
    ];
    if (!preg_match('/\b(?:publications?|papers?|manuscripts?)\b|প্রকাশনা|পান্ডুলিপি/u', $question)) {
        foreach ($regions as $name => $pattern) {
            if (!preg_match($pattern, $question) || empty($directory[$name])) {
                continue;
            }
            $entries = array_slice($directory[$name], 0, 5);
            $focus = array_filter(array_column($entries, 2));
            $directoryLink['url'] .= $name === 'Bangladesh' ? '#bangladesh-research' : '#' . strtolower(str_replace(' ', '-', $name));
            return [
                'text' => ($bangla ? 'ডিরেক্টরির কয়েকটি প্রতিষ্ঠান। পুরো তালিকা নিচের লিংকে দেখুন।' : "Here are some research organisations listed for $name. See the directory for the full list.")
                    . ($focus ? "\n\n" . implode("\n", array_map(static fn(array $entry): string => $entry[0] . ' — ' . $entry[2], $entries)) : ''),
                'links' => [...array_map(static fn(array $entry): array => [
                    'label' => $entry[0], 'url' => $entry[3] ?? 'https://' . $entry[1],
                ], $entries), $directoryLink],
            ];
        }
    }

    if (preg_match('/\b(?:publications?|papers?|manuscripts?|published)\b|প্রকাশনা|পান্ডুলিপি/u', $question)) {
        try {
            $terms = preg_split('/[^\p{L}\p{M}\p{N}]+/u', $question, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $terms = array_values(array_diff(array_unique($terms), [
                'tmth', 'research', 'publication', 'publications', 'paper', 'papers', 'published',
                'manuscript', 'manuscripts', 'about', 'show', 'find', 'list', 'latest', 'any', 'the', 'a', 'on', 'can', 'you', 'have', 'there', 'please', 'some',
                'what', 'are', 'is', 'your', 'our', 'প্রকাশনা', 'গবেষণা', 'দেখাও', 'সর্বশেষ',
            ]));
            $terms = array_slice(array_filter($terms, static fn(string $word): bool => strlen($word) >= 3), 0, 6);
            $filters = [];
            $params = [];
            foreach ($terms as $term) {
                $filters[] = '(title LIKE ? OR author_name LIKE ? OR abstract LIKE ?)';
                array_push($params, ...array_fill(0, 3, '%' . $term . '%'));
            }
            $query = $pdo->prepare("SELECT title, author_name FROM tmth_research_submissions WHERE status = 'published'"
                . ($filters ? ' AND (' . implode(' OR ', $filters) . ')' : '') . ' ORDER BY id DESC LIMIT 5');
            $query->execute($params);
            $papers = $query->fetchAll(PDO::FETCH_ASSOC);
            if ($papers) {
                $titles = array_map(static fn(array $paper): string => $paper['title'] . ' — ' . $paper['author_name'], $papers);
                return [
                    'text' => ($bangla ? 'প্রকাশিত গবেষণা' : 'Published research') . "\n\n" . implode("\n", $titles),
                    'links' => [$publicationLink],
                ];
            }
            return ['text' => $bangla ? 'এই অনুসন্ধানে কোনো প্রকাশিত গবেষণা পাওয়া যায়নি।'
                : 'No published research matched this search.', 'links' => [$publicationLink]];
        } catch (PDOException $exception) {
            error_log('TMTH assistant published research lookup unavailable');
            return ['text' => $bangla ? 'প্রকাশনা অনুসন্ধান সাময়িকভাবে পাওয়া যাচ্ছে না।'
                : 'Publication search is temporarily unavailable.', 'links' => [$publicationLink]];
        }
    }

    $international = array_sum(array_map('count', $directory)) - count($directory['Bangladesh'] ?? []);
    $local = count($directory['Bangladesh'] ?? []);
    return [
        'text' => $bangla
            ? "ডিরেক্টরিতে $international আন্তর্জাতিক ও $local বাংলাদেশি প্রতিষ্ঠান রয়েছে। দেশ বা প্রতিষ্ঠানের নাম লিখে জানতে পারেন। প্রকাশনা দেখতে বা গবেষণা জমা দিতে TMTH গবেষণা প্রকাশনা পেজে যান।"
            : "The directory lists $international international and $local Bangladesh organisations. Ask about a country or organisation by name. Visit TMTH Research Publications to read published work or submit your research.",
        'links' => [$directoryLink, $publicationLink],
    ];
}
