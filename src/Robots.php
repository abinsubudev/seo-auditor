<?php

namespace SeoAuditor;

/** Reads robots.txt the way Google does: the group for the named robot wins, then the longest rule. */
final class Robots
{
    /** @var array<string, list<array{allow: bool, path: string}>> */
    private array $groups = [];
    /** @var list<string> */
    public array $sitemaps = [];

    public function __construct(string $text)
    {
        $agents = [];
        $inRules = false;
        foreach (preg_split('/\r\n|\r|\n/', preg_replace('/^\xEF\xBB\xBF/', '', $text)) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if (!str_contains($line, ':')) continue;
            [$name, $value] = array_map('trim', explode(':', $line, 2));
            $name = strtolower($name);
            if ($name === 'user-agent') {
                if ($inRules) $agents = [];
                $inRules = false;
                $agents[] = strtolower($value);
                $this->groups[strtolower($value)] ??= [];
            } elseif ($name === 'allow' || $name === 'disallow') {
                $inRules = true;
                if ($value === '') continue;
                foreach ($agents as $agent) $this->groups[$agent][] = ['allow' => $name === 'allow', 'path' => $value];
            } elseif ($name === 'sitemap' && $value !== '') {
                $this->sitemaps[] = $value;
            }
        }
    }

    public function allows(string $url, string $agent = 'googlebot'): bool
    {
        return $this->ruleFor($url, $agent)['allow'] ?? true;
    }

    /** @return ?array{allow: bool, path: string} the rule that decides, if there is one */
    public function ruleFor(string $url, string $agent = 'googlebot'): ?array
    {
        $parts = parse_url($url);
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        $best = null;
        foreach ($this->groups[$agent] ?? $this->groups['*'] ?? [] as $rule) {
            $pattern = str_replace('\*', '.*', preg_quote($rule['path'], '~'));
            if (str_ends_with($pattern, '\$')) $pattern = substr($pattern, 0, -2) . '$';
            if (!preg_match('~^' . $pattern . '~', $path)) continue;
            $longer = $best === null || strlen($rule['path']) > strlen($best['path']);
            if ($longer || (strlen($rule['path']) === strlen($best['path']) && $rule['allow'])) $best = $rule;
        }
        return $best;
    }
}
