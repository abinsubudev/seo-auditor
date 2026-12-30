<?php

namespace SeoAuditor;

/** Finds the sitemap and reads the addresses in it, including sitemaps that list other sitemaps. */
final class Sitemap
{
    private const FILES = 12;
    private const MOST = 5000;

    /** @var list<string> */
    public array $urls = [];
    /** @var list<array{url: string, problem: string}> */
    public array $problems = [];
    /** @var list<string> the files that were read */
    public array $files = [];

    public function __construct(private Http $http) {}

    /** @param list<string> $named  the ones robots.txt points to */
    public function read(array $named, string $home): void
    {
        $waiting = $named ?: [];
        if (!$named) {
            foreach (['/sitemap.xml', '/sitemap_index.xml', '/wp-sitemap.xml'] as $path) {
                $url = Url::resolve($path, $home);
                $answer = $this->http->get($url);
                if ($answer->ok() && preg_match('/<(?:\w+:)?(?:urlset|sitemapindex)\b/', self::text($answer))) {
                    $this->take($answer, $url, $waiting);
                    break;
                }
            }
        }
        while ($waiting && count($this->files) + count($this->problems) < self::FILES) {
            $url = array_shift($waiting);
            if (in_array($url, $this->files, true)) continue;
            $answer = $this->http->get($url);
            if ($answer->error) $this->problems[] = ['url' => $url, 'problem' => $answer->error];
            elseif (!$answer->ok()) $this->problems[] = ['url' => $url, 'problem' => "It answers {$answer->status}."];
            else $this->take($answer, $url, $waiting);
        }
        $this->urls = array_slice(array_values(array_unique($this->urls)), 0, self::MOST);
    }

    /** @param list<string> $waiting */
    private function take(Response $answer, string $url, array &$waiting): void
    {
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string(trim(self::text($answer)), options: LIBXML_NONET);
        libxml_clear_errors();
        if ($xml === false) {
            $this->problems[] = ['url' => $url, 'problem' => 'It is not valid XML.'];
            return;
        }
        $this->files[] = $url;
        $isIndex = $xml->getName() === 'sitemapindex';
        foreach ($xml->xpath('//*[local-name()="loc"][parent::*[local-name()="' . ($isIndex ? 'sitemap' : 'url') . '"]]') ?: [] as $loc) {
            $found = Url::resolve(trim((string) $loc), $url);
            if (!$found) continue;
            if ($isIndex) $waiting[] = $found;
            else $this->urls[] = $found;
        }
    }

    private static function text(Response $answer): string
    {
        return str_starts_with($answer->body, "\x1f\x8b") ? (string) @gzdecode($answer->body, 20_000_000) : $answer->body;
    }
}
