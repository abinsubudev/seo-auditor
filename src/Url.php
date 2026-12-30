<?php

namespace SeoAuditor;

final class Url
{
    /** Turns what someone typed into a full address, or null if it can't be one. */
    public static function fromInput(string $text): ?string
    {
        $text = trim($text);
        if ($text === '' || preg_match('/\s/', $text)) return null;
        if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $text)) $text = 'https://' . ltrim($text, '/');
        $parts = parse_url($text);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) return null;
        if (isset($parts['user']) || isset($parts['pass'])) return null;
        if (!preg_match('/^(?:[^\s.]+\.)+[^\s.]{2,}$|^localhost$|^[\d.]+$/iu', $parts['host'])) return null;
        return self::clean($text);
    }

    /** One spelling for one page: no #fragment, lower case host, no default port, never an empty path. */
    public static function clean(string $url): string
    {
        $parts = parse_url(trim($url));
        if (!$parts || empty($parts['host'])) return $url;
        $scheme = strtolower($parts['scheme'] ?? 'http');
        $host = strtolower($parts['host']);
        if (preg_match('/[^\x20-\x7e]/', $host) && function_exists('idn_to_ascii')) $host = idn_to_ascii($host) ?: $host;
        $port = $parts['port'] ?? null;
        if ($port === ($scheme === 'https' ? 443 : 80)) $port = null;
        $path = self::withoutDots($parts['path'] ?? '/');
        $url = $scheme . '://' . $host . ($port ? ":$port" : '') . $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
        // spaces and letters such as മ are sent the way a browser sends them
        return preg_replace_callback('/[^\x21-\x7e]/', fn($m) => rawurlencode($m[0]), $url);
    }

    /** The full address of a link found on a page. Null for mailto:, tel:, javascript: and the like. */
    public static function resolve(string $link, string $base): ?string
    {
        $link = trim(preg_replace('/[\t\r\n]/', '', $link));
        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $link, $m)) {
            return in_array(strtolower($m[1]), ['http', 'https'], true) && parse_url($link, PHP_URL_HOST) ? self::clean($link) : null;
        }
        $from = parse_url($base);
        $root = $from['scheme'] . '://' . $from['host'] . (isset($from['port']) ? ':' . $from['port'] : '');
        $path = $from['path'] ?? '/';
        if ($link === '' || $link[0] === '#') return self::clean($base);
        if (str_starts_with($link, '//')) return parse_url($from['scheme'] . ':' . $link, PHP_URL_HOST) ? self::clean($from['scheme'] . ':' . $link) : null;
        if ($link[0] === '/') return self::clean($root . $link);
        if ($link[0] === '?') return self::clean($root . $path . $link);
        return self::clean($root . substr($path, 0, strrpos($path, '/') + 1) . $link);
    }

    private static function withoutDots(string $path): string
    {
        $out = [];
        $parts = explode('/', $path);
        foreach ($parts as $part) {
            if ($part === '..') {
                if (count($out) > 1) array_pop($out);
            } elseif ($part !== '.') {
                $out[] = $part;
            }
        }
        if (in_array(end($parts), ['.', '..'], true)) $out[] = '';
        return '/' . ltrim(implode('/', $out), '/');
    }

    public static function host(string $url): string
    {
        $parts = parse_url($url);
        return strtolower($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /** example.com and www.example.com are the same site. */
    public static function sameSite(string $a, string $b): bool
    {
        $bare = fn(string $url) => preg_replace('/^www\./', '', self::host($url));
        return $bare($a) === $bare($b);
    }

    /** The same page apart from http/https, www and a slash at the end. */
    public static function samePage(string $a, string $b): bool
    {
        $bare = fn(string $url) => preg_replace(['~^https?://(?:www\.)?~', '~/(?=\?|$)~'], '', self::clean($url));
        return $bare($a) === $bare($b);
    }
}
