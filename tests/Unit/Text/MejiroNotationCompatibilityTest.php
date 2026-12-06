<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Unit\Text;

use MejiroEPUB\Text\Inline\Emphasis;
use MejiroEPUB\Text\Inline\Footnote;
use MejiroEPUB\Text\Inline\InlineNode;
use MejiroEPUB\Text\Inline\Link;
use MejiroEPUB\Text\Inline\Ruby;
use MejiroEPUB\Text\Inline\Span;
use MejiroEPUB\Text\Inline\SpanKind;
use MejiroEPUB\Text\Inline\Tcy;
use MejiroEPUB\Text\Inline\TextRun;
use MejiroEPUB\Text\Notation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Notation::mejiro() must read a line exactly as MejiroPDF's TextTokenizer
 * does, or one manuscript would mean different things in the two libraries.
 * expected.json is that tokenizer's output, generated from corpus.json; this
 * test never computes an expectation itself.
 *
 * The two shapes differ — MejiroPDF yields flat runs each carrying a style,
 * the library a tree — so the tree is flattened into runs here, applying
 * MejiroPDF's rules for what a construct does to the style (a link underlines
 * and colours #0066CC unless a colour is set; a highlight is #FFF176; a
 * subheading also keeps with the next paragraph). Adjacent runs of the same
 * style are merged on both sides: how text is chunked is not a meaning.
 */
final class MejiroNotationCompatibilityTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/mejiro-notation';

    /**
     * @return iterable<string, array{string, list<array<string, mixed>>}>
     */
    public static function cases(): iterable
    {
        /** @var array{cases: array<string, string>} $corpus */
        $corpus = \json_decode((string) \file_get_contents(self::FIXTURES . '/corpus.json'), true, flags: \JSON_THROW_ON_ERROR);
        /** @var array{cases: array<string, list<array<string, mixed>>>} $expected */
        $expected = \json_decode((string) \file_get_contents(self::FIXTURES . '/expected.json'), true, flags: \JSON_THROW_ON_ERROR);

        foreach ($corpus['cases'] as $name => $input) {
            if (!isset($expected['cases'][$name])) {
                throw new \RuntimeException("expected.json has no case '{$name}'; regenerate it.");
            }
            yield $name => [$input, $expected['cases'][$name]];
        }
    }

    /**
     * @param list<array<string, mixed>> $reference
     */
    #[DataProvider('cases')]
    public function testAgreesWithMejiroPdf(string $input, array $reference): void
    {
        $ours = [];
        self::flatten(Notation::mejiro()->parse($input), [], $ours);

        $theirs = \array_map(static function (array $token): array {
            /** @var array<string, mixed> $style */
            $style = (array) $token['style'];
            \ksort($style);

            return ['text' => $token['text'], 'ruby' => $token['ruby'], 'footnote' => $token['footnote'], 'style' => $style];
        }, $reference);

        self::assertSame(self::merge($theirs), self::merge($ours));
    }

    public function testFixtureCoversEveryCorpusCaseAndNothingElse(): void
    {
        /** @var array{cases: array<string, string>} $corpus */
        $corpus = \json_decode((string) \file_get_contents(self::FIXTURES . '/corpus.json'), true, flags: \JSON_THROW_ON_ERROR);
        /** @var array{cases: array<string, mixed>, reference: array{commit: ?string}} $expected */
        $expected = \json_decode((string) \file_get_contents(self::FIXTURES . '/expected.json'), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame(\array_keys($corpus['cases']), \array_keys($expected['cases']));
        self::assertNotNull($expected['reference']['commit'], 'expected.json must record which MejiroPDF revision produced it.');
        foreach ($corpus['cases'] as $name => $input) {
            self::assertStringNotContainsString("\n", $input, "{$name}: the library reads one line at a time");
        }
    }

    /**
     * @param list<InlineNode>     $nodes
     * @param array<string, mixed> $style
     * @param list<array{text: string, ruby: ?string, footnote: ?string, style: array<string, mixed>}> $out
     */
    private static function flatten(array $nodes, array $style, array &$out): void
    {
        foreach ($nodes as $node) {
            match (true) {
                $node instanceof TextRun => $out[] = self::token($node->text, $style),
                $node instanceof Ruby => $out[] = self::token($node->base, $style, ruby: $node->reading),
                $node instanceof Emphasis => $out[] = self::token($node->text, ['isBouten' => true] + $style),
                $node instanceof Tcy => $out[] = self::token($node->text, ['isTcy' => true] + $style),
                $node instanceof Footnote => $out[] = self::token('', $style, footnote: $node->source),
                $node instanceof Link => self::flatten($node->children, ['isUnderline' => true, 'linkUrl' => $node->url] + $style + ['color' => '#0066CC'], $out),
                $node instanceof Span => self::flatten($node->children, self::apply($node, $style), $out),
                default => throw new \LogicException('Unknown node ' . $node::class),
            };
        }
    }

    /**
     * @param array<string, mixed> $style
     *
     * @return array<string, mixed>
     */
    private static function apply(Span $span, array $style): array
    {
        return match ($span->kind) {
            SpanKind::BOLD => ['isBold' => true] + $style,
            SpanKind::ITALIC => ['isItalic' => true] + $style,
            SpanKind::UNDERLINE => ['isUnderline' => true] + $style,
            SpanKind::STRIKETHROUGH => ['isStrikethrough' => true] + $style,
            SpanKind::HIGHLIGHT => ['backgroundColor' => '#FFF176'] + $style,
            SpanKind::BOUTEN => ['isBouten' => true] + $style,
            SpanKind::TCY => ['isTcy' => true] + $style,
            SpanKind::DROPCAP => ['isDropCap' => true] + $style,
            SpanKind::KEEP_NEXT => ['keepWithNext' => true] + $style,
            SpanKind::SUBHEAD => ['keepWithNext' => true, 'isSubheading' => true] + $style,
            SpanKind::COLOR => ['color' => $span->value] + $style,
            SpanKind::BACKGROUND => ['backgroundColor' => $span->value] + $style,
            SpanKind::SIZE => ['fontSize' => (float) \str_replace('pt', '', (string) $span->value)] + $style,
            SpanKind::UNKNOWN => $style,
        };
    }

    /**
     * @param array<string, mixed> $style
     *
     * @return array{text: string, ruby: ?string, footnote: ?string, style: array<string, mixed>}
     */
    private static function token(string $text, array $style, ?string $ruby = null, ?string $footnote = null): array
    {
        \ksort($style);

        return ['text' => $text, 'ruby' => $ruby, 'footnote' => $footnote, 'style' => $style];
    }

    /**
     * Join neighbouring plain runs of one style; JSON turns 14.0 into 14, so
     * numbers are compared as floats.
     *
     * @param list<array{text: mixed, ruby: mixed, footnote: mixed, style: array<string, mixed>}> $tokens
     *
     * @return list<array{text: mixed, ruby: mixed, footnote: mixed, style: array<string, mixed>}>
     */
    private static function merge(array $tokens): array
    {
        $out = [];
        foreach ($tokens as $token) {
            $token['style'] = \array_map(static fn (mixed $v): mixed => \is_int($v) ? (float) $v : $v, $token['style']);
            $last = \array_key_last($out);
            if ($last !== null
                && $token['ruby'] === null && $token['footnote'] === null
                && $out[$last]['ruby'] === null && $out[$last]['footnote'] === null
                && $out[$last]['style'] === $token['style']
            ) {
                $out[$last]['text'] .= $token['text'];
                continue;
            }
            $out[] = $token;
        }

        return $out;
    }
}
