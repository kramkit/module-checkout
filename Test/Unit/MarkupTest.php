<?php
declare(strict_types=1);

namespace KramKit\Checkout\Test\Unit;

use KramKit\Checkout\Model\Markup;
use PHPUnit\Framework\TestCase;

class MarkupTest extends TestCase
{
    public function testWhitespaceAndClosingTagsRemainIntactInSensitiveElements(): void
    {
        $sample = "\n    <option>A</option><option>B</option>\n   ";
        foreach (['textarea', 'pre', 'script', 'style'] as $tag) {
            $input = "<$tag class=\"keep\">$sample</$tag>";
            self::assertSame($input, Markup::compact($input));
        }
        self::assertSame("\n<option>A<option>B</option>\n   ", Markup::compact($sample));
        self::assertSame('<p>First <b>second</b></p>', Markup::compact('   <p>First <b>second</b></p>'));
    }
}
