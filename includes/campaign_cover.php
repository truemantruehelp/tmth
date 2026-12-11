<?php

/**
 * Use the campaign's own image when available, otherwise select an illustration
 * for the cause. The Boolean tells the page when to label the image.
 */
function tmthCampaignCover(array $campaign): array
{
    $image = trim((string) ($campaign['image'] ?? ''));
    if (preg_match('~\Ahttps?://~i', $image)) {
        return [$image, false];
    }

    $path = parse_url($image, PHP_URL_PATH);
    if (is_string($path) && $path !== '' && !str_contains($path, "\0")
        && !preg_match('~(?:^|/)\.\.(?:/|$)~', $path)
        && is_file(dirname(__DIR__) . '/' . ltrim($path, '/'))) {
        return [$image, false];
    }

    return [tmthCampaignIllustration($campaign), true];
}

function tmthCampaignIllustration(array $campaign): string
{
    $specific = match ((int) ($campaign['id'] ?? 0)) {
        9 => 'assets/images/home-causes/medicine.webp',
        5 => 'assets/images/home-causes/books.webp',
        13 => 'assets/images/campaign-fallbacks/water.webp',
        14 => 'assets/images/campaign-fallbacks/sewing.webp',
        15 => 'assets/images/campaign-fallbacks/livelihood.webp',
        default => null,
    };
    if ($specific !== null && is_file(dirname(__DIR__) . '/' . $specific)) {
        return $specific;
    }

    $subjects = [
        'assets/images/home-causes/environment.webp' => '/environment|planting|saplings?|পরিবেশ|বৃক্ষরোপণ/iu',
        'livelihood.webp' => '/\bgoats?\b|livestock|poultry|ছাগল/iu',
        'sewing.webp' => '/sewing|tailor|empower|employment|livelihood|সেলাই/iu',
        'water.webp' => '/tube\s*(?:well|call)|\bwater\b|নলকূপ/iu',
        'madrasa.webp' => '/blind|madra[sh]+a|ব্রেইল|মাদ্রাসা/iu',
        'medical.webp' => '/medicine|medic\w*|health|treatment|ওষুধ|চিকিৎসা/iu',
        'winter.webp' => '/winter|blanket|warm cloth|শীত/iu',
        'food.webp' => '/\bfood\b|hunger|emergency|flood|খাদ্য/iu',
        'education.webp' => '/educat\w*|schools?|books?|children|orphan|শিক্ষা/iu',
    ];
    foreach (['title', 'category_name', 'parent_category_name'] as $field) {
        foreach ($subjects as $filename => $pattern) {
            $path = str_starts_with($filename, 'assets/') ? $filename : 'assets/images/campaign-fallbacks/' . $filename;
            if (preg_match($pattern, (string) ($campaign[$field] ?? '')) &&
                is_file(dirname(__DIR__) . '/' . $path)) {
                return $path;
            }
        }
    }

    return 'assets/images/our-story.jpg';
}
