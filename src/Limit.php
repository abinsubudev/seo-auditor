<?php

namespace SeoAuditor;

/**
 * Counts audits per hour on a public server, for each visitor and for everyone together.
 * The total matters most: an address in a header can be made up, the total can't be avoided.
 */
final class Limit
{
    public function __construct(private int $each, private int $total, private string $file = '')
    {
        $this->file = $file ?: sys_get_temp_dir() . '/seo-auditor-limit.json';
    }

    public function take(string $visitor, ?int $now = null): void
    {
        $now ??= time();
        $file = fopen($this->file, 'c+');
        if (!$file || !flock($file, LOCK_EX)) throw new Problem('The server is busy. Try again in a minute.');
        try {
            $past = json_decode((string) stream_get_contents($file), true) ?: [];
            $past = array_values(array_filter($past, fn($one) => $one[1] > $now - 3600));
            $who = substr(hash('sha256', $visitor), 0, 16);
            $mine = count(array_filter($past, fn($one) => $one[0] === $who));
            if ($mine >= $this->each) throw new Problem("You have used your $this->each audits for this hour. Try again later, or run the tool on your own computer.");
            if (count($past) >= $this->total) throw new Problem('Many people are using this free server right now. Try again in an hour, or run the tool on your own computer.');
            $past[] = [$who, $now];
            ftruncate($file, 0);
            rewind($file);
            fwrite($file, json_encode($past));
        } finally {
            fclose($file);
        }
    }
}
