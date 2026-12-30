<?php

// php tests/run.php

require __DIR__ . '/../src/autoload.php';

use SeoAuditor\{Audit, Checks, Guard, Lighthouse, Limit, Page, Problem, Response, Robots, Url};

$passed = 0;
$failed = [];
function same(string $what, mixed $got, mixed $wanted): void
{
    global $passed, $failed;
    if ($got === $wanted) $passed++;
    else $failed[] = "$what\n    got    " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n    wanted " . json_encode($wanted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

// addresses
foreach ([
    'example.com' => 'https://example.com/', ' HTTP://Example.COM:80/a#b ' => 'http://example.com/a', 'https://a.in/x/../y/./z' => 'https://a.in/y/z',
    'ftp://a.in' => null, 'javascript:alert(1)' => null, 'hello' => null, 'a b.com' => null, '' => null, 'https://user:pass@a.in' => null, 'file:///etc/passwd' => null,
] as $typed => $wanted) same("typed $typed", Url::fromInput($typed), $wanted);
foreach ([
    'b' => 'https://a.in/x/b', '/b' => 'https://a.in/b', '../b' => 'https://a.in/b', '../../../b' => 'https://a.in/b', '?q=1' => 'https://a.in/x/y?q=1', '#top' => 'https://a.in/x/y',
    '//cdn.in/a.js' => 'https://cdn.in/a.js', 'mailto:a@b.in' => null, 'tel:+91900' => null, 'JavaScript:void(0)' => null, 'http://b.in' => 'http://b.in/', './' => 'https://a.in/x/', 'മഴ' => 'https://a.in/x/%E0%B4%AE%E0%B4%B4', 'a b' => 'https://a.in/x/a%20b',
] as $link => $wanted) same("link $link", Url::resolve($link, 'https://a.in/x/y'), $wanted);
same('www is the same site', Url::sameSite('https://www.a.in/x', 'http://a.in'), true);
same('a longer name is not', Url::sameSite('https://a.in.evil.com', 'https://a.in'), false);
same('slash at the end', Url::samePage('https://www.a.in/x/', 'http://a.in/x'), true);

foreach (['https://www.facebook.com/' => true, 'https://x.com' => true, 'https://www.instagram.com/?hl=en' => true, 'https://www.facebook.com/yourshop' => false, 'https://netflix.com/' => false, 'https://www.youtube.com/@name' => false] as $url => $wanted) same("no profile $url", Checks::isBareSocial($url), $wanted);

// private addresses
foreach (['127.0.0.1', '10.1.2.3', '192.168.1.1', '172.16.0.1', '169.254.169.254', '0.0.0.0', '100.64.0.1', '198.18.0.1', '224.0.0.1', '::1', '::ffff:127.0.0.1', 'fe80::1', 'fd00::1', '::ffff:10.0.0.1', '64:ff9b::7f00:1'] as $ip) same("$ip is private", Guard::isPublic($ip), false);
foreach (['8.8.8.8', '51.210.221.121', '2606:4700:4700::1111'] as $ip) same("$ip is public", Guard::isPublic($ip), true);
same('localhost is refused', (new Guard(false))->check('http://localhost/')['ip'], null);
same('a number for 127.0.0.1 is refused', (new Guard(false))->check('http://2130706433/')['ip'], null);
same('odd ports are refused', (new Guard(false))->check('http://8.8.8.8:22/')['ip'], null);

// robots.txt
$robots = new Robots("User-agent: *\nDisallow: /private\nAllow: /private/open\nDisallow: /*.pdf$\nDisallow: /*?sort=\n\nUser-agent: Googlebot\nUser-agent: Bingbot\nDisallow: /google-only # note\n\nSitemap: https://a.in/s.xml");
foreach (['/private/x' => false, '/private/open/x' => true, '/a.pdf' => false, '/a.pdf?x' => true, '/list?sort=up' => false, '/google-only' => true, '/' => true] as $path => $wanted) same("any robot $path", $robots->allows("https://a.in$path", 'seoauditor'), $wanted);
same('googlebot has its own group', [$robots->allows('https://a.in/google-only'), $robots->allows('https://a.in/private/x')], [false, true]);
same('sitemap line', $robots->sitemaps, ['https://a.in/s.xml']);
same('empty disallow allows', (new Robots("User-agent: *\nDisallow:"))->allows('https://a.in/x'), true);

// reading a page
$page = new Page(new Response('https://a.in/', 'https://a.in/', 200, ['content-type' => 'text/html; charset=utf-8', 'x-robots-tag' => 'noindex'],
    '<html lang="ml"><head><title> മഴ  പെയ്തു </title><svg><title>icon</title></svg><meta name="Description" content="ok"></head><body><h2>A <b>b</b></h2><a href="/x"><img src="p.png" alt="Pepper"></a><a href="/y"><i></i></a><img src="d.png" aria-hidden="true"><img src="n.png"><label for="q">Q</label><input id="q"><input placeholder="x"><script>var words = "not counted";</script></body></html>'));
same('title in Malayalam', $page->titles, ['മഴ പെയ്തു']);
same('header noindex', $page->noindex(), true);
same('heading', $page->headings, [['level' => 2, 'text' => 'A b']]);
same('links with a name', array_column($page->links, 'named'), [true, false]);
same('alt', array_column($page->images, 'alt'), ['Pepper', '', null]);
same('one field without a label', count($page->unnamedFields), 1);
same('words', $page->words, 3);
same('old encoding', (new Page(new Response('https://a.in/', 'https://a.in/', 200, ['content-type' => 'text/html; charset=iso-8859-1'], "<title>Caf\xe9</title>")))->title(), 'Café');
same('empty page', (new Page(new Response('https://a.in/', 'https://a.in/', 200)))->title(), '');

// Lighthouse
$short = Lighthouse::shorten(['lighthouseVersion' => '12', 'categories' => ['performance' => ['score' => 0.456, 'auditRefs' => []], 'seo' => ['score' => 1, 'auditRefs' => [['id' => 'alt', 'weight' => 1]]]], 'audits' => ['largest-contentful-paint' => ['score' => 0.3, 'displayValue' => "4.1\u{a0}s"], 'alt' => ['score' => 0, 'title' => 'Images have no `alt`', 'scoreDisplayMode' => 'binary', 'description' => 'Say what `alt` is for. [Learn more about alt](https://example.com/).', 'details' => ['items' => [['node' => ['snippet' => '<img src="a.jpg">']], ['url' => 'b.jpg']]]], 'other' => ['score' => 0, 'title' => 'Not in a group'], 'final-screenshot' => ['details' => ['data' => 'data:image/jpeg;base64,AA==']], 'screenshot-thumbnails' => ['details' => ['items' => [['timing' => 300, 'data' => 'data:image/jpeg;base64,AA=='], ['timing' => 600, 'data' => 'javascript:alert(1)']]]]]]);
same('lighthouse score', $short['scores'][0], ['name' => 'Performance', 'score' => 46]);
same('lighthouse number', $short['numbers'][0], ['name' => 'Main content shows', 'value' => '4.1 s', 'level' => 'poor', 'score' => 30]);
same('lighthouse fix', $short['fixes'], [['title' => 'Images have no alt', 'about' => 'Say what alt is for.', 'group' => 'SEO', 'value' => '', 'places' => ['<img src="a.jpg">', 'b.jpg'], 'more' => 0]]);
same('lighthouse picture', $short['picture'], 'data:image/jpeg;base64,AA==');
same('lighthouse frames are only pictures', $short['frames'], [['at' => 300, 'picture' => 'data:image/jpeg;base64,AA==']]);
if (!is_dir(__DIR__ . '/../node_modules/lighthouse')) {
    try {
        (new Lighthouse(['allow_local' => true, 'lighthouse' => '', 'pagespeed_key' => ''] + require __DIR__ . '/../config.php'))->run('http://127.0.0.1/', true);
        same('lighthouse without setup', 'ran', 'asked for setup');
    } catch (Problem $problem) {
        same('lighthouse without setup', $problem->kind, 'setup');
    }
}

// the limit on a public server
$file = tempnam(sys_get_temp_dir(), 'limit');
$tries = function (string $who, int $now) use ($file): string {
    try {
        (new Limit(2, 3, $file))->take($who, $now);
        return 'ok';
    } catch (Problem $problem) {
        return strtok($problem->getMessage(), ' ');
    }
};
same('limit', [$tries('a', 1000), $tries('a', 1001), $tries('a', 1002), $tries('b', 1003), $tries('c', 1004), $tries('a', 4700)], ['ok', 'ok', 'You', 'ok', 'Many', 'ok']);
unlink($file);

// a real crawl of the two test sites
$servers = [];
foreach ([8190, 8191] as $port) $servers[] = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/site/router.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['PHP_CLI_SERVER_WORKERS' => '5'] + getenv());
usleep(700_000);
try {
    $config = ['allow_local' => true] + require __DIR__ . '/../config.php';
    $good = (new Audit($config))->run('http://127.0.0.1:8191/', 20);
    same('the good site has no issues', array_column($good['issues'], 'id'), []);
    same('the good site gets 100', $good['score'], 100);
    same('every check that ran is passed', count($good['passed']), count(Checks::ALL) - 1); // http to https needs a real domain
    same('the good site has 3 pages', count($good['pages']), 3);

    $bad = (new Audit($config))->run('http://127.0.0.1:8190/', 20);
    $found = array_column($bad['issues'], 'id');
    sort($found);
    $wanted = ['alt-file', 'alt-missing', 'blocking', 'button-unnamed', 'canonical-elsewhere', 'data-broken', 'description-missing', 'description-same', 'field-unnamed', 'h1-many', 'heading-empty', 'heading-skip', 'image-broken', 'image-heavy', 'image-size', 'lang-missing', 'link-broken', 'link-broken-out', 'link-empty', 'link-local', 'link-redirect', 'link-unnamed', 'not-compressed', 'sitemap-elsewhere', 'sitemap-problem', 'title-default', 'title-long', 'title-same', 'zoom-off'];
    same('the bad site has exactly these', $found, $wanted);
    same('every check is either an issue or passed', array_intersect($found, array_column($bad['passed'], 'id')), []);
    same('nothing is reported that is not in the list', array_diff($found, array_keys(Checks::ALL)), []);
    same('the ready-made code uses the right address', $bad['issues'][0]['code']['code'], '<link rel="canonical" href="http://127.0.0.1:8190/">');
    same('fixing the first gives points', $bad['issues'][0]['gain'] > 0 && $bad['reach'] > $bad['score'], true);
    same('pages Google is sent away from', count(array_filter($bad['pages'], fn($page) => $page['elsewhere'])), count($bad['pages']));
    same('the canonical comes first', $bad['issues'][0]['id'], 'canonical-elsewhere');
    same('it holds the score down', $bad['score'] <= 35, true);
    same('the limit is kept', count((new Audit($config))->run('http://127.0.0.1:8190/', 2)['pages']), 2);
    try {
        (new Audit(['allow_local' => false] + $config))->run('http://127.0.0.1:8190/', 2);
        same('private address', 'opened', 'refused');
    } catch (Problem $problem) {
        same('private address', str_contains($problem->getMessage(), 'private') || str_contains($problem->getMessage(), 'port'), true);
    }
} finally {
    foreach ($servers as $server) proc_terminate($server);
}

echo $failed ? implode("\n", $failed) . "\n\n" : '', "$passed passed, ", count($failed), " failed\n";
exit($failed ? 1 : 0);
