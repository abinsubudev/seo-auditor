<?php

// POST {"do": "audit", "url": "example.com"}                     one JSON object per line while it works
// POST {"do": "lighthouse", "url": "https://…", "phone": true}   one JSON object, with an optional "key" for PageSpeed

require __DIR__ . '/../src/autoload.php';

use SeoAuditor\{Audit, Lighthouse, Problem, Url};

set_time_limit(300);
ini_set('display_errors', '0');

function send(array $data): void
{
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
    flush();
}

header('Content-Type: application/x-ndjson; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Accel-Buffering: no');
if (function_exists('apache_setenv')) apache_setenv('no-gzip', '1');
while (ob_get_level()) ob_end_clean();

// a JSON body can't be sent by a form on another site
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    http_response_code(405);
    send(['type' => 'problem', 'text' => 'Send a POST request with a JSON body.']);
    exit;
}

$config = require __DIR__ . '/../config.php';
$ask = json_decode((string) file_get_contents('php://input', length: 10_000), true) ?: [];
$url = Url::fromInput(is_string($ask['url'] ?? null) ? $ask['url'] : '');

try {
    if (!$url) throw new Problem('That doesn’t look like a web address. Try something like example.com.');
    if (($ask['do'] ?? '') === 'lighthouse') {
        $key = is_string($ask['key'] ?? null) && preg_match('/^[\w-]{10,100}$/', $ask['key']) ? $ask['key'] : '';
        send(['type' => 'lighthouse', 'result' => (new Lighthouse($config))->run($url, (bool) ($ask['phone'] ?? true), $key)]);
    } else {
        send(['type' => 'report', 'report' => (new Audit($config, send(...)))->run($url, (int) $config['max_pages'])]);
    }
} catch (Problem $problem) {
    send(['type' => 'problem', 'text' => $problem->getMessage(), 'kind' => $problem->kind]);
} catch (Throwable $error) {
    error_log((string) $error);
    send(['type' => 'problem', 'text' => 'Something went wrong on the server. The details are in the PHP error log.']);
}
