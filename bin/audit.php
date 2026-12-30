#!/usr/bin/env php
<?php

// php bin/audit.php example.com --pages=20 [--json]
// Ends with 1 when there are errors, so it can stop a deployment.

require __DIR__ . '/../src/autoload.php';

use SeoAuditor\{Audit, Problem, Url};

$options = [];
$words = array_values(array_filter(array_slice($argv, 1), fn($word) => !str_starts_with($word, '--')));
$url = Url::fromInput($words[0] ?? '');
if (!$url) {
    fwrite(STDERR, "Use it like this: php bin/audit.php example.com --pages=20\n");
    exit(2);
}
foreach (array_slice($argv, 1) as $word) {
    if (preg_match('/^--pages=(\d+)$/', $word, $m)) $options['pages'] = $m[1];
    if ($word === '--json') $options['json'] = true;
    if ($word === '--local') $options['local'] = true;
}
$config = require __DIR__ . '/../config.php';
if (isset($options['local'])) $config['allow_local'] = true;

try {
    $report = (new Audit($config, function (array $event): void {
        if ($event['type'] === 'step') fwrite(STDERR, "  {$event['text']}\n");
    }))->run($url, (int) ($options['pages'] ?? 20));
} catch (Problem $problem) {
    fwrite(STDERR, $problem->getMessage() . "\n");
    exit(2);
}

if (isset($options['json'])) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
} else {
    echo "\n{$report['host']}: {$report['score']} out of 100, ", count($report['pages']), " pages\n\n";
    foreach ($report['groups'] as $group) echo '  ', str_pad($group['name'], 12), str_pad((string) $group['score'], 4, ' ', STR_PAD_LEFT), "\n";
    echo "\n";
    foreach ($report['issues'] as $issue) {
        echo '  ', str_pad(strtoupper($issue['level']), 8), $issue['title'], " ({$issue['pages']})\n";
        foreach (array_slice($issue['places'], 0, 3) as $place) echo '           ', $place['url'], isset($place['found']) ? '  ' . $place['found'] : '', "\n";
    }
}
exit(array_filter($report['issues'], fn($issue) => $issue['level'] === 'error') ? 1 : 0);
