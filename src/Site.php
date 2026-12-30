<?php

namespace SeoAuditor;

/** What the crawl found, before any opinion about it. */
final class Site
{
    /** @var array<string, Page> by final address */
    public array $pages = [];
    /** @var array<string, Response> every address that was opened, by the address asked for */
    public array $answers = [];
    /** @var list<string> pages robots.txt kept us out of */
    public array $skipped = [];
    public int $more = 0;     // pages found but not read, because of the limit
    public int $untested = 0; // links found but not tested
    public ?bool $secureStart = null;

    public function __construct(
        public string $home,
        public Robots $robots,
        public bool $hasRobots,
        public Sitemap $sitemap,
    ) {}
}
