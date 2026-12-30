<?php

namespace SeoAuditor;

/** Turns the issues into scores and the shape the page reads. */
final class Report
{
    public const GROUPS = [
        'titles' => ['name' => 'Titles', 'about' => 'Page titles and descriptions', 'weight' => 16],
        'headings' => ['name' => 'Headings', 'about' => 'Heading structure', 'weight' => 8],
        'images' => ['name' => 'Images', 'about' => 'Alt text and missing files', 'weight' => 10],
        'links' => ['name' => 'Links', 'about' => 'Broken links and redirects', 'weight' => 14],
        'canonical' => ['name' => 'Canonical', 'about' => 'Which address counts', 'weight' => 16],
        'index' => ['name' => 'Indexing', 'about' => 'Sitemap, robots.txt and noindex', 'weight' => 16],
        'speed' => ['name' => 'Speed', 'about' => 'Speed and security', 'weight' => 10],
        'access' => ['name' => 'Access', 'about' => 'Phones and accessibility', 'weight' => 10],
    ];
    private const COST = ['error' => 60, 'warning' => 25, 'tip' => 6];
    /** With one of these on every page, Google can't show the site, whatever the rest looks like. */
    private const STOPS = ['robots-all', 'noindex', 'canonical-elsewhere'];

    /** @param list<array<string, mixed>> $issues  @return array<string, mixed> */
    public static function make(Site $site, array $issues, int $seconds): array
    {
        $total = max(1, count($site->pages));
        $groups = [];
        $sum = $weights = 0;
        foreach (self::GROUPS as $id => $group) {
            $score = 100.0;
            foreach ($issues as $issue) {
                if ($issue['group'] === $id) $score -= self::COST[$issue['level']] * (0.4 + 0.6 * min(1, $issue['pages'] / $total));
            }
            $score = (int) round(max(0, $score));
            $groups[] = ['id' => $id, 'name' => $group['name'], 'about' => $group['about'], 'score' => $score, 'issues' => count(array_filter($issues, fn($one) => $one['group'] === $id))];
            $sum += $score * $group['weight'];
            $weights += $group['weight'];
        }
        $score = (int) round($sum / $weights);
        $stops = array_values(array_filter($issues, fn($one) => in_array($one['id'], self::STOPS, true) && $one['pages'] >= $total * 0.8));
        if ($stops) $score = min($score, 35);

        $order = ['error' => 0, 'warning' => 1, 'tip' => 2];
        usort($issues, fn($a, $b) => [!in_array($a, $stops, true), $order[$a['level']], -$a['pages']] <=> [!in_array($b, $stops, true), $order[$b['level']], -$b['pages']]);

        $counts = [];
        foreach ($issues as $issue) {
            foreach (array_unique(array_column($issue['places'], 'url')) as $url) $counts[$url][$issue['level']] = ($counts[$url][$issue['level']] ?? 0) + 1;
        }
        $pages = array_map(fn(Page $page) => [
            'url' => $page->url,
            'title' => $page->title(),
            'description' => $page->description(),
            'canonical' => $page->canonicals[0]['href'] ?? null,
            'noindex' => $page->noindex(),
            'words' => $page->words,
            'wait' => $page->response->wait,
            'size' => $page->response->size,
            'images' => count($page->images),
            'links' => count($page->links),
            'headings' => array_slice($page->headings, 0, 60),
            'errors' => $counts[$page->url]['error'] ?? 0,
            'warnings' => $counts[$page->url]['warning'] ?? 0,
            'tips' => $counts[$page->url]['tip'] ?? 0,
        ], array_values($site->pages));

        return [
            'url' => $site->home,
            'host' => Url::host($site->home),
            'made' => date('c'),
            'seconds' => $seconds,
            'score' => $score,
            'stopped' => $stops ? $stops[0]['id'] : null,
            'groups' => $groups,
            'issues' => $issues,
            'pages' => $pages,
            'morePages' => $site->more,
            'untested' => $site->untested,
            'linksTested' => count($site->answers),
            'sitemap' => $site->sitemap->files,
            'sitemapPages' => count($site->sitemap->urls),
        ];
    }
}
