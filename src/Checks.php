<?php

namespace SeoAuditor;

/**
 * Every rule in one place. A rule adds an issue with what is wrong, why it matters,
 * how to fix it, and exactly where it was found.
 */
final class Checks
{
    private const DEV_HOST = '/^(?:localhost|127\.|10\.|192\.168\.)|\.(?:local|test|localhost|invalid|example)$|(?:^|\.)(?:staging|stage|dev|test|demo|beta)\./';

    /** Every check, and what it means when nothing was found. */
    public const ALL = [
        'title-missing' => ['titles', 'Every page has a title'],
        'title-default' => ['titles', 'Titles describe their page'],
        'title-long' => ['titles', 'Titles fit in the results'],
        'title-same' => ['titles', 'Every title is different'],
        'title-many' => ['titles', 'One title on each page'],
        'description-missing' => ['titles', 'Every page has a description'],
        'description-same' => ['titles', 'Every description is different'],
        'description-long' => ['titles', 'Descriptions fit in the results'],
        'description-many' => ['titles', 'One description on each page'],
        'h1-missing' => ['headings', 'Every page has a main heading'],
        'h1-many' => ['headings', 'One main heading on each page'],
        'heading-empty' => ['headings', 'No empty headings'],
        'heading-skip' => ['headings', 'Heading levels are in order'],
        'alt-missing' => ['images', 'Every image has alt text'],
        'alt-file' => ['images', 'Alt texts are real words'],
        'image-broken' => ['images', 'Every image loads'],
        'image-size' => ['images', 'Images have a width and height'],
        'link-broken' => ['links', 'Links inside the site work'],
        'link-broken-out' => ['links', 'Links to other sites work'],
        'link-local' => ['links', 'No links to a test address'],
        'link-redirect' => ['links', 'Links go straight to the page'],
        'link-social' => ['links', 'Social links open a profile'],
        'link-empty' => ['links', 'Every link goes somewhere'],
        'canonical-elsewhere' => ['canonical', 'Canonicals stay on this domain'],
        'canonical-broken' => ['canonical', 'Canonicals open a working page'],
        'canonical-many' => ['canonical', 'One canonical on each page'],
        'canonical-empty' => ['canonical', 'No empty canonicals'],
        'canonical-redirect' => ['canonical', 'Canonicals don’t redirect'],
        'canonical-home' => ['canonical', 'Inner pages point to themselves'],
        'canonical-missing' => ['canonical', 'Every page has a canonical'],
        'canonical-relative' => ['canonical', 'Canonicals are full addresses'],
        'robots-all' => ['index', 'robots.txt lets Google in'],
        'robots-page' => ['index', 'No page is blocked by robots.txt'],
        'noindex' => ['index', 'No page asks to stay out of Google'],
        'robots-missing' => ['index', 'There is a robots.txt'],
        'sitemap-missing' => ['index', 'There is a sitemap'],
        'sitemap-elsewhere' => ['index', 'robots.txt names this site’s sitemap'],
        'sitemap-problem' => ['index', 'Every sitemap can be read'],
        'sitemap-unnamed' => ['index', 'robots.txt names the sitemap'],
        'sitemap-bad' => ['index', 'The sitemap lists working pages'],
        'sitemap-absent' => ['index', 'Every page is in the sitemap'],
        'data-broken' => ['index', 'Structured data can be read'],
        'http-only' => ['speed', 'The site has HTTPS'],
        'http-open' => ['speed', 'http:// goes to https://'],
        'mixed' => ['speed', 'Everything loads over HTTPS'],
        'slow' => ['speed', 'The server answers quickly'],
        'not-compressed' => ['speed', 'Pages are sent compressed'],
        'blocking' => ['speed', 'Scripts don’t hold the page back'],
        'image-heavy' => ['speed', 'No heavy images'],
        'html-heavy' => ['speed', 'No oversized pages'],
        'viewport-missing' => ['access', 'Set up for phones'],
        'zoom-off' => ['access', 'Visitors can zoom'],
        'lang-missing' => ['access', 'The language is set'],
        'link-unnamed' => ['access', 'Every link has words'],
        'field-unnamed' => ['access', 'Every form field has a label'],
        'button-unnamed' => ['access', 'Every button has words'],
        'same-id' => ['access', 'Every id is used once'],
    ];

    /** @var list<array<string, mixed>> */
    private array $issues = [];

    public function __construct(private Site $site) {}

    /** @return list<array<string, mixed>> */
    public function run(): array
    {
        $this->titles();
        $this->descriptions();
        $this->headings();
        $this->images();
        $this->links();
        $this->canonicals();
        $this->index();
        $this->speed();
        $this->access();
        return $this->issues;
    }

    /**
     * The checks that found nothing. Ones that could not be made, such as reading a sitemap that isn’t there, are left out.
     * @return list<array{id: string, group: string, title: string}>
     */
    public function passed(): array
    {
        $failed = array_column($this->issues, 'id');
        $skip = $this->site->sitemap->files ? [] : ['sitemap-bad', 'sitemap-absent', 'sitemap-unnamed', 'sitemap-problem'];
        if ($this->site->secureStart === null) $skip[] = 'http-open';
        $passed = [];
        foreach (self::ALL as $id => [$group, $title]) {
            if (!in_array($id, $failed, true) && !in_array($id, $skip, true)) $passed[] = ['id' => $id, 'group' => $group, 'title' => $title];
        }
        return $passed;
    }

    /** @param list<array{url: string, found?: string}> $places */
    private function add(string $id, string $group, string $level, string $title, string $why, string $fix, array $places, bool $wholeSite = false): void
    {
        if (!$places) return;
        $urls = array_unique(array_column($places, 'url'));
        $this->issues[] = [
            'id' => $id, 'group' => $group, 'level' => $level, 'title' => $title, 'why' => $why, 'fix' => $fix,
            'pages' => $wholeSite ? count($this->site->pages) : count($urls), 'places' => array_slice($places, 0, 400), 'more' => max(0, count($places) - 400),
            'code' => Fixes::for($id, $this->site, $places),
            'site' => $wholeSite || in_array($id, ['robots-missing', 'sitemap-unnamed'], true), // about the site, not about a page
        ];
    }

    /**
     * @param callable(Page): (string|bool|list<string>|null) $test  what was found, or nothing when the page is fine
     * @return list<array{url: string, found?: string}>
     */
    private function where(callable $test): array
    {
        $places = [];
        foreach ($this->site->pages as $page) {
            $found = $test($page);
            if ($found === null || $found === false || $found === []) continue;
            foreach (is_array($found) ? $found : [$found] as $one) $places[] = $one === true ? ['url' => $page->url] : ['url' => $page->url, 'found' => (string) $one];
        }
        return $places;
    }

    /** @param callable(Page): string $read  @return list<array{url: string, found: string}> */
    private function repeated(callable $read): array
    {
        $groups = [];
        foreach ($this->site->pages as $page) {
            $canonical = $page->canonical();
            // a copy that points to its original is fine
            if ($page->noindex() || ($canonical && Url::sameSite($canonical, $page->url) && !Url::samePage($canonical, $page->url))) continue;
            $text = $read($page);
            if ($text !== '') $groups[mb_strtolower($text)][] = ['url' => $page->url, 'found' => $text];
        }
        return array_merge(...array_values(array_filter($groups, fn($group) => count($group) > 1)) ?: [[]]);
    }

    private function titles(): void
    {
        $this->add('title-missing', 'titles', 'error', 'No page title', 'The title is the blue line people click in Google. Without one, Google makes something up.', 'Add a <title> in the head that says what the page is about, with the main words first.', $this->where(fn($page) => $page->title() === ''));
        $this->add('title-default', 'titles', 'warning', 'The title says nothing', 'Titles like “Home” tell people and Google nothing about the page.', 'Say what the page offers and where, then the brand. For example: Heart clinic in Kottayam | Brand.', $this->where(fn($page) => preg_match('/^(?:home|home ?page|untitled(?: document)?|index|welcome|new page|page|document|react app|vite app|sample page|hello world!?|just another wordpress site)$/i', $page->title()) ? $page->title() : null));
        $this->add('title-long', 'titles', 'warning', 'The title gets cut off', 'Google shows about 60 letters. The rest turns into dots.', 'Shorten it to 60 letters or fewer, or make sure the important words come first.', $this->where(fn($page) => mb_strlen($page->title()) > 60 ? $page->title() . ' (' . mb_strlen($page->title()) . ' letters)' : null));
        $this->add('title-same', 'titles', 'warning', 'Pages share a title', 'Google can’t tell which one to show, so they compete with each other.', 'Give each page its own title. If the pages really are the same, point a canonical at the main one.', $this->repeated(fn($page) => $page->title()));
        $this->add('title-many', 'titles', 'warning', 'More than one title on a page', 'Google picks one, and it may not be yours.', 'Keep one <title>. A theme and an SEO plugin often both add one.', $this->where(fn($page) => count($page->titles) > 1 ? implode(' / ', $page->titles) : null));
    }

    private function descriptions(): void
    {
        $this->add('description-missing', 'titles', 'warning', 'No meta description', 'Google then shows any piece of text from the page under your title.', 'Write one or two sentences, around 150 letters, that say what is on the page and why to open it.', $this->where(fn($page) => !$page->noindex() && $page->description() === ''));
        $this->add('description-same', 'titles', 'warning', 'Pages share a description', 'The same text under every result gives people no reason to pick the right one.', 'Write one for each important page. For the rest, no description is better than a copied one.', $this->repeated(fn($page) => $page->description()));
        $this->add('description-long', 'titles', 'tip', 'The description gets cut off', 'Google shows about 160 letters.', 'Put the important part in the first 150 letters.', $this->where(fn($page) => mb_strlen($page->description()) > 170 ? mb_strlen($page->description()) . ' letters: ' . mb_substr($page->description(), 0, 120) . '…' : null));
        $this->add('description-many', 'titles', 'warning', 'More than one description on a page', 'Google may use either one, or join them.', 'Keep one. A theme and an SEO plugin often both add one.', $this->where(fn($page) => count($page->descriptions) > 1 ? count($page->descriptions) . ' descriptions' : null));
    }

    private function headings(): void
    {
        $level = fn(Page $page, int $number) => array_values(array_filter($page->headings, fn($one) => $one['level'] === $number));
        $this->add('h1-missing', 'headings', 'warning', 'No main heading (h1)', 'The h1 tells people and Google what the page is about as soon as it opens.', 'Make the main heading on the page an <h1>.', $this->where(fn($page) => !$level($page, 1)));
        $this->add('h1-many', 'headings', 'tip', 'Several main headings', 'It works, but one h1 makes the subject of the page clearer.', 'Keep one h1 and turn the others into h2. Logos and sliders are the usual cause.', $this->where(fn($page) => count($level($page, 1)) > 1 ? implode(' / ', array_map(fn($one) => $one['text'] === '' ? '(empty)' : $one['text'], $level($page, 1))) : null));
        $this->add('heading-empty', 'headings', 'warning', 'Empty headings', 'A screen reader announces a heading and then says nothing.', 'Remove the empty heading, or use CSS for the space.', $this->where(fn($page) => array_values(array_map(fn($one) => "<h{$one['level']}> with no text", array_filter($page->headings, fn($one) => $one['text'] === '')))));
        $this->add('heading-skip', 'headings', 'tip', 'Heading levels are skipped', 'Headings work like a table of contents. A jump from h2 to h4 looks like a missing part.', 'Go down one level at a time. Change the size with CSS, not with the level.', $this->where(function ($page) {
            $last = 0;
            $found = [];
            foreach ($page->headings as $one) {
                if ($last && $one['level'] > $last + 1) $found[] = "h{$last} is followed by h{$one['level']}: {$one['text']}";
                $last = $one['level'];
            }
            return $found;
        }));
    }

    private function images(): void
    {
        $this->add('alt-missing', 'images', 'warning', 'Images without alt text', 'Google Images and screen readers both depend on it.', 'Describe what the picture shows in a few words. For decoration, use an empty alt="".', $this->where(fn($page) => array_values(array_map(fn($one) => $one['code'], array_filter($page->images, fn($one) => $one['alt'] === null)))));
        $this->add('alt-file', 'images', 'tip', 'Alt text is a file name', '“IMG_2041.jpg” describes nothing.', 'Write what the picture shows.', $this->where(fn($page) => array_values(array_map(fn($one) => $one['alt'], array_filter($page->images, fn($one) => preg_match('/^(?:img|dsc|image|photo|screenshot|whatsapp image)?[\s_\-\d]*$|\.(?:jpe?g|png|webp|gif|svg)$/i', $one['alt'] ?? '') && ($one['alt'] ?? '') !== '')))));
        $this->add('image-broken', 'images', 'error', 'Images that don’t load', 'Visitors see an empty box.', 'Upload the file again, or correct the address.', $this->where(fn($page) => array_values(array_unique(array_map(fn($one) => $one['url'] . ' (' . $this->problemOf($one['url']) . ')', array_filter($page->images, fn($one) => $one['url'] && $this->isBroken($one['url'])))))));
        $this->add('image-size', 'images', 'tip', 'Images without width and height', 'The page jumps while they load, because the browser doesn’t know how much room to keep.', 'Add width and height to the <img>. CSS can still resize it.', $this->where(function ($page) {
            $count = count(array_filter($page->images, fn($one) => !$one['sized'] && $one['src'] !== ''));
            return $count ? $count . ($count === 1 ? ' image' : ' images') : null;
        }));
    }

    private function links(): void
    {
        $broken = fn(bool $inside) => $this->where(fn($page) => array_values(array_unique(array_map(
            fn($one) => "{$one['url']} ({$this->problemOf($one['url'])})" . ($one['text'] !== '' ? ', linked as “' . mb_substr($one['text'], 0, 60) . '”' : ''),
            array_filter($page->links, fn($one) => $one['url'] && $this->isBroken($one['url']) && Url::sameSite($one['url'], $this->site->home) === $inside)
        ))));
        $this->add('link-broken', 'links', 'error', 'Broken links on your site', 'Visitors reach a dead end, and Google stops there too.', 'Correct the address, or send the old one to the right page with a 301 redirect.', $broken(true));
        $this->add('link-broken-out', 'links', 'warning', 'Broken links to other sites', 'The page you recommend is gone.', 'Link to a page that still exists, or remove the link.', $broken(false));
        $this->add('link-local', 'links', 'error', 'Links to a test address', 'They only work on the developer’s computer or on a test site.', 'Replace the old address with the live one. In WordPress, search and replace it in the database.', $this->where(fn($page) => array_values(array_unique(array_map(fn($one) => $one['url'], array_filter($page->links, fn($one) => $one['url'] && !Url::sameSite($one['url'], $this->site->home) && preg_match('/^(?:localhost|127\.|10\.|192\.168\.)|\.(?:local|test|localhost)$/', parse_url($one['url'], PHP_URL_HOST))))))));
        $this->add('link-redirect', 'links', 'tip', 'Links that go through a redirect', 'Each redirect adds a wait, and Google has to do more to reach the page.', 'Link straight to the final address.', $this->where(fn($page) => array_values(array_unique(array_map(fn($one) => $one['url'] . ' → ' . $this->site->answers[$one['url']]->finalUrl, array_filter($page->links, fn($one) => $one['url'] && ($answer = $this->site->answers[$one['url']] ?? null) && $answer->chain && $answer->ok() && Url::sameSite($one['url'], $this->site->home)))))));
        $this->add('link-social', 'links', 'warning', 'Social links with no profile', 'They open the front page of Facebook or Instagram, not yours. It is often left over from a template.', 'Put in the address of your own page, or remove the icon.', $this->where(fn($page) => array_values(array_unique(array_map(fn($one) => $one['url'], array_filter($page->links, fn($one) => $one['url'] && self::isBareSocial($one['url'])))))));
        $this->add('link-empty', 'links', 'tip', 'Links that go nowhere', 'A link to # looks like a link but does nothing.', 'Give it a real address, or use a <button> if it opens something.', $this->where(function ($page) {
            $count = count(array_filter($page->links, fn($one) => $one['href'] === '#' || $one['href'] === '' || stripos($one['href'], 'javascript:') === 0));
            return $count ? $count . ($count === 1 ? ' link' : ' links') : null;
        }));
    }

    private function canonicals(): void
    {
        $host = Url::host($this->site->home);
        $wrong = fn(Page $page) => ($url = $page->canonical()) && !Url::sameSite($url, $this->site->home) ? $url : null;
        $this->add('canonical-elsewhere', 'canonical', 'error', 'Canonical points to another domain', 'It tells Google the real page is on that domain, so yours is left out of the results. This is the most common reason a finished site never shows up.', "Make the canonical point to $host. In WordPress this happens when the SEO plugin keeps the old address after a move: check Settings > General, then rebuild the plugin’s data.", $this->where($wrong));
        $this->add('canonical-broken', 'canonical', 'error', 'Canonical points to a page that doesn’t work', 'Google is sent to a page that isn’t there.', 'Point it at the working address of the same page.', $this->where(fn($page) => !$wrong($page) && ($url = $page->canonical()) && $this->isBroken($url) ? "$url ({$this->problemOf($url)})" : null));
        $this->add('canonical-many', 'canonical', 'error', 'More than one canonical', 'When they disagree, Google ignores them all.', 'Keep one. A theme and an SEO plugin often both add one.', $this->where(fn($page) => count(array_unique(array_column($page->canonicals, 'href'))) > 1 ? implode(' and ', array_column($page->canonicals, 'href')) : null));
        $this->add('canonical-empty', 'canonical', 'warning', 'Canonical with no address', 'An empty canonical does nothing, and usually means a plugin setting is wrong.', 'Fill in the address of the page, or remove the tag.', $this->where(fn($page) => $page->canonicals && !$page->canonical() ? $page->canonicals[0]['href'] ?: 'href is empty' : null));
        $this->add('canonical-redirect', 'canonical', 'warning', 'Canonical goes through a redirect', 'Google is told one address and then sent to another.', 'Use the final address.', $this->where(fn($page) => !$wrong($page) && ($url = $page->canonical()) && ($answer = $this->site->answers[$url] ?? null) && $answer->chain && $answer->ok() ? "$url → {$answer->finalUrl}" : null));
        $this->add('canonical-home', 'canonical', 'error', 'Inner pages name the home page as canonical', 'It tells Google every page is a copy of the home page, so only the home page can rank.', 'Each page should point to itself.', $this->where(fn($page) => ($url = $page->canonical()) && !Url::samePage($page->url, $this->site->home) && Url::samePage($url, $this->site->home) ? $url : null));
        $this->add('canonical-missing', 'canonical', 'tip', 'No canonical', 'The same page can open with and without www, or with tracking words at the end. A canonical says which one counts.', 'Add <link rel="canonical"> with the page’s own full address.', $this->where(fn($page) => !$page->canonicals && !$page->noindex()));
        $this->add('canonical-relative', 'canonical', 'tip', 'Canonical is not a full address', 'It works, but a test copy of the site would then claim to be the original.', 'Write it in full, starting with https://.', $this->where(fn($page) => $page->canonical() && !preg_match('~^https?://~i', $page->canonicals[0]['href']) ? $page->canonicals[0]['href'] : null));
    }

    private function index(): void
    {
        $site = $this->site;
        $robotsUrl = Url::resolve('/robots.txt', $site->home);
        if (!$site->robots->allows($site->home) && !$site->robots->allows(Url::resolve('/any-page', $site->home))) {
            $this->add('robots-all', 'index', 'error', 'robots.txt blocks the whole site', 'Google is told not to read any page.', 'Remove the line “Disallow: /”. In WordPress, also untick Settings > Reading > Discourage search engines.', [['url' => $robotsUrl, 'found' => 'Disallow: ' . $site->robots->ruleFor($site->home)['path']]], true);
        } else {
            $blocked = [];
            foreach ([...array_keys($site->pages), ...$site->skipped] as $url) {
                if (!$site->robots->allows($url)) $blocked[] = ['url' => $url, 'found' => 'Disallow: ' . $site->robots->ruleFor($url)['path']];
            }
            $this->add('robots-page', 'index', 'warning', 'Pages blocked by robots.txt', 'Google can’t read them. That is right for a cart or an admin page, and wrong for anything you want found.', 'Remove the rule if the page should be in Google.', $blocked);
        }
        $this->add('noindex', 'index', count(array_filter($site->pages, fn($page) => $page->noindex())) === count($site->pages) ? 'error' : 'warning', 'Pages that ask to stay out of Google', 'A noindex tag keeps a page out of the results completely.', 'Remove noindex from pages you want found. Leave it on thank-you and login pages.', $this->where(fn($page) => $page->noindex() ? 'robots: ' . $page->robots : null));
        if (!$site->hasRobots) $this->add('robots-missing', 'index', 'tip', 'No robots.txt', 'Google can still read the site, but this file is where it looks for your sitemap.', 'Add a robots.txt with one line: Sitemap: ' . Url::resolve('/sitemap.xml', $site->home), [['url' => $robotsUrl]]);

        $elsewhere = array_values(array_filter($site->robots->sitemaps, fn($url) => ($full = Url::resolve($url, $site->home)) && !Url::sameSite($full, $site->home)));
        $this->add('sitemap-elsewhere', 'index', 'error', 'robots.txt points to another site’s sitemap', 'Google is sent to the wrong list of pages. It is often left behind when a site is copied from another project.', 'Change the Sitemap line in robots.txt to your own address.', array_map(fn($url) => ['url' => $robotsUrl, 'found' => "Sitemap: $url"], $elsewhere), true);
        $this->add('sitemap-problem', 'index', 'error', 'A sitemap can’t be read', 'Google ignores it.', 'Open the address in a browser and see what it shows. A plugin or a wrong file name is the usual cause.', array_map(fn($one) => ['url' => $one['url'], 'found' => $one['problem']], $site->sitemap->problems), true);
        if (!$site->sitemap->files && !$site->sitemap->problems) {
            $this->add('sitemap-missing', 'index', 'warning', 'No sitemap', 'Without a list of your pages, Google has to find each one through links.', 'Turn on the sitemap in your SEO plugin, or add a sitemap.xml, then name it in robots.txt and in Search Console.', [['url' => Url::resolve('/sitemap.xml', $site->home)]], true);
        } elseif ($site->sitemap->files && !$site->robots->sitemaps) {
            $this->add('sitemap-unnamed', 'index', 'tip', 'robots.txt doesn’t name the sitemap', 'Other search engines find it through robots.txt.', 'Add this line: Sitemap: ' . $site->sitemap->files[0], [['url' => $robotsUrl]]);
        }
        $bad = [];
        foreach ($site->sitemap->urls as $url) {
            $answer = $site->answers[$url] ?? null;
            if (!Url::sameSite($url, $site->home)) $bad[] = ['url' => $url, 'found' => 'It is on another domain'];
            elseif ($answer && $this->isBroken($url)) $bad[] = ['url' => $url, 'found' => $this->problemOf($url)];
            elseif ($answer && $answer->chain) $bad[] = ['url' => $url, 'found' => 'It redirects to ' . $answer->finalUrl];
            elseif (($site->pages[$url] ?? null)?->noindex()) $bad[] = ['url' => $url, 'found' => 'It says noindex'];
        }
        $this->add('sitemap-bad', 'index', 'warning', 'The sitemap lists pages that shouldn’t be there', 'A sitemap should only have working pages that you want in Google.', 'Remove them from the sitemap, or repair the pages.', $bad);
        if ($site->sitemap->urls) {
            $listed = array_flip(array_map(fn($url) => preg_replace(['~^https?://(?:www\.)?~', '~/(?=\?|$)~'], '', $url), $site->sitemap->urls));
            $this->add('sitemap-absent', 'index', 'tip', 'Pages missing from the sitemap', 'Google may take longer to find them.', 'Add them, unless you left them out on purpose.', $this->where(fn($page) => !$page->noindex() && (!$page->canonical() || Url::samePage($page->canonical(), $page->url)) && !isset($listed[preg_replace(['~^https?://(?:www\.)?~', '~/(?=\?|$)~'], '', $page->url)])));
        }
        $this->add('data-broken', 'index', 'warning', 'Structured data can’t be read', 'Google skips it, so stars, prices or questions won’t show in the results.', 'Paste the page into Google’s Rich Results Test to see the broken line.', $this->where(fn($page) => $page->badData));
    }

    private function speed(): void
    {
        $site = $this->site;
        if (str_starts_with($site->home, 'http://') && !preg_match(self::DEV_HOST, parse_url($site->home, PHP_URL_HOST))) {
            $this->add('http-only', 'speed', 'error', 'The site has no HTTPS', 'Browsers write “Not secure” next to the address, and Google prefers secure sites.', 'Turn on the free SSL certificate in your hosting panel, then redirect http to https.', [['url' => $site->home]], true);
        }
        if ($site->secureStart === false) $this->add('http-open', 'speed', 'warning', 'http:// doesn’t go to https://', 'The site opens in two versions, one of them not secure.', 'Add a 301 redirect from http to https.', [['url' => 'http://' . substr($site->home, 8)]], true);
        $this->add('mixed', 'speed', 'warning', 'Unsafe files on a secure page', 'The browser blocks files that come over http, so pictures or styles can go missing.', 'Change http:// to https:// in these addresses.', $this->where(fn($page) => array_slice($page->insecure, 0, 10)));
        $this->add('slow', 'speed', 'warning', 'The server is slow to answer', 'Nothing can show until the first byte arrives. Google calls anything over 0.8 seconds slow.', 'Turn on page caching. If it stays slow, ask your host or try a better plan.', $this->where(fn($page) => $page->response->wait > 800 ? number_format($page->response->wait / 1000, 1) . ' seconds' : null));
        $this->add('not-compressed', 'speed', 'warning', 'Pages are sent uncompressed', 'Compressed text is about a quarter of the size, so it arrives sooner.', 'Turn on gzip or Brotli in your hosting panel, or in .htaccess with mod_deflate.', $this->where(fn($page) => !isset($page->response->headers['content-encoding']) && $page->response->size > 10_000 ? $this->size($page->response->size) : null));
        $this->add('blocking', 'speed', 'tip', 'Scripts hold the page back', 'The browser stops drawing until each script in the head has loaded.', 'Add defer to the script, or move it to the end of the body.', $this->where(fn($page) => array_slice($page->blocking, 0, 10)));
        $this->add('image-heavy', 'speed', 'warning', 'Heavy images', 'They are the most common reason a page feels slow on a phone.', 'Resize them to the size they are shown at, and save as WebP. Under 200 KB is a good aim.', $this->where(fn($page) => array_values(array_unique(array_map(fn($one) => $one['url'] . ' (' . $this->size($this->weight($one['url'])) . ')', array_filter($page->images, fn($one) => $one['url'] && $this->weight($one['url']) > 400_000))))));
        $this->add('html-heavy', 'speed', 'tip', 'Very long pages', 'A phone has to read all of it before the page is ready.', 'Split the page, or load long lists in parts.', $this->where(fn($page) => $page->response->cut ? 'Over 3 MB' : (($page->response->size > 200_000) ? $this->size($page->response->size) : null)));
    }

    private function access(): void
    {
        $this->add('viewport-missing', 'access', 'error', 'Not set up for phones', 'Without a viewport tag, a phone shows a tiny desktop page. Google reads the phone version first.', 'Add <meta name="viewport" content="width=device-width, initial-scale=1">.', $this->where(fn($page) => $page->viewport === null));
        $this->add('zoom-off', 'access', 'warning', 'Zoom is turned off', 'People who need larger text can’t get it.', 'Remove user-scalable=no and maximum-scale from the viewport tag.', $this->where(fn($page) => preg_match('/user-scalable\s*=\s*(?:no|0)|maximum-scale\s*=\s*1(?:\.0*)?(?![\d.])/', $page->viewport ?? '') ? $page->viewport : null));
        $this->add('lang-missing', 'access', 'warning', 'The language isn’t set', 'Screen readers don’t know how to pronounce the words, and browsers don’t know when to offer a translation.', 'Add it to the first tag: <html lang="en">, or lang="ml" for Malayalam.', $this->where(fn($page) => $page->lang === ''));
        $this->add('link-unnamed', 'access', 'warning', 'Links without words', 'A screen reader only says “link”. Icons are the usual cause.', 'Add an aria-label, such as aria-label="Facebook".', $this->where(fn($page) => array_values(array_unique(array_map(fn($one) => $one['href'], array_filter($page->links, fn($one) => !$one['named']))))));
        $this->add('field-unnamed', 'access', 'warning', 'Form fields without a label', 'A placeholder disappears when you type, and some screen readers skip it.', 'Add a <label for="…"> or an aria-label.', $this->where(fn($page) => $page->unnamedFields));
        $this->add('button-unnamed', 'access', 'warning', 'Buttons without words', 'A screen reader only says “button”.', 'Add an aria-label that says what it does, such as “Open menu”.', $this->where(fn($page) => $page->unnamedButtons));
        $this->add('same-id', 'access', 'tip', 'The same id is used twice', 'Labels and links that point to an id can reach the wrong one.', 'Make each id different on the page.', $this->where(fn($page) => $page->sameIds ? implode(', ', array_slice($page->sameIds, 0, 12)) : null));
    }

    public static function isBareSocial(string $url): bool
    {
        return (bool) preg_match('~^https?://(?:(?:www|m|in|en)\.)?(?:facebook|instagram|youtube|x|twitter|linkedin|pinterest|tiktok|threads)\.(?:com|net)/?(?:[?#]|$)~i', $url);
    }

    private function weight(string $url): int
    {
        return (int) ($this->site->answers[$url]->headers['content-length'] ?? 0);
    }

    private function isBroken(string $url): bool
    {
        $answer = $this->site->answers[$url] ?? null;
        if (!$answer) return false;
        if ($answer->error) return !str_starts_with($answer->error, 'This is a private') && !str_starts_with($answer->error, 'That port') && !($answer->error === 'The server took too long to answer.');
        // some sites turn robots away with these, so they prove nothing
        return $answer->status >= 400 && !in_array($answer->status, [401, 403, 405, 406, 429, 451, 503, 999], true);
    }

    private function problemOf(string $url): string
    {
        $answer = $this->site->answers[$url];
        return $answer->error ? rtrim($answer->error, '.') : match ($answer->status) {
            404 => '404, not found',
            410 => '410, removed',
            500 => '500, server error',
            default => (string) $answer->status,
        };
    }

    private function size(int $bytes): string
    {
        return $bytes >= 1_000_000 ? number_format($bytes / 1_000_000, 1) . ' MB' : round($bytes / 1000) . ' KB';
    }
}
