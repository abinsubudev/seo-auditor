<?php

namespace SeoAuditor;

/** Runs Google's Lighthouse: on this computer when it is installed, or else through PageSpeed Insights. */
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

    /**
     * $key is a PageSpeed key typed on the page. The one in config.php goes first.
     *
     * @return array<string, mixed>
     */
    public function run(string $url, bool $phone, string $key = ''): array
    {
        $check = (new Guard((bool) $this->config['allow_local']))->check($url);
        if ($check['error']) throw new Problem($check['error']);
        $command = $this->command();
        $key = $this->config['pagespeed_key'] ?: $key;
        if (!$command && $key === '') throw new Problem('Lighthouse is not set up yet.', 'setup');
        $raw = $command ? $this->here($command, $url, $phone) : $this->google($url, $phone, $key);
        return self::shorten($raw) + ['phone' => $phone, 'by' => $command ? 'Lighthouse on this computer' : 'PageSpeed Insights'];
    }

    /** Whether it can run without a key from the visitor. */
    public function ready(): bool
    {
        return $this->command() || $this->config['pagespeed_key'] !== '';
    }

    /**
     * The path in config.php, or the copy that "npm install" puts next to this project.
     *
     * @return list<string>
     */
    private function command(): array
    {
        if ($this->config['lighthouse'] !== '') return [$this->config['lighthouse']];
        $script = dirname(__DIR__) . '/node_modules/lighthouse/cli/index.js';
        return is_file($script) ? ['node', $script] : [];
    }

    /** @return array<string, mixed> */
    private function google(string $url, bool $phone, string $key): array
    {
        $query = http_build_query(['url' => $url, 'strategy' => $phone ? 'mobile' : 'desktop', 'key' => $key]);
        foreach (array_keys(self::GROUPS) as $group) $query .= '&category=' . $group;
        $handle = curl_init('https://www.googleapis.com/pagespeedonline/v5/runPagespeed?' . $query);
        curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 100, CURLOPT_ENCODING => '']);
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) curl_setopt($handle, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        $answer = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        if ($answer === false) throw new Problem('PageSpeed Insights did not answer. Try again in a minute.');
        $data = json_decode($answer, true);
        if ($status === 200 && isset($data['lighthouseResult'])) return $data['lighthouseResult'];
        $said = strtok($data['error']['message'] ?? 'no reason given', "\n");
        if ($status === 429) throw new Problem('This PageSpeed key has no runs left for now. Try again later.');
        if ($status === 403 || str_contains($said, 'API key')) throw new Problem("Google did not accept the key: $said", 'setup');
        throw new Problem("Lighthouse could not open the page: $said");
    }

    /**
     * @param list<string> $command
     * @return array<string, mixed>
     */
    private function here(array $command, string $url, bool $phone): array
    {
        // Chrome's sandbox can't start as root, which is how it runs in most containers
        $flags = '--headless=new' . (function_exists('posix_geteuid') && posix_geteuid() === 0 ? ' --no-sandbox' : '');
        $file = tempnam(sys_get_temp_dir(), 'lh');
        // an array, so nothing in the address can reach a shell
        array_push($command, $url, '--output=json', '--quiet', "--chrome-flags=$flags", '--only-categories=' . implode(',', array_keys(self::GROUPS)), "--output-path=$file");
        if (!$phone) $command[] = '--preset=desktop';
        $process = @proc_open($command, [1 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!$process) throw new Problem('Lighthouse could not start. It needs Node.js 22.19 or newer.');
        $words = stream_get_contents($pipes[2]);
        proc_close($process);
        $data = json_decode((string) file_get_contents($file), true);
        @unlink($file);
        if (!$data) throw new Problem('Lighthouse stopped: ' . trim(strtok($words, "\n") ?: 'no reason given'));
        return $data;
    }

    /**
     * Keeps the part of Lighthouse's long answer that the page shows.
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function shorten(array $raw): array
    {
        if (isset($raw['runtimeError']['message'])) throw new Problem('Lighthouse could not finish: ' . strtok($raw['runtimeError']['message'], "\n"));
        $audits = $raw['audits'] ?? [];
        $scores = $numbers = $fixes = $weights = $names = [];
        foreach (self::GROUPS as $id => $name) {
            $score = $raw['categories'][$id]['score'] ?? null;
            $scores[] = ['name' => $name, 'score' => $score === null ? null : (int) round($score * 100)];
            foreach ($raw['categories'][$id]['auditRefs'] ?? [] as $ref) {
                $names[$ref['id']] ??= $name;
                $weights[$ref['id']] = max($weights[$ref['id']] ?? 0, $ref['weight'] ?? 0);
            }
        }
        foreach (self::NUMBERS as $id => $name) {
            if (!isset($audits[$id]['displayValue'])) continue;
            $score = (float) ($audits[$id]['score'] ?? 0);
            $numbers[] = ['name' => $name, 'value' => self::clean($audits[$id]['displayValue']), 'level' => $score >= 0.9 ? 'good' : ($score >= 0.5 ? 'fair' : 'poor'), 'score' => (int) round($score * 100)];
        }
        foreach ($audits as $id => $audit) {
            if (isset(self::NUMBERS[$id]) || !isset($names[$id], $audit['score']) || $audit['score'] >= 0.9 || in_array($audit['scoreDisplayMode'] ?? '', ['informative', 'manual', 'notApplicable', 'error'], true)) continue;
            $saves = max(0, ...array_values(array_map('floatval', $audit['metricSavings'] ?? [0]))) + (float) ($audit['details']['overallSavingsMs'] ?? 0);
            $places = array_values(array_filter(array_map(self::place(...), array_filter($audit['details']['items'] ?? [], 'is_array'))));
            $fixes[] = [
                'title' => self::clean($audit['title']),
                'about' => self::clean($audit['description'] ?? ''),
                'group' => $names[$id],
                'value' => self::clean($audit['displayValue'] ?? ''),
                'places' => array_slice($places, 0, 5),
                'more' => max(0, count($places) - 5),
                'rank' => $saves + $weights[$id] * 50,
            ];
        }
        usort($fixes, fn($a, $b) => $b['rank'] <=> $a['rank']);
        foreach ($fixes as &$fix) unset($fix['rank']);
        $frames = array_map(fn($one) => ['at' => (int) ($one['timing'] ?? 0), 'picture' => self::picture($one['data'] ?? '')], $audits['screenshot-thumbnails']['details']['items'] ?? []);
        return [
            'url' => $raw['finalDisplayedUrl'] ?? $raw['finalUrl'] ?? '',
            'version' => $raw['lighthouseVersion'] ?? '',
            'made' => date(DATE_ATOM),
            'scores' => $scores,
            'numbers' => $numbers,
            'fixes' => $fixes,
            'picture' => self::picture($audits['final-screenshot']['details']['data'] ?? ''),
            'frames' => array_values(array_filter($frames, fn($one) => $one['picture'] !== '')),
        ];
    }

    /** Where a problem is: a tag, a file or a message. @param array<string, mixed> $item */
    private static function place(array $item): string
    {
        $where = $item['node']['snippet'] ?? $item['url'] ?? $item['source']['url'] ?? $item['description'] ?? '';
        return is_string($where) ? mb_substr($where, 0, 300) : '';
    }

    private static function picture(string $data): string
    {
        return preg_match('~^data:image/(jpeg|webp|png);base64,[\w+/=]+$~', $data) ? $data : '';
    }

    /** Lighthouse writes Markdown. This keeps the words and drops the "Learn more" links. */
    private static function clean(string $text): string
    {
        $text = preg_replace('/\s*\[(Learn|More)[^\]]*\]\([^)]*\)\.?/i', '', $text);
        $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text);
        return trim(str_replace(['`', "\u{a0}"], ['', ' '], $text));
    }
}
