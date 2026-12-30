<?php

namespace SeoAuditor;

/** Lines that can be pasted straight into the site, filled in with its own addresses. */
final class Fixes
{
    /** @param list<array{url: string, found?: string}> $places  @return ?array{file: string, code: string} */
    public static function for(string $id, Site $site, array $places): ?array
    {
        $url = $places[0]['url'] ?? $site->home;
        $page = $site->pages[$url] ?? null;
        $home = rtrim($site->home, '/');
        $host = parse_url($site->home, PHP_URL_HOST);
        $sitemap = $site->sitemap->files[0] ?? "$home/sitemap.xml";
        $heading = '';
        foreach ($page?->headings ?? [] as $one) if ($heading === '' && $one['text'] !== '') $heading = mb_substr($one['text'], 0, 60);
        $heading = $heading === '' ? 'What this page is about' : $heading;
        $image = basename(parse_url($page?->images[0]['src'] ?? '', PHP_URL_PATH) ?: 'photo.jpg');
        $html = fn(string $code) => ['file' => 'HTML', 'code' => $code];
        $e = fn(string $text) => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE);

        return match ($id) {
            'title-missing', 'title-default', 'title-long', 'title-same' => $html("<title>{$e($heading)} | $host</title>"),
            'description-missing', 'description-same', 'description-long' => $html('<meta name="description" content="One or two sentences, about 150 letters, on what this page offers.">'),
            'h1-missing' => $html("<h1>{$e($heading)}</h1>"),
            'alt-missing', 'alt-file' => $html("<!-- a picture that says something -->\n<img src=\"{$e($image)}\" alt=\"What the picture shows\">\n\n<!-- only decoration -->\n<img src=\"{$e($image)}\" alt=\"\">"),
            'image-size' => $html("<img src=\"{$e($image)}\" alt=\"What the picture shows\" width=\"800\" height=\"600\">"),
            'canonical-elsewhere', 'canonical-missing', 'canonical-home', 'canonical-broken', 'canonical-redirect', 'canonical-relative', 'canonical-empty', 'canonical-many' => $html("<link rel=\"canonical\" href=\"{$e($url)}\">"),
            'robots-all', 'robots-missing', 'sitemap-elsewhere', 'sitemap-unnamed' => ['file' => 'robots.txt', 'code' => "User-agent: *\nDisallow:\n\nSitemap: " . (Url::sameSite($sitemap, $site->home) ? $sitemap : "$home/sitemap.xml")],
            'noindex' => $html('<meta name="robots" content="index, follow">'),
            'sitemap-missing' => ['file' => 'sitemap.xml', 'code' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n" . implode("\n", array_map(fn($one) => '    <url><loc>' . $e($one) . '</loc></url>', array_slice(array_keys(array_filter($site->pages, fn($one) => !$one->noindex())), 0, 50))) . "\n</urlset>"],
            'http-open', 'http-only' => ['file' => '.htaccess', 'code' => "RewriteEngine On\nRewriteCond %{HTTPS} off\nRewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]"],
            'not-compressed' => ['file' => '.htaccess', 'code' => "<IfModule mod_deflate.c>\n    AddOutputFilterByType DEFLATE text/html text/css text/plain application/javascript application/json image/svg+xml\n</IfModule>"],
            'blocking' => $html('<script src="' . $e($places[0]['found'] ?? 'script.js') . '" defer></script>'),
            'viewport-missing', 'zoom-off' => $html('<meta name="viewport" content="width=device-width, initial-scale=1">'),
            'lang-missing' => $html('<html lang="en">'),
            'link-unnamed' => $html('<a href="' . $e($places[0]['found'] ?? '#') . '" aria-label="Where this link goes">…</a>'),
            'field-unnamed' => $html("<label for=\"name\">Your name</label>\n<input id=\"name\" name=\"name\" type=\"text\">"),
            'button-unnamed' => $html('<button type="button" aria-label="Open menu">…</button>'),
            default => null,
        };
    }
}
