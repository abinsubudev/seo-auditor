<?php

namespace SeoAuditor;

/** Opens many addresses a few at a time. */
final class Http
{
    private const AGENT = 'Mozilla/5.0 (compatible; SEOAuditor/1.0; +https://github.com/abinsubudev/seo-auditor)';
    private const REDIRECTS = 8;
    private const MOST = 3_000_000; // bytes read from one page

    public function __construct(private Guard $guard, private int $atOnce = 5, private int $timeout = 15) {}

    public function get(string $url): Response
    {
        return $this->many([$url])[$url];
    }

    /**
     * @param list<string> $urls
     * @param bool $headOnly  asks for the headers first, which is enough to know that a link works
     * @param ?callable(Response): void $done
     * @return array<string, Response>
     */
    public function many(array $urls, bool $headOnly = false, ?callable $done = null): array
    {
        $waiting = array_map(fn($url) => ['first' => $url, 'url' => $url, 'chain' => [], 'head' => $headOnly], array_values(array_unique($urls)));
        $out = [];
        $running = [];
        $pool = curl_multi_init();

        $finish = function (Response $response) use (&$out, $done): void {
            $out[$response->url] = $response;
            if ($done) $done($response);
        };

        while ($waiting || $running) {
            while ($waiting && count($running) < $this->atOnce) {
                $job = array_shift($waiting);
                $check = $this->guard->check($job['url']);
                if ($check['error']) {
                    $finish(new Response($job['first'], $job['url'], chain: $job['chain'], error: $check['error']));
                    continue;
                }
                $job['body'] = '';
                $job['headers'] = [];
                $job['cut'] = false;
                $handle = $this->open($job['url'], $check['ip'], $job['head']);
                $id = spl_object_id($handle);
                $running[$id] = $job;
                curl_setopt($handle, CURLOPT_HEADERFUNCTION, function ($_, string $line) use (&$running, $id): int {
                    if (str_starts_with($line, 'HTTP/')) $running[$id]['headers'] = [];
                    elseif (str_contains($line, ':')) {
                        [$name, $value] = explode(':', $line, 2);
                        $name = strtolower(trim($name));
                        $old = $running[$id]['headers'][$name] ?? null;
                        $running[$id]['headers'][$name] = ($old === null ? '' : $old . ', ') . trim($value);
                    }
                    return strlen($line);
                });
                curl_setopt($handle, CURLOPT_WRITEFUNCTION, function ($_, string $piece) use (&$running, $id): int {
                    $running[$id]['body'] .= $piece;
                    if (strlen($running[$id]['body']) <= self::MOST) return strlen($piece);
                    $running[$id]['cut'] = true;
                    return 0; // stops the download
                });
                curl_multi_add_handle($pool, $handle);
            }
            if (!$running) continue;

            curl_multi_exec($pool, $active);
            curl_multi_select($pool, 0.2);

            while ($info = curl_multi_info_read($pool)) {
                $handle = $info['handle'];
                $id = spl_object_id($handle);
                $job = $running[$id];
                unset($running[$id]);
                $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
                $error = $info['result'] === CURLE_OK || $job['cut'] ? null : self::explain($info['result']);
                $wait = (int) round((curl_getinfo($handle, CURLINFO_STARTTRANSFER_TIME) - curl_getinfo($handle, CURLINFO_PRETRANSFER_TIME)) * 1000);
                $size = (int) curl_getinfo($handle, CURLINFO_SIZE_DOWNLOAD);
                curl_multi_remove_handle($pool, $handle);

                $next = $status >= 300 && $status < 400 && isset($job['headers']['location']) ? Url::resolve($job['headers']['location'], $job['url']) : null;
                if ($error === null && $next) {
                    $job['chain'][] = ['url' => $job['url'], 'status' => $status];
                    $seen = array_column($job['chain'], 'url');
                    if (count($job['chain']) > self::REDIRECTS || in_array($next, $seen, true)) {
                        $finish(new Response($job['first'], $next, chain: $job['chain'], error: 'It redirects in a circle.'));
                    } else {
                        array_unshift($waiting, ['first' => $job['first'], 'url' => $next, 'chain' => $job['chain'], 'head' => $job['head']]);
                    }
                    continue;
                }
                // some servers answer HEAD wrongly, so a bad answer is asked again the normal way
                if ($job['head'] && ($error !== null || $status >= 400)) {
                    array_unshift($waiting, ['first' => $job['first'], 'url' => $job['url'], 'chain' => $job['chain'], 'head' => false]);
                    continue;
                }
                $finish(new Response($job['first'], $job['url'], $status, $job['headers'], $job['body'], max(0, $wait), $size, $job['chain'], $error, $job['cut']));
            }
        }
        curl_multi_close($pool);
        return $out;
    }

    private function open(string $url, string $ip, bool $head): \CurlHandle
    {
        $parts = parse_url($url);
        $host = trim($parts['host'], '[]');
        $port = $parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80);
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_USERAGENT => self::AGENT,
            CURLOPT_NOBODY => $head,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => min(10, $this->timeout),
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_ENCODING => '',
            CURLOPT_RESOLVE => [$host . ':' . $port . ':' . (str_contains($ip, ':') ? "[$ip]" : $ip)],
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language: en'],
        ]);
        // Windows has no certificate list for curl, so its own is used
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) curl_setopt($handle, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        return $handle;
    }

    private static function explain(int $code): string
    {
        return match ($code) {
            CURLE_COULDNT_RESOLVE_HOST => 'The domain does not exist.',
            CURLE_COULDNT_CONNECT => 'The server did not answer.',
            CURLE_OPERATION_TIMEOUTED => 'The server took too long to answer.',
            CURLE_SSL_PEER_CERTIFICATE, CURLE_SSL_CONNECT_ERROR, 77 => 'The security certificate is not valid.',
            CURLE_GOT_NOTHING, CURLE_RECV_ERROR => 'The server closed the connection.',
            default => curl_strerror($code) . '.',
        };
    }
}
