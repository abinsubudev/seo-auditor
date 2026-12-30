<?php

namespace SeoAuditor;

/**
 * This tool opens any address a visitor types, so it could be used to reach machines that
 * only the server can see. Every host is looked up here first, private addresses are refused,
 * and the request is then tied to the address that was checked. Redirects go through this too.
 */
final class Guard
{
    /** @var array<string, array{ip: ?string, error: ?string}> */
    private array $known = [];

    public function __construct(private bool $allowLocal) {}

    /** @return array{ip: ?string, error: ?string} */
    public function check(string $url): array
    {
        $parts = parse_url($url);
        $host = strtolower(trim($parts['host'] ?? '', '[]'));
        $port = $parts['port'] ?? null;
        if (!$this->allowLocal && $port && !in_array($port, [80, 443, 8080, 8443], true)) {
            return ['ip' => null, 'error' => 'That port is not allowed.'];
        }
        return $this->known[$host] ??= $this->lookUp($host);
    }

    /** @return array{ip: ?string, error: ?string} */
    private function lookUp(string $host): array
    {
        if ($host === '') return ['ip' => null, 'error' => 'The address has no host.'];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $found = [$host];
        } else {
            $found = gethostbynamel($host) ?: [];
            if (!$found) {
                foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) $found[] = $record['ipv6'];
            }
        }
        if (!$found) return ['ip' => null, 'error' => 'The domain does not exist.'];
        if (!$this->allowLocal) {
            foreach ($found as $ip) {
                if (!self::isPublic($ip)) return ['ip' => null, 'error' => 'This is a private address, so it was not opened.'];
            }
        }
        return ['ip' => $found[0], 'error' => null];
    }

    public static function isPublic(string $ip): bool
    {
        // ::ffff:127.0.0.1 is 127.0.0.1 in another spelling
        $packed = @inet_pton($ip);
        if ($packed === false) return false;
        if (strlen($packed) === 16 && str_starts_with($packed, "\0\0\0\0\0\0\0\0\0\0\xff\xff")) $ip = inet_ntop(substr($packed, 12));
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
        if (str_contains($ip, ':')) return (ord(inet_pton($ip)[0]) & 0xe0) === 0x20; // public IPv6 starts with 2 or 3
        $number = ip2long($ip);
        foreach (['100.64.0.0' => 10, '192.0.0.0' => 24, '198.18.0.0' => 15, '224.0.0.0' => 4] as $start => $bits) {
            if ($number >> (32 - $bits) === ip2long($start) >> (32 - $bits)) return false;
        }
        return true;
    }
}
