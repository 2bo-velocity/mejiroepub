<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Unit;

use MejiroEPUB\Document;
use MejiroEPUB\DocumentInfo;
use MejiroEPUB\Exception\ValidationException;
use MejiroEPUB\ReadingDirection;
use MejiroEPUB\Style\StyleOptions;
use MejiroEPUB\Tests\Support\RecordingLogger;
use MejiroEPUB\Tests\Support\ZipReader;
use MejiroEPUB\Text\Notation;
use MejiroEPUB\Text\Paragraph;
use MejiroEPUB\Text\WritingMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Stage 1: notation, ruby / emphasis / tate-chu-yoko markup, writing mode and
 * page progression, as they appear in the written package.
 */
final class TypesettingTest extends TestCase
{
    public function testNovelNotationBecomesRubyAndEmphasisMarkup(): void
    {
        $p = $this->firstParagraph(Notation::novel(), '｜彼女《かのじょ》は《《静かに》》東京（とうきょう）へ<行った>。');

        self::assertSame(
            '<p><ruby>彼女<rp>（</rp><rt>かのじょ</rt><rp>）</rp></ruby>は<em class="boten">静かに</em>'
            . '<ruby>東京<rp>（</rp><rt>とうきょう</rt><rp>）</rp></ruby>へ&lt;行った&gt;。</p>',
            $p,
        );
    }

    public function testPlainNotationIsTheDefault(): void
    {
        $xhtml = $this->section(null, '｜漢字《かんじ》');

        self::assertStringContainsString('<p>｜漢字《かんじ》</p>', $xhtml);
    }

    public function testMarkupInsideRubyIsEscaped(): void
    {
        $p = $this->firstParagraph(Notation::novel(), '｜<b>&《<i>》');

        self::assertSame('<p><ruby>&lt;b&gt;&amp;<rp>（</rp><rt>&lt;i&gt;</rt><rp>）</rp></ruby></p>', $p);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function autoTcy(): iterable
    {
        yield 'two digits' => ['第12話', '第<span class="tcy">12</span>話'];
        yield 'one digit stays' => ['第1話', '第1話'];
        yield 'three digits stay' => ['第123話', '第123話'];
        yield 'two runs' => ['12時34分', '<span class="tcy">12</span>時<span class="tcy">34</span>分'];
        yield 'at the edges' => ['24', '<span class="tcy">24</span>'];
        yield 'full-width digits stay' => ['第１２話', '第１２話'];
        yield 'escaped text around' => ['<12>', '&lt;<span class="tcy">12</span>&gt;'];
    }

    #[DataProvider('autoTcy')]
    public function testTwoDigitRunsAreTateChuYokoInVerticalText(string $line, string $expected): void
    {
        self::assertSame("<p>{$expected}</p>", $this->firstParagraph(Notation::plain(), $line, WritingMode::VERTICAL_RL));
    }

    public function testAutoTcyIsVerticalOnly(): void
    {
        self::assertSame('<p>第12話</p>', $this->firstParagraph(Notation::plain(), '第12話', WritingMode::HORIZONTAL_TB));
    }

    public function testAutoTcyCanBeSwitchedOff(): void
    {
        self::assertSame('<p>第12話</p>', $this->firstParagraph(Notation::plain(), '第12話', WritingMode::VERTICAL_RL, new StyleOptions(autoTcy: false)));
    }

    public function testDigitsInsideRubyAreNotSplit(): void
    {
        $p = $this->firstParagraph(Notation::novel(), '｜12《じゅうに》', WritingMode::VERTICAL_RL);

        self::assertSame('<p><ruby>12<rp>（</rp><rt>じゅうに</rt><rp>）</rp></ruby></p>', $p);
    }

    public function testParagraphsCanBeBuiltFromParts(): void
    {
        $xhtml = $this->section(Notation::novel(), [
            Paragraph::of()->text('西暦')->tcy('20')->text('世紀の')->ruby('東京', 'とうきょう')->emphasis('物語')->text('《《そのまま》》'),
            Paragraph::blank(),
            'notation still applies to strings: 《《傍点》》',
        ]);

        self::assertStringContainsString(
            "<p>西暦<span class=\"tcy\">20</span>世紀の<ruby>東京<rp>（</rp><rt>とうきょう</rt><rp>）</rp></ruby><em class=\"boten\">物語</em>《《そのまま》》</p>\n"
            . "<p class=\"blank\"><br/></p>\n"
            . "<p>notation still applies to strings: <em class=\"boten\">傍点</em></p>",
            $xhtml,
        );
    }

    public function testParagraphPartsAreRepairedAndCounted(): void
    {
        $logger = new RecordingLogger();
        $book = new Document($this->info(), notation: Notation::novel(), logger: $logger, modified: $this->modified());
        $book->section('一', [Paragraph::of()->text("a\x01")->ruby("漢\x02", "か\xFF")]);
        $xhtml = ZipReader::files($book->output())['EPUB/xhtml/sec-0001.xhtml'];

        self::assertStringContainsString("<p>a<ruby>漢<rp>（</rp><rt>か\u{FFFD}</rt><rp>）</rp></ruby></p>", $xhtml);
        self::assertSame(2, $logger->at('warning')[0]['context']['removed']);
        self::assertSame(1, $logger->at('warning')[0]['context']['replaced']);
    }

    public function testEmptyRubyPartIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        Paragraph::of()->ruby('漢字', '');
    }

    public function testSectionTitleIsReducedToPlainText(): void
    {
        $files = ZipReader::files(
            (new Document($this->info(), notation: Notation::novel(), modified: $this->modified()))
                ->section('第一話　｜旅立《たびだ》ち', 'a')
                ->output(),
        );

        self::assertStringContainsString('<h2>第一話　旅立ち</h2>', $files['EPUB/xhtml/sec-0001.xhtml']);
        self::assertStringContainsString('<title>第一話　旅立ち</title>', $files['EPUB/xhtml/sec-0001.xhtml']);
        self::assertStringContainsString('>第一話　旅立ち</a>', $files['EPUB/xhtml/nav.xhtml']);
    }

    /**
     * @return iterable<string, array{WritingMode, ReadingDirection, string}>
     */
    public static function progression(): iterable
    {
        yield 'horizontal, auto' => [WritingMode::HORIZONTAL_TB, ReadingDirection::AUTO, 'ltr'];
        yield 'vertical, auto' => [WritingMode::VERTICAL_RL, ReadingDirection::AUTO, 'rtl'];
        yield 'horizontal, forced rtl' => [WritingMode::HORIZONTAL_TB, ReadingDirection::RIGHT_TO_LEFT, 'rtl'];
        yield 'vertical, forced ltr' => [WritingMode::VERTICAL_RL, ReadingDirection::LEFT_TO_RIGHT, 'ltr'];
    }

    #[DataProvider('progression')]
    public function testPageProgressionFollowsWritingModeUnlessForced(WritingMode $mode, ReadingDirection $direction, string $expected): void
    {
        $opf = ZipReader::files(
            (new Document($this->info(), writingMode: $mode, direction: $direction, modified: $this->modified()))->section('一', 'a')->output(),
        )['EPUB/package.opf'];

        self::assertStringContainsString("<spine page-progression-direction=\"{$expected}\">", $opf);
    }

    public function testStylesheetMatchesTheWritingModeAndIsLinkedAndListed(): void
    {
        $vertical = ZipReader::files((new Document($this->info(), writingMode: WritingMode::VERTICAL_RL, modified: $this->modified()))->section('一', 'a')->output());
        $horizontal = ZipReader::files((new Document($this->info(), modified: $this->modified()))->section('一', 'a')->output());

        self::assertStringContainsString('writing-mode: vertical-rl;', $vertical['EPUB/style/base.css']);
        self::assertStringContainsString('writing-mode: horizontal-tb;', $horizontal['EPUB/style/base.css']);
        self::assertStringContainsString('<link rel="stylesheet" type="text/css" href="../style/base.css"/>', $vertical['EPUB/xhtml/sec-0001.xhtml']);
        self::assertStringContainsString('<item id="css" href="style/base.css" media-type="text/css"/>', $vertical['EPUB/package.opf']);
    }

    /**
     * @param string|iterable<mixed> $body
     */
    private function section(?Notation $notation, string|iterable $body, WritingMode $mode = WritingMode::HORIZONTAL_TB, StyleOptions $style = new StyleOptions()): string
    {
        $book = new Document($this->info(), writingMode: $mode, notation: $notation, style: $style, modified: $this->modified());

        return ZipReader::files($book->section('一', $body)->output())['EPUB/xhtml/sec-0001.xhtml'];
    }

    private function firstParagraph(Notation $notation, string $line, WritingMode $mode = WritingMode::HORIZONTAL_TB, StyleOptions $style = new StyleOptions()): string
    {
        $xhtml = $this->section($notation, $line, $mode, $style);
        if (\preg_match('#<p>.*?</p>#u', $xhtml, $m) !== 1) {
            self::fail("No paragraph in:\n{$xhtml}");
        }

        return $m[0];
    }

    private function info(): DocumentInfo
    {
        return new DocumentInfo('吾輩は猫である', 'ja', identifier: 'urn:uuid:6f1c7a52-0d1e-4c8a-9b0f-2a5e3d4c1b70');
    }

    private function modified(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-06T00:30:00Z');
    }
}
