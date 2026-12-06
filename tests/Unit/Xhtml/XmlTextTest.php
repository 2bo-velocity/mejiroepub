<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Unit\Xhtml;

use MejiroEPUB\Xhtml\XmlText;
use PHPUnit\Framework\TestCase;

final class XmlTextTest extends TestCase
{
    public function testCleanTextIsUntouched(): void
    {
        $text = "　吾輩は猫である。\t<名前>はまだ & 無い。";

        self::assertSame(['text' => $text, 'removed' => 0, 'replaced' => 0], XmlText::sanitize($text));
    }

    public function testRemovesCharactersXmlForbids(): void
    {
        $result = XmlText::sanitize("a\x00b\x08c\x0Bd\x0Ce\x1Ff\x7Fg\u{0085}h\u{FFFF}i\re");

        self::assertSame('abcdefghie', $result['text']);
        self::assertSame(9, $result['removed']);
        self::assertSame(0, $result['replaced']);
    }

    public function testKeepsTabAndLineFeed(): void
    {
        self::assertSame("a\tb\nc", XmlText::sanitize("a\tb\nc")['text']);
    }

    public function testReplacesInvalidUtf8WithReplacementCharacter(): void
    {
        $result = XmlText::sanitize("猫\xFFです\xC3");

        self::assertSame("猫\u{FFFD}です\u{FFFD}", $result['text']);
        self::assertSame(2, $result['replaced']);
    }

    public function testRepairDoesNotDecodeEntitiesThatWereLiteralText(): void
    {
        // The repair path escapes and decodes; text that *looks* like an entity
        // must come back exactly as written.
        $result = XmlText::sanitize("&lt;b&gt; &amp; \xFF");

        self::assertSame("&lt;b&gt; &amp; \u{FFFD}", $result['text']);
    }

    public function testAnExistingReplacementCharacterIsNotCounted(): void
    {
        self::assertSame(1, XmlText::sanitize("\u{FFFD}\xFF")['replaced']);
    }
}
