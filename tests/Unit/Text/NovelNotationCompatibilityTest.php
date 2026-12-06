<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Unit\Text;

use MejiroEPUB\Text\Inline\Emphasis;
use MejiroEPUB\Text\Inline\InlineNode;
use MejiroEPUB\Text\Inline\Ruby;
use MejiroEPUB\Text\Inline\TextRun;
use MejiroEPUB\Text\Lines;
use MejiroEPUB\Text\Notation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Notation::novel() must split text exactly as the novel site's own parser
 * does, or the EPUB would disagree with the site's pages and PDFs.
 * expected.json is that parser's output, generated from corpus.json; this test
 * never computes an expectation itself.
 *
 * The reference parses a whole text at once, while the library parses one line
 * at a time. Since no construct may contain a line break, the two must agree;
 * multi-line cases check that by rejoining the lines with "\n" text.
 */
final class NovelNotationCompatibilityTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/novel-notation';

    /**
     * @return iterable<string, array{string, list<array<string, string>>}>
     */
    public static function cases(): iterable
    {
        /** @var array{cases: array<string, string>} $corpus */
        $corpus = \json_decode((string) \file_get_contents(self::FIXTURES . '/corpus.json'), true, flags: \JSON_THROW_ON_ERROR);
        /** @var array{cases: array<string, list<array<string, string>>>} $expected */
        $expected = \json_decode((string) \file_get_contents(self::FIXTURES . '/expected.json'), true, flags: \JSON_THROW_ON_ERROR);

        foreach ($corpus['cases'] as $name => $input) {
            if (!isset($expected['cases'][$name])) {
                throw new \RuntimeException("expected.json has no case '{$name}'; regenerate it.");
            }
            yield $name => [$input, $expected['cases'][$name]];
        }
    }

    /**
     * @param list<array<string, string>> $reference
     */
    #[DataProvider('cases')]
    public function testAgreesWithTheReferenceParser(string $input, array $reference): void
    {
        $notation = Notation::novel();

        $ours = [];
        $first = true;
        foreach (Lines::of($input) as $line) {
            self::assertIsString($line);
            if (!$first) {
                $ours[] = ['type' => 'text', 'value' => "\n"];
            }
            $first = false;
            foreach ($notation->parse($line) as $node) {
                $ours[] = self::shape($node);
            }
        }

        self::assertSame(self::mergeText(self::withoutSource($reference)), self::mergeText($ours));
    }

    public function testFixtureCoversEveryCorpusCaseAndNothingElse(): void
    {
        /** @var array{cases: array<string, string>} $corpus */
        $corpus = \json_decode((string) \file_get_contents(self::FIXTURES . '/corpus.json'), true, flags: \JSON_THROW_ON_ERROR);
        /** @var array{cases: array<string, mixed>, reference: array{commit: ?string}} $expected */
        $expected = \json_decode((string) \file_get_contents(self::FIXTURES . '/expected.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame(\array_keys($corpus['cases']), \array_keys($expected['cases']));
        self::assertNotNull($expected['reference']['commit'], 'expected.json must record which reference revision produced it.');
    }

    public function testImplicitRubyCanBeSwitchedOff(): void
    {
        $nodes = Notation::novel(implicitRuby: false)->parse('東京（とうきょう）と｜漢字《かんじ》');

        self::assertEquals([new TextRun('東京（とうきょう）と'), new Ruby('漢字', 'かんじ')], $nodes);
    }

    public function testPlainNotationInterpretsNothing(): void
    {
        self::assertEquals([new TextRun('｜漢字《かんじ》《《傍点》》')], Notation::plain()->parse('｜漢字《かんじ》《《傍点》》'));
    }

    public function testPlainTextKeepsRubyBaseAndEmphasisText(): void
    {
        self::assertSame('第一話　東京の絶対', Notation::novel()->plainText('第一話　｜東京《とうきょう》の《《絶対》》'));
    }

    /**
     * @return array<string, string>
     */
    private static function shape(InlineNode $node): array
    {
        return match (true) {
            $node instanceof TextRun => ['type' => 'text', 'value' => $node->text],
            $node instanceof Ruby => ['type' => 'ruby', 'base' => $node->base, 'reading' => $node->reading],
            $node instanceof Emphasis => ['type' => 'emphasis', 'value' => $node->text],
            default => throw new \LogicException('novel() produced an unexpected node ' . $node::class),
        };
    }

    /**
     * `source` is the matched notation; it is implied by the other fields, and
     * the library does not keep it.
     *
     * @param list<array<string, string>> $segments
     *
     * @return list<array<string, string>>
     */
    private static function withoutSource(array $segments): array
    {
        return \array_map(static function (array $s): array {
            unset($s['source']);

            return $s;
        }, $segments);
    }

    /**
     * @param list<array<string, string>> $segments
     *
     * @return list<array<string, string>>
     */
    private static function mergeText(array $segments): array
    {
        $out = [];
        foreach ($segments as $s) {
            $last = \array_key_last($out);
            if ($s['type'] === 'text' && $last !== null && $out[$last]['type'] === 'text') {
                $out[$last]['value'] .= $s['value'];
                continue;
            }
            $out[] = $s;
        }

        return $out;
    }
}
