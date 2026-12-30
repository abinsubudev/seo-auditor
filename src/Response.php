<?php

namespace SeoAuditor;

final class Response
{
    /** @param array<string, string> $headers  @param list<array{url: string, status: int}> $chain */
    public function __construct(
        public string $url,
        public string $finalUrl,
        public int $status = 0,
        public array $headers = [],
        public string $body = '',
        public int $wait = 0,     // milliseconds until the first byte
        public int $size = 0,     // bytes sent over the network
        public array $chain = [], // the redirects on the way
        public ?string $error = null,
        public bool $cut = false, // the body was longer than we read
    ) {}

    public function ok(): bool
    {
        return $this->error === null && $this->status >= 200 && $this->status < 300;
    }

    public function isHtml(): bool
    {
        $type = strtolower($this->headers['content-type'] ?? '');
        return str_contains($type, 'html') || ($type === '' && preg_match('/^\s*<(?:!doctype|html)/i', $this->body));
    }
}
