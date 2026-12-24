<?php
declare(strict_types=1);

namespace KramKit\Checkout\Model;

/** Compact generated HTML without touching user input, preformatted text or CSP-sensitive content. */
class Markup
{
    public static function compact(string $html): string
    {
        $pattern = '~<(textarea|pre|script|style)\b[^>]*>.*?</\1\s*>(*SKIP)(*F)|'
            . '^[ \t]+(?=<)|</option>(?=<option[ >])~ims';
        return preg_replace($pattern, '', $html) ?? $html;
    }
}
