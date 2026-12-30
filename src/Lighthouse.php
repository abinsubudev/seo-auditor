<?php

namespace SeoAuditor;

/** Runs Google's Lighthouse, on this computer when it is installed or through PageSpeed Insights. */
final class Lighthouse
{
    private const GROUPS = ['performance' => 'Performance', 'accessibility' => 'Accessibility', 'best-practices' => 'Best practices', 'seo' => 'SEO'];
    private const NUMBERS = [
        'largest-contentful-paint' => 'Main content shows',
        'total-blocking-time' => 'Frozen while loading',
        'cumulative-layout-shift' => 'Jumping around',
        'first-contentful-paint' => 'First thing shows',
        'speed-index' => 'Looks finished',
    ];

    /** @param array<string, mixed> $config */
    public function __construct(private array $config) {}

    /** @return array<string, mixed> */
    public function run(string $url, bool $phone): array
    {
        $check = (new Guard((bool) $this->config['allow_local']))->check($url);
        if ($check['error']) throw new Problem($check['error']);
        $raw = $this->config['lighthouse'] !== '' ? $this->here($url, $phone) : $this->google($url, $phone);
        return self::shorten($raw) + ['phone' => $phone, 'by' => $this->config['lighthouse'] !== '' ? 'Lighthouse on this computer' : 'PageSpeed Insights'];
    }

    /** @return array<string, mixed> */
    private function google(string $url, bool $phone): array
    {
        $query = http_build_query(array_filter(['url' => $url, 'strategy' => $phone ? 'mobile' : 'desktop', 'key' => $this->config['pagespeed_key']]));
        foreach (array_keys(self::GROUPS) as $group) $query .= '&category=' . $group;
        $handle = curl_init('https://www.googleapis.com/pagespeedonline/v5/runPagespeed?' . $query);
        curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 100, CURLOPT_ENCODING => '']);
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) curl_setopt($handle, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        $answer = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        if ($answer === false) throw new Problem('PageSpeed Insights did not answer. Try again in a minute.');
        $data = json_decode($answer, true);
        if ($status === 429) throw new Problem($this->config['pagespeed_key'] === '' ? 'Google asks for a key before it runs Lighthouse. It is free: the link is in config.php.' : 'This PageSpeed key has no runs left for today.');
        if ($status !== 200 || !isset($data['lighthouseResult'])) throw new Problem('Lighthouse could not open the page: ' . strtok($data['error']['message'] ?? 'no reason given', "\n"));
        return $data['lighthouseResult'];
    }

    /** @return array<string, mixed> */
    private function here(string $url, bool $phone): array
    {
        // an array, so nothing in the address can reach a shell
        $command = [$this->config['lighthouse'], $url, '--output=json', '--quiet', '--chrome-flags=--headless=new --no-sandbox', '--only-categories=' . implode(',', array_keys(self::GROUPS))];
        if (!$phone) $command[] = '--preset=desktop';
        $file = tempnam(sys_get_temp_dir(), 'lh');
        $command[] = '--output-path=' . $file;
        $process = @proc_open($command, [1 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!$process) throw new Problem('The lighthouse command could not start. Check its path in config.php.');
        $words = stream_get_contents($pipes[2]);
        proc_close($process);
        $data = json_decode((string) file_get_contents($file), true);
        @unlink($file);
        if (!$data) throw new Problem('Lighthouse stopped: ' . trim(strtok($words, "\n") ?: 'no reason given'));
        return $data;
    }

    /** @param array<string, mixed> $raw  @return array<string, mixed> */
    public static function shorten(array $raw): array
    {
        if (isset($raw['runtimeError']['message'])) throw new Problem('Lighthouse could not finish: ' . strtok($raw['runtimeError']['message'], "\n"));
        $audits = $raw['audits'] ?? [];
        $scores = $numbers = $fixes = [];
        foreach (self::GROUPS as $id => $name) {
            $score = $raw['categories'][$id]['score'] ?? null;
            $scores[] = ['name' => $name, 'score' => $score === null ? null : (int) round($score * 100)];
        }
        foreach (self::NUMBERS as $id => $name) {
            if (!isset($audits[$id]['displayValue'])) continue;
            $score = $audits[$id]['score'] ?? 0;
            $numbers[] = ['name' => $name, 'value' => str_replace("\u{a0}", ' ', $audits[$id]['displayValue']), 'level' => $score >= 0.9 ? 'good' : ($score >= 0.5 ? 'fair' : 'poor')];
        }
        $weights = [];
        foreach ($raw['categories'] ?? [] as $category) foreach ($category['auditRefs'] ?? [] as $ref) $weights[$ref['id']] = max($weights[$ref['id']] ?? 0, $ref['weight'] ?? 0);
        foreach ($audits as $id => $audit) {
            if (isset(self::NUMBERS[$id]) || !isset($audit['score']) || $audit['score'] >= 0.9 || in_array($audit['scoreDisplayMode'] ?? '', ['informative', 'manual', 'notApplicable', 'error'], true)) continue;
            $saves = max(0, ...array_values(array_map('floatval', $audit['metricSavings'] ?? [0]))) + (float) ($audit['details']['overallSavingsMs'] ?? 0);
            $fixes[] = ['title' => preg_replace('/`/', '', $audit['title']), 'value' => str_replace("\u{a0}", ' ', $audit['displayValue'] ?? ''), 'rank' => $saves + ($weights[$id] ?? 0) * 50];
        }
        usort($fixes, fn($a, $b) => $b['rank'] <=> $a['rank']);
        return ['url' => $raw['finalDisplayedUrl'] ?? $raw['finalUrl'] ?? '', 'version' => $raw['lighthouseVersion'] ?? '', 'scores' => $scores, 'numbers' => $numbers, 'fixes' => array_map(fn($one) => ['title' => $one['title'], 'value' => $one['value']], array_slice($fixes, 0, 8))];
    }
}
