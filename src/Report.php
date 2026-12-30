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

    /**
     * @param list<array<string, mixed>> $issues
     * @return array{score: int, groups: array<string, int>, stops: list<array<string, mixed>>}
     */
    private static function score(array $issues, int $total): array
    {
        $groups = [];
        $sum = $weights = 0;
        foreach (self::GROUPS as $id => $group) {
            $score = 100.0;
            foreach ($issues as $issue) {
                if ($issue['group'] === $id) $score -= self::COST[$issue['level']] * (0.4 + 0.6 * min(1, $issue['pages'] / $total));
            }
            $groups[$id] = (int) round(max(0, $score));
            $sum += $groups[$id] * $group['weight'];
            $weights += $group['weight'];
        }
        $stops = array_values(array_filter($issues, fn($one) => in_array($one['id'], self::STOPS, true) && $one['pages'] >= $total * 0.8));
        $score = (int) round($sum / $weights);
        return ['score' => $stops ? min($score, 35) : $score, 'groups' => $groups, 'stops' => $stops];
    }

    /**
     * @param list<array<string, mixed>> $issues
     * @param list<array{id: string, group: string, title: string}> $passed
     * @return array<string, mixed>
     */
    public static function make(Site $site, array $issues, array $passed, int $seconds): array
    {
        $total = max(1, count($site->pages));
        ['score' => $score, 'groups' => $scores, 'stops' => $stops] = self::score($issues, $total);
        $groups = [];
        foreach (self::GROUPS as $id => $group) {
            $groups[] = ['id' => $id, 'name' => $group['name'], 'about' => $group['about'], 'score' => $scores[$id], 'issues' => count(array_filter($issues, fn($one) => $one['group'] === $id))];
        }

        // how many points come back when only this one is fixed
        foreach ($issues as $key => $issue) $issues[$key]['gain'] = self::score(array_values(array_diff_key($issues, [$key => 0])), $total)['score'] - $score;

        $order = ['error' => 0, 'warning' => 1, 'tip' => 2];
        $stopIds = array_column($stops, 'id');
        usort($issues, fn($a, $b) => [!in_array($a['id'], $stopIds, true), $order[$a['level']], -$a['gain'], -$a['pages']] <=> [!in_array($b['id'], $stopIds, true), $order[$b['level']], -$b['gain'], -$b['pages']]);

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
            'blocked' => !$site->robots->allows($page->url),
            // Google leaves a page out when it says the real one is somewhere else
            'elsewhere' => $page->canonical() !== null && !Url::samePage($page->canonical(), $page->url),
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
            'passed' => $passed,
            // the score after the first three are fixed
            'reach' => self::score(array_slice($issues, 3), $total)['score'],
            'pages' => $pages,
            'morePages' => $site->more,
            'untested' => $site->untested,
            'linksTested' => count($site->answers),
            'sitemap' => $site->sitemap->files,
            'sitemapPages' => count($site->sitemap->urls),
        ];
    }
}
