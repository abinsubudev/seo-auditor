<?php

namespace SeoAuditor;

/** Everything the checks need to know about one page, read from its HTML. */
final class Page
{
    /** @var list<string> */
    public array $titles = [];
    /** @var list<string> */
    public array $descriptions = [];
    /** @var list<array{level: int, text: string}> */
    public array $headings = [];
    /** @var list<array{href: string, url: ?string, text: string, named: bool}> */
    public array $links = [];
    /** @var list<array{src: string, url: ?string, alt: ?string, sized: bool, code: string}> */
    public array $images = [];
    /** @var list<array{href: string, url: ?string}> */
    public array $canonicals = [];
    public string $robots = '';
    public string $lang = '';
    public ?string $viewport = null;
    public int $words = 0;
    /** @var list<string> scripts in the head that hold the page back */
    public array $blocking = [];
    /** @var list<string> things loaded over http on an https page */
    public array $insecure = [];
    /** @var list<string> */
    public array $unnamedFields = [];
    /** @var list<string> */
    public array $unnamedButtons = [];
    /** @var list<string> */
    public array $sameIds = [];
    /** @var list<string> structured data that can't be read */
    public array $badData = [];

    public string $url;
    private \DOMXPath $find;

    public function __construct(public Response $response)
    {
        $this->url = $response->finalUrl;
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $html = self::toUtf8($response->body, $response->headers['content-type'] ?? '');
        $document->loadHTML('<?xml encoding="UTF-8">' . ($html === '' ? '<html></html>' : $html), LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        $this->find = new \DOMXPath($document);

        $base = $this->find->query('//base[@href]')->item(0);
        $from = $base ? (Url::resolve($base->getAttribute('href'), $this->url) ?? $this->url) : $this->url;

        foreach ($this->all('//title[not(ancestor::svg)]') as $node) $this->titles[] = self::tidy($node->textContent);
        foreach ($this->all('//meta[@name]') as $node) {
            $name = strtolower(trim($node->getAttribute('name')));
            $content = self::tidy($node->getAttribute('content'));
            if ($name === 'description') $this->descriptions[] = $content;
            if ($name === 'robots' || $name === 'googlebot') $this->robots .= ' ' . strtolower($content);
            if ($name === 'viewport') $this->viewport = strtolower($content);
        }
        $this->robots = trim($this->robots . ' ' . strtolower($response->headers['x-robots-tag'] ?? ''));
        $this->lang = trim($this->find->query('//html')->item(0)?->getAttribute('lang') ?? '');

        foreach ($this->all('//link[@rel and @href]') as $node) {
            if (in_array('canonical', preg_split('/\s+/', strtolower($node->getAttribute('rel'))), true)) {
                $href = trim($node->getAttribute('href'));
                $this->canonicals[] = ['href' => $href, 'url' => $href === '' ? null : Url::resolve($href, $from)];
            }
        }
        if (preg_match('/<([^>]+)>\s*;[^,]*rel="?canonical/i', $response->headers['link'] ?? '', $m)) {
            $this->canonicals[] = ['href' => $m[1], 'url' => Url::resolve($m[1], $from)];
        }

        foreach ($this->all('//h1|//h2|//h3|//h4|//h5|//h6') as $node) $this->headings[] = ['level' => (int) $node->nodeName[1], 'text' => $this->nameOf($node)];
        foreach ($this->all('//a[@href]') as $node) {
            $href = trim($node->getAttribute('href'));
            $this->links[] = ['href' => $href, 'url' => Url::resolve($href, $from), 'text' => self::tidy($node->textContent), 'named' => $this->nameOf($node) !== '' || $this->hidden($node)];
        }
        foreach ($this->all('//img') as $node) {
            $src = trim($node->getAttribute('src')) ?: trim($node->getAttribute('data-src'));
            $this->images[] = [
                'src' => $src,
                'url' => $src === '' || str_starts_with($src, 'data:') ? null : Url::resolve($src, $from),
                'alt' => $node->hasAttribute('alt') ? trim($node->getAttribute('alt')) : ($this->hidden($node) || in_array($node->getAttribute('role'), ['presentation', 'none'], true) ? '' : null),
                'sized' => ($node->hasAttribute('width') && $node->hasAttribute('height')) || str_contains($node->getAttribute('style'), 'aspect-ratio'),
                'code' => self::code($node),
            ];
        }

        $this->readSpeed();
        $this->readAccess();
        foreach ($this->all('//script[@type="application/ld+json"]') as $node) {
            json_decode(trim($node->textContent));
            if (json_last_error() !== JSON_ERROR_NONE) $this->badData[] = json_last_error_msg();
        }
        // words last, because this takes the scripts and styles out
        foreach ($this->all('//script|//style|//noscript|//template') as $node) $node->parentNode->removeChild($node);
        $this->words = preg_match_all('/[\p{L}\p{N}][\p{L}\p{M}\p{N}\'’-]*/u', implode(' ', array_map(fn($node) => $node->nodeValue, $this->all('//body//text()'))));
    }

    public function title(): string { return $this->titles[0] ?? ''; }
    public function description(): string { return $this->descriptions[0] ?? ''; }
    public function canonical(): ?string { return $this->canonicals[0]['url'] ?? null; }
    public function noindex(): bool { return (bool) preg_match('/\b(?:noindex|none)\b/', $this->robots); }

    private function readSpeed(): void
    {
        foreach ($this->all('//head//script[@src]') as $node) {
            if (!$node->hasAttribute('async') && !$node->hasAttribute('defer') && strtolower($node->getAttribute('type')) !== 'module') $this->blocking[] = $node->getAttribute('src');
        }
        if (str_starts_with($this->url, 'https:')) {
            foreach ($this->all('//img/@src|//script/@src|//iframe/@src|//source/@src|//link[contains(@rel,"stylesheet")]/@href') as $node) {
                if (stripos(trim($node->nodeValue), 'http://') === 0) $this->insecure[] = trim($node->nodeValue);
            }
        }
    }

    private function readAccess(): void
    {
        foreach ($this->all('//input|//select|//textarea') as $node) {
            $type = strtolower($node->getAttribute('type'));
            if (in_array($type, ['hidden', 'submit', 'button', 'reset', 'image'], true) || $this->hidden($node)) continue;
            $id = $node->getAttribute('id');
            $labelled = $this->attributeName($node) !== '' || $this->find->query('ancestor::label', $node)->length
                || ($id !== '' && $this->find->query('//label[@for=' . self::quote($id) . ']')->length);
            if (!$labelled) $this->unnamedFields[] = self::code($node);
        }
        foreach ($this->all('//button') as $node) {
            if ($this->nameOf($node) === '' && !$this->hidden($node)) $this->unnamedButtons[] = self::code($node);
        }
        $ids = [];
        foreach ($this->all('//@id') as $node) if (trim($node->nodeValue) !== '') $ids[] = trim($node->nodeValue);
        $this->sameIds = array_map('strval', array_keys(array_filter(array_count_values($ids), fn($count) => $count > 1)));
    }

    /** The words a screen reader would say. */
    private function nameOf(\DOMElement $node): string
    {
        $name = $this->attributeName($node);
        if ($name !== '') return $name;
        $words = [$node->textContent];
        foreach ($this->find->query('.//img[@alt]', $node) as $image) $words[] = $image->getAttribute('alt');
        foreach ($this->find->query('.//*[@aria-label]', $node) as $inner) $words[] = $inner->getAttribute('aria-label');
        return self::tidy(implode(' ', $words));
    }

    private function attributeName(\DOMElement $node): string
    {
        $words = [$node->getAttribute('aria-label')];
        foreach (preg_split('/\s+/', trim($node->getAttribute('aria-labelledby')), -1, PREG_SPLIT_NO_EMPTY) as $id) {
            $words[] = $this->find->query('//*[@id=' . self::quote($id) . ']')->item(0)?->textContent ?? '';
        }
        $words[] = $node->getAttribute('title');
        return self::tidy(implode(' ', $words));
    }

    private function hidden(\DOMElement $node): bool
    {
        return $this->find->query('ancestor-or-self::*[@aria-hidden="true" or @hidden]', $node)->length > 0;
    }

    /** @return list<\DOMNode> */
    private function all(string $path): array
    {
        return iterator_to_array($this->find->query($path) ?: [], false);
    }

    private static function quote(string $text): string
    {
        if (!str_contains($text, '"')) return '"' . $text . '"';
        return "concat(\"" . str_replace('"', "\",'\"',\"", $text) . "\")";
    }

    /** The opening tag as it is written, for showing in the report. */
    private static function code(\DOMElement $node): string
    {
        $parts = [$node->nodeName];
        foreach ($node->attributes as $attribute) {
            $value = mb_strlen($attribute->nodeValue) > 80 ? mb_substr($attribute->nodeValue, 0, 80) . '…' : $attribute->nodeValue;
            $parts[] = $attribute->nodeName . '="' . $value . '"';
        }
        return mb_substr('<' . implode(' ', $parts), 0, 260) . '>';
    }

    private static function tidy(string $text): string
    {
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? '');
    }

    private static function toUtf8(string $html, string $type): string
    {
        $name = preg_match('/charset=["\']?([\w-]+)/i', $type, $m) || preg_match('/<meta[^>]+charset=["\']?([\w-]+)/i', substr($html, 0, 4096), $m) ? strtolower($m[1]) : 'utf-8';
        if ($name !== 'utf-8' && $name !== 'utf8') {
            $converted = @iconv($name, 'UTF-8//IGNORE', $html);
            if ($converted !== false) return $converted;
        }
        return mb_check_encoding($html, 'UTF-8') ? $html : mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
    }
}
