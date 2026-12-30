<?php

namespace SeoAuditor;

/** One audit from start to finish: find the pages, read them, test the links, then run the checks. */
final class Audit
{
    private Http $http;
    /** @var callable(array<string, mixed>): void */
    private $tell;

    /** @param array<string, mixed> $config */
    public function __construct(private array $config, ?callable $tell = null)
    {
        $this->http = new Http(new Guard((bool) $config['allow_local']), (int) $config['at_once'], (int) $config['timeout']);
        $this->tell = $tell ?? fn() => null;
    }

    /** @return array<string, mixed> the report */
    public function run(string $start, int $limit): array
    {
        $began = microtime(true);
        $limit = max(1, min($limit, (int) $this->config['max_pages']));

        $this->step('Opening ' . Url::host($start));
        $first = $this->http->get($start);
        // someone who types example.com may only have http
        if ($first->error && str_starts_with($start, 'https://')) {
            $plain = $this->http->get('http://' . substr($start, 8));
            if (!$plain->error) $first = $plain;
        }
        if ($first->error) throw new Problem($first->error);
        if ($first->status >= 400) throw new Problem("The page answers {$first->status}, so there is nothing to audit.");
        if (!$first->isHtml()) throw new Problem('That address is not a web page.');
        $home = $first->finalUrl;

        $this->step('Reading robots.txt and the sitemap');
        $answer = $this->http->get(Url::resolve('/robots.txt', $home));
        $hasRobots = $answer->ok() && !$answer->isHtml();
        $robots = new Robots($hasRobots ? $answer->body : '');
        $sitemap = new Sitemap($this->http);
        $sitemap->read(array_values(array_filter(array_map(fn($url) => Url::resolve($url, $home), $robots->sitemaps))), $home);

        $site = new Site($home, $robots, $hasRobots, $sitemap);
        $site->secureStart = $this->secureStart($home);
        $this->readPages($site, $first, $limit);
        $this->testLinks($site);

        $this->step('Checking what was found');
        $checks = new Checks($site);
        $issues = $checks->run();
        return Report::make($site, $issues, $checks->passed(), (int) round(microtime(true) - $began));
    }

    private function readPages(Site $site, Response $first, int $limit): void
    {
        $queue = [];
        $seen = [$site->home => true, $first->url => true];
        $add = function (string $url) use ($site, &$queue, &$seen): void {
            if (isset($seen[$url]) || !Url::sameSite($url, $site->home) || preg_match('/\.(?:pdf|jpe?g|png|gif|webp|avif|svg|ico|css|js|zip|rar|mp[34]|docx?|xlsx?|pptx?|xml|json|txt|woff2?)$/i', parse_url($url, PHP_URL_PATH) ?? '')) return;
            $seen[$url] = true;
            // this robot follows the rules too; the page is still reported as blocked
            if (!$site->robots->allows($url, 'seoauditor')) $site->skipped[] = $url;
            else $queue[] = $url;
        };
        $take = function (Response $answer) use ($site, $add, $limit): void {
            if (isset($site->pages[$answer->finalUrl]) || count($site->pages) >= $limit) return;
            if ($answer->error || !$answer->ok() || !$answer->isHtml()) {
                if ($answer->error || !$answer->ok()) $site->answers[$answer->url] = $answer;
                return;
            }
            if (!Url::sameSite($answer->finalUrl, $site->home)) return;
            $page = new Page($answer);
            $answer->body = ''; // the page has what it needs
            $site->pages[$answer->finalUrl] = $page;
            $site->answers[$answer->url] = $answer;
            ($this->tell)(['type' => 'page', 'url' => $page->url, 'title' => $page->title(), 'done' => count($site->pages), 'most' => $limit]);
            foreach ($page->links as $link) if ($link['url']) $add($link['url']);
        };

        $this->step('Reading pages');
        $take($first);
        foreach ($site->sitemap->urls as $url) $add($url);
        while ($queue && count($site->pages) < $limit) {
            $next = array_splice($queue, 0, min(count($queue), $limit - count($site->pages)));
            $this->http->many($next, false, $take);
        }
        $site->more = count($queue);
    }

    /** Opens every link, image and canonical that wasn't read as a page. */
    private function testLinks(Site $site): void
    {
        $groups = ['canonical' => [], 'inside' => [], 'image' => [], 'outside' => [], 'sitemap' => []];
        foreach ($site->pages as $page) {
            foreach ($page->canonicals as $one) if ($one['url']) $groups['canonical'][] = $one['url'];
            foreach ($page->links as $one) if ($one['url']) $groups[Url::sameSite($one['url'], $site->home) ? 'inside' : 'outside'][] = $one['url'];
            foreach ($page->images as $one) if ($one['url']) $groups['image'][] = $one['url'];
        }
        $groups['sitemap'] = array_slice($site->sitemap->urls, 0, 50);
        $all = [];
        foreach ($groups as $urls) foreach ($urls as $url) if (!isset($site->answers[$url]) && !in_array($url, $site->skipped, true)) $all[$url] = true;
        $all = array_keys($all);
        $site->untested = max(0, count($all) - (int) $this->config['max_links']);
        $all = array_slice($all, 0, (int) $this->config['max_links']);
        if (!$all) return;

        $this->step('Testing ' . count($all) . (count($all) === 1 ? ' link or image' : ' links and images'));
        $done = 0;
        $this->http->many($all, true, function (Response $answer) use ($site, &$done, $all): void {
            $answer->body = '';
            $site->answers[$answer->url] = $answer;
            if (++$done % 5 === 0 || $done === count($all)) ($this->tell)(['type' => 'links', 'done' => $done, 'most' => count($all)]);
        });
    }

    /** Does http:// send visitors to https://? Null when the site only has http. */
    private function secureStart(string $home): ?bool
    {
        if (!str_starts_with($home, 'https://') || parse_url($home, PHP_URL_PORT)) return null;
        $answer = $this->http->many(['http://' . substr($home, 8)], true);
        $answer = reset($answer);
        return $answer->error !== null || str_starts_with($answer->finalUrl, 'https://');
    }

    private function step(string $text): void
    {
        ($this->tell)(['type' => 'step', 'text' => $text]);
    }
}
