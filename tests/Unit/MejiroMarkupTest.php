<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Unit;

use MejiroEPUB\Document;
use MejiroEPUB\DocumentInfo;
use MejiroEPUB\Exception\ValidationException;
use MejiroEPUB\Tests\Support\RecordingLogger;
use MejiroEPUB\Tests\Support\ZipReader;
use MejiroEPUB\Text\FootnoteNumbering;
use MejiroEPUB\Text\FootnoteStyle;
use MejiroEPUB\Text\Notation;
use MejiroEPUB\Text\Paragraph;
use MejiroEPUB\Text\WritingMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the MejiroPDF notation becomes in XHTML, footnotes included, and what
 * happens to the parts EPUB cannot carry. How a line is *read* is pinned
 * against MejiroPDF itself (MejiroNotationCompatibilityTest); this is how it
 * is *written*.
 */
final class MejiroMarkupTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function markup(): iterable
    {
        yield 'bold and italic carry stress' => ['**太字**と*斜体*', '<p><strong>太字</strong>と<em>斜体</em></p>'];
        yield 'strike and highlight' => ['~~取消~~==蛍光==', '<p><s>取消</s><mark>蛍光</mark></p>'];
        yield 'ruby' => ['|漢字《かんじ》と{東京|とうきょう}', '<p><ruby>漢字<rp>（</rp><rt>かんじ</rt><rp>）</rp></ruby>と<ruby>東京<rp>（</rp><rt>とうきょう</rt><rp>）</rp></ruby></p>'];
        yield 'escape' => ['\\*星\\*', '<p>*星*</p>'];
        yield 'tcy' => ['^24^時間', '<p><span class="tcy">24</span>時間</p>'];
        yield 'nesting' => ['**[|漢字《かんじ》](https://example.com)**', '<p><strong><a href="https://example.com"><ruby>漢字<rp>（</rp><rt>かんじ</rt><rp>）</rp></ruby></a></strong></p>'];
        yield 'attributes nest, later inside' => ['[字]{.bold .underline color=#C00}', '<p><strong><u><span style="color: #C00">字</span></u></strong></p>'];
        yield 'background' => ['[字]{bg=#ffff00}', '<p><span style="background-color: #ffff00">字</span></p>'];
        yield 'bouten attribute' => ['[強く]{.bouten}', '<p><em class="boten">強く</em></p>'];
        yield 'empty attributes are just text' => ['[字]{}', '<p>字</p>'];
        yield 'mailto' => ['[連絡](mailto:a@example.com)', '<p><a href="mailto:a@example.com">連絡</a></p>'];
        yield 'url is escaped' => ['[a](https://e.com/?a=1&b="2")', '<p><a href="https://e.com/?a=1&amp;b=&quot;2&quot;">a</a></p>'];
    }

    #[DataProvider('markup')]
    public function testNotationBecomesMarkup(string $line, string $expected): void
    {
        self::assertSame($expected, $this->paragraphs($this->section($line))[0]);
    }

    public function testAFootnoteIsAReferenceAndANoteAtTheEndOfTheSection(): void
    {
        $xhtml = $this->section("本文((注の**本文**))です。\n次の段落((二つ目))。");

        self::assertStringContainsString(
            '<p>本文<a class="noteref" epub:type="noteref" role="doc-noteref" href="#fn-1" id="fnref-1">1</a>です。</p>',
            $xhtml,
        );
        self::assertStringContainsString(
            "<p>次の段落<a class=\"noteref\" epub:type=\"noteref\" role=\"doc-noteref\" href=\"#fn-2\" id=\"fnref-2\">2</a>。</p>\n"
            . '<aside class="footnote" epub:type="footnote" role="doc-footnote" id="fn-1"><p><a class="backlink" role="doc-backlink" href="#fnref-1">1</a> 注の<strong>本文</strong></p></aside>' . "\n"
            . '<aside class="footnote" epub:type="footnote" role="doc-footnote" id="fn-2"><p><a class="backlink" role="doc-backlink" href="#fnref-2">2</a> 二つ目</p></aside>' . "\n"
            . '</section>',
            $xhtml,
        );
    }

    public function testNumberingContinuesAcrossSectionsByDefaultAsInMejiroPdf(): void
    {
        $files = ZipReader::files($this->book()->section('一', 'a((x))b((y))')->section('二', 'c((z))')->output());

        self::assertStringContainsString('id="fnref-3">3</a>', $files['EPUB/xhtml/sec-0002.xhtml']);
        self::assertStringContainsString('id="fn-3"', $files['EPUB/xhtml/sec-0002.xhtml']);
    }

    public function testNumberingCanRestartInEachSection(): void
    {
        $files = ZipReader::files(
            $this->book(footnotes: new FootnoteStyle(FootnoteNumbering::PER_SECTION))->section('一', 'a((x))b((y))')->section('二', 'c((z))')->output(),
        );

        self::assertStringContainsString('id="fnref-1">1</a>', $files['EPUB/xhtml/sec-0002.xhtml']);
        self::assertStringNotContainsString('fn-3', $files['EPUB/xhtml/sec-0002.xhtml']);
    }

    public function testANoteInsideLinkTextIsReferencedAfterTheLinkSinceAnchorsDoNotNest(): void
    {
        self::assertSame(
            '<p><a href="https://example.com">本文</a><a class="noteref" epub:type="noteref" role="doc-noteref" href="#fn-1" id="fnref-1">1</a>後</p>',
            $this->paragraphs($this->section('[本文((注))](https://example.com)後'))[0],
        );
    }

    public function testParagraphBuilderAddsFootnotesWhateverTheNotation(): void
    {
        $book = new Document($this->info(), notation: Notation::novel(), modified: $this->modified());
        $book->section('一', [Paragraph::of()->ruby('漢字', 'かんじ')->footnote('<注>')->text('。')]);
        $xhtml = ZipReader::files($book->output())['EPUB/xhtml/sec-0001.xhtml'];

        self::assertStringContainsString('</ruby><a class="noteref"', $xhtml);
        self::assertStringContainsString('href="#fnref-1">1</a> &lt;注&gt;</p></aside>', $xhtml);
    }

    public function testAnEmptyFootnoteIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        Paragraph::of()->footnote('');
    }

    public function testSubheadingIsAnH3AndKeepNextAClass(): void
    {
        $p = $this->paragraphs($this->section("[第一節]{.subhead}\n[前置き]{.keepnext}\n本文"));

        self::assertSame(['<h3>第一節</h3>', '<p class="keepnext">前置き</p>', '<p>本文</p>'], $p);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function disallowedLinks(): iterable
    {
        yield 'javascript' => ['[押す](javascript:void)', '<p>[押す](javascript:void)</p>'];
        yield 'relative' => ['[次へ](next.xhtml)', '<p>[次へ](next.xhtml)</p>'];
        yield 'file' => ['[x](file:///etc/passwd)', '<p>[x](file:///etc/passwd)</p>'];
    }

    #[DataProvider('disallowedLinks')]
    public function testALinkThatMayNotBeOneIsWrittenAsTypedAndReported(string $line, string $expected): void
    {
        $logger = new RecordingLogger();
        $xhtml = $this->section($line, $logger);

        self::assertSame($expected, $this->paragraphs($xhtml)[0]);
        self::assertStringNotContainsString('<a ', $xhtml);
        self::assertCount(1, $logger->at('warning'));
    }

    public function testWhatEpubCannotCarryKeepsTheTextAndIsReportedOncePerBook(): void
    {
        $logger = new RecordingLogger();
        $book = $this->book($logger);
        $book->section('一', "[大]{size=20pt}[昔]{.dropcap}[字]{.foo}[赤]{color=red}\n[大]{size=9pt}");
        $book->section('二', '[大]{size=20pt}[赤]{color=red}');
        $xhtml = ZipReader::files($book->output())['EPUB/xhtml/sec-0001.xhtml'];

        self::assertStringContainsString('<p>大昔字赤</p>', $xhtml);
        self::assertStringNotContainsString('style=', $xhtml);
        $messages = \array_map(static fn (array $r): string => (string) $r['context']['message'], $logger->at('warning'));
        self::assertCount(4, $messages, \implode("\n", $messages));   // size, dropcap, .foo, color=red
    }

    public function testStyleValuesCannotEscapeTheAttribute(): void
    {
        $xhtml = $this->section('[字]{color=#000;background:url(x)}');

        self::assertStringNotContainsString('style=', $xhtml);
    }

    public function testTitlesDropNotesAndMarkup(): void
    {
        $files = ZipReader::files($this->book()->section('第一章((注))　**始まり**', '本文')->output());

        self::assertStringContainsString('<h2>第一章　始まり</h2>', $files['EPUB/xhtml/sec-0001.xhtml']);
        self::assertStringContainsString('>第一章　始まり</a>', $files['EPUB/xhtml/nav.xhtml']);
    }

    public function testAutoTcyDoesNotNestInsideAnExplicitCell(): void
    {
        $book = new Document($this->info(), writingMode: WritingMode::VERTICAL_RL, notation: Notation::mejiro(), modified: $this->modified());
        $xhtml = ZipReader::files($book->section('一', '[12]{.tcy}と34')->output())['EPUB/xhtml/sec-0001.xhtml'];

        self::assertStringContainsString('<p><span class="tcy">12</span>と<span class="tcy">34</span></p>', $xhtml);
    }

    private function book(?RecordingLogger $logger = null, FootnoteStyle $footnotes = new FootnoteStyle()): Document
    {
        return new Document($this->info(), notation: Notation::mejiro(), footnoteStyle: $footnotes, logger: $logger, modified: $this->modified());
    }

    private function section(string $body, ?RecordingLogger $logger = null): string
    {
        return ZipReader::files($this->book($logger)->section('一', $body)->output())['EPUB/xhtml/sec-0001.xhtml'];
    }

    /**
     * @return list<string> Each paragraph-level element of the body, in order.
     */
    private function paragraphs(string $xhtml): array
    {
        \preg_match_all('#<(p|h3)(?: class="[^"]*")?>.*?</\1>#u', \substr($xhtml, (int) \strpos($xhtml, '</h2>')), $m);

        return \array_values(\array_filter($m[0], static fn (string $p): bool => !\str_contains($p, 'class="backlink"')));
    }

    private function info(): DocumentInfo
    {
        return new DocumentInfo('目白', 'ja', identifier: 'urn:uuid:6f1c7a52-0d1e-4c8a-9b0f-2a5e3d4c1b70');
    }

    private function modified(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-06T00:30:00Z');
    }
}
