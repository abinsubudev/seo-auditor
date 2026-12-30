<?php

namespace SeoAuditor;

/** Something the visitor should be told in plain words. */
final class Problem extends \RuntimeException
{
    /** $kind lets the page offer more than the words, such as the setup steps. */
    public function __construct(string $text, public readonly string $kind = '')
    {
        parent::__construct($text);
    }
}
