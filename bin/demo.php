#!/usr/bin/env php
<?php

// Builds docs/, the page GitHub shows. GitHub Pages can't run PHP, so the demo carries one
// finished report of the small test website in tests/site.
//
// LIGHTHOUSE_PATH=/path/to/lighthouse php bin/demo.php

require __DIR__ . '/../src/autoload.php';

use SeoAuditor\{Audit, Lighthouse};

const FROM = '127.0.0.1:8190';
const LIVE = 'https://seo-auditor-y4an.onrender.com/'; // the real tool, which the demo sends addresses to
const SHOWN = 'malabar-spice.example';

$root = dirname(__DIR__);
$server = proc_open([PHP_BINARY, '-S', FROM, "$root/tests/site/router.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['PHP_CLI_SERVER_WORKERS' => '5'] + getenv());
usleep(700_000);
try {
    $config = ['allow_local' => true] + require "$root/config.php";
    $report = (new Audit($config))->run('http://' . FROM . '/', 20);
    $light = $config['lighthouse'] !== '' ? (new Lighthouse($config))->run('http://' . FROM . '/', true) : null;
} finally {
    proc_terminate($server);
}

$json = fn($data) => str_replace(['http://' . FROM, FROM], ['https://' . SHOWN, SHOWN], json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG));
file_put_contents("$root/public/sample.json", $json($report));
@mkdir("$root/docs/fonts", recursive: true);
@mkdir("$root/docs/ice");
@mkdir("$root/docs/js");
$files = ['style.css', 'bootstrap-grid.min.css', 'ice/iceberg.webp', 'ice/sky.webp', 'ice/sea.webp', 'fonts/figtree.woff2', 'fonts/jetbrains-mono.woff2', 'fonts/OFL.txt'];
foreach (glob("$root/public/js/*.js") as $file) $files[] = 'js/' . basename($file);
foreach ($files as $file) copy("$root/public/$file", "$root/docs/$file");
file_put_contents("$root/docs/demo.js", 'window.SEO_DEMO = ' . $json(['report' => $report, 'lighthouse' => $light, 'live' => LIVE]) . ";\n");
file_put_contents("$root/docs/index.html", str_replace('<script type="module"', "<script src=\"demo.js\"></script>\n    <script type=\"module\"", file_get_contents("$root/public/index.html")));
echo "docs/ is ready: {$report['score']} out of 100, ", count($report['issues']), " issues\n";
