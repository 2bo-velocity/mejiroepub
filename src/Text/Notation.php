<?php

declare(strict_types=1);

/**
 * MejiroEPUB — A modern, stream-first, memory-efficient EPUB 3 engine for PHP 8.3+.
 *
 * Copyright (C) 2026 Yusuke Tsubonoue <support@2bo-velocity.com>
 *
 * This program is free software: you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License as published by the Free
 * Software Foundation, either version 3 of the License, or (at your option) any
 * later version. This program is distributed WITHOUT ANY WARRANTY; see the GNU
 * Affero General Public License <https://www.gnu.org/licenses/> for details.
 */

namespace MejiroEPUB\Text;

use MejiroEPUB\Text\Inline\Emphasis;
use MejiroEPUB\Text\Inline\Footnote;
use MejiroEPUB\Text\Inline\InlineNode;
use MejiroEPUB\Text\Inline\Link;
use MejiroEPUB\Text\Inline\Nodes;
use MejiroEPUB\Text\Inline\Ruby;
use MejiroEPUB\Text\Inline\Span;
use MejiroEPUB\Text\Inline\SpanKind;
use MejiroEPUB\Text\Inline\Tcy;
use MejiroEPUB\Text\Inline\TextRun;

/**
 * Which parts of a body string are markup, and which are text.
 *
 * There is no one right answer, so the caller chooses. A web-novel manuscript
 * and a Markdown-flavoured document give different meanings to the same
 * characters — `*` is a scene separator in one and emphasis in the other, `\`
 * is part of a kaomoji in one and an escape in the other, and `漢字((かな))`
 * is ruby on a novel site but a footnote in MejiroPDF's syntax. A single
 * grammar would silently mangle one of them. Profiles never mix: a profile
 * interprets its own constructs and passes everything else through as text.
 *
 *  - {@see novel()}: the notation of web-novel sites — four ruby forms and
 *    emphasis dots, nothing else, no escape character.
 *  - {@see plain()}: nothing is markup.
 *
 * Parsing works on one line at a time. No construct may span a line break, so
 * this gives exactly the result of parsing the whole text at once.
 */
final readonly class Notation
{
    /**
     * The novel-site notation, copied character for character from the
     * reference implementation (the novel site's own ruby parser). Order is
     * priority. The last three alternatives are implicit ruby — kanji followed
     * by a kana reading in brackets — which {@see novel()} can switch off.
     *
     * Implicit ruby misfires on a parenthetical written as such
     * (`東京（とうきょう）`), and the kanji class `[一-龠々]` misses some
     * characters (`〆`). Both are deliberate: they are how the reference
     * behaves on screen and in its PDFs, and an EPUB that disagreed with the
     * site's own pages would be the worse bug. Fix them there and here at once.
     */
    private const string NOVEL_EXPLICIT = '
          《《(?<em>[^|｜《》\n]+)》》
        | ｜(?<fb>[^|｜《》\n]+)《(?<fr>[^|｜《》\n]+)》
        | \|(?<hb>[^|《》\n]+)《(?<hr>[^|《》\n]+)》
        | 【(?<kb>[^【（）】\n]+)】（(?<kr>[^【（）】\n]+)）';

    private const string NOVEL_IMPLICIT = '
        | (?<db>[一-龠々]+)（（(?<dr>[ぁ-んァ-ヴー～]+)））
        | (?<ab>[一-龠々]+)\(\((?<ar>[ぁ-んァ-ヴー～]+)\)\)
        | (?<sb>[一-龠々]+)（(?<sr>[ぁ-んァ-ヴー～]+)）';

    /**
     * MejiroPDF's notation — the pattern of its TextTokenizer, character for
     * character. Order is priority: an escape beats everything, a link beats
     * an attribute span, a footnote beats ruby, and `**` beats `*`.
     */
    private const string MEJIRO = '/'
        . '\\\\(?<esc>.)'                                 // \X  escape
        . '|\[(?<linktext>[^\]]+)\]\((?<url>[^)\s]+)\)'   // [text](url)
        . '|\[(?<attrtext>[^\]]+)\]\{(?<attrs>[^}]*)\}'   // [text]{attrs}
        . '|\(\((?<note>(?:[^()]|\([^()]*\))+)\)\)'         // ((footnote))
        . '|《《(?<bouten>[^》]+)》》'                       // 《《bouten》》
        . '|\|(?<rp>[^|《\s]+)《(?<rr>[^》]+)》'            // |親《ルビ》
        . '|\{(?<bp>[^|{}]+)\|(?<br>[^}]+)\}'             // {親|ルビ}
        . '|\*\*(?<bold>.+?)\*\*'                         // **bold**
        . '|~~(?<strike>.+?)~~'                           // ~~strike~~
        . '|==(?<high>.+?)=='                             // ==highlight==
        . '|\^(?<tcy>[^^]+)\^'                            // ^24^ tate-chu-yoko
        . '|\*(?<italic>.+?)\*'                           // *italic*
        . '/u';

    /** Base group => reading group. */
    private const array RUBY_GROUPS = [
        'fb' => 'fr',
        'hb' => 'hr',
        'kb' => 'kr',
        'db' => 'dr',
        'ab' => 'ar',
        'sb' => 'sr',
    ];

    private function __construct(
        private ?string $pattern,
        private bool $mejiro = false,
    ) {
    }

    /**
     * Web-novel notation:
     *
     *  - `《《傍点》》`          emphasis dots
     *  - `｜親《ルビ》` `|親《ルビ》` ruby with an explicit start
     *  - `【親】（ルビ）`         ruby on any base, kanji or not
     *  - `漢字（（かな））` `漢字((かな))` `漢字（かな）` implicit ruby on a
     *    run of kanji (only when `$implicitRuby`)
     *
     * Everything else — `*`, `~`, `^`, `[`, `\` — is text.
     */
    public static function novel(bool $implicitRuby = true): self
    {
        return new self('/' . self::NOVEL_EXPLICIT . ($implicitRuby ? self::NOVEL_IMPLICIT : '') . '/xu');
    }

    /**
     * MejiroPDF's notation, for manuscripts shared with MejiroPDF (technical
     * writing, textbooks): `\X` escape, `[text](url)`, `[text]{attributes}`,
     * `((footnote))`, `《《傍点》》`, `|親《ルビ》`, `{親|ルビ}`, `**bold**`,
     * `~~strike~~`, `==highlight==`, `^縦中横^`, `*italic*`. Constructs nest
     * as they do there (`**[link](url)**`).
     *
     * Like MejiroPDF, a line break ends a paragraph; unlike it, the library
     * reads one line at a time, so no construct spans a line break (in
     * MejiroPDF a few can, and then end up split across two paragraphs).
     *
     * Not for web-novel text: there `漢字((かな))` is ruby, here it is a
     * footnote, and `*` `\` `^` change meaning. That is {@see novel()}.
     */
    public static function mejiro(): self
    {
        return new self(self::MEJIRO, mejiro: true);
    }

    /** Nothing is markup; every character is text. */
    public static function plain(): self
    {
        return new self(null);
    }

    /**
     * Split one line into inline nodes. Adjacent text is never split into two
     * runs, and an empty line yields no nodes.
     *
     * @return list<InlineNode>
     */
    public function parse(string $line): array
    {
        if ($line === '') {
            return [];
        }
        if ($this->mejiro) {
            return self::mejiroNodes($line);
        }
        if ($this->pattern === null || \preg_match_all($this->pattern, $line, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE) === 0) {
            return [new TextRun($line)];
        }

        $nodes = [];
        $cursor = 0;
        foreach ($matches as $match) {
            [$source, $offset] = $match[0];
            if ($offset > $cursor) {
                $nodes[] = new TextRun(\substr($line, $cursor, $offset - $cursor));
            }
            $cursor = $offset + \strlen($source);
            $nodes[] = self::node($match);
        }
        if ($cursor < \strlen($line)) {
            $nodes[] = new TextRun(\substr($line, $cursor));
        }

        return $nodes;
    }

    /**
     * The text a reader without ruby support would see: ruby keeps its base,
     * everything else keeps its text. Used where markup cannot be shown — the
     * table of contents and section headings, which stay on one line.
     */
    public function plainText(string $line): string
    {
        return Nodes::plainText($this->parse($line));
    }

    /**
     * One string in MejiroPDF's notation, recursing into span bodies the way
     * its tokenizer does.
     *
     * @return list<InlineNode>
     */
    private static function mejiroNodes(string $input): array
    {
        if (\preg_match_all(self::MEJIRO, $input, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE) === 0) {
            return [new TextRun($input)];
        }

        $nodes = [];
        $cursor = 0;
        foreach ($matches as $m) {
            [$source, $offset] = $m[0];
            if ($offset > $cursor) {
                $nodes[] = new TextRun(\substr($input, $cursor, $offset - $cursor));
            }
            $cursor = $offset + \strlen($source);
            \array_push($nodes, ...self::mejiroNode($m));
        }
        if ($cursor < \strlen($input)) {
            $nodes[] = new TextRun(\substr($input, $cursor));
        }

        return Nodes::mergeText($nodes);
    }

    /**
     * @param array<int|string, array{0: string, 1: int}> $m
     *
     * @return list<InlineNode>
     */
    private static function mejiroNode(array $m): array
    {
        $has = static fn (string $name): bool => isset($m[$name]) && $m[$name][1] !== -1 && $m[$name][0] !== '';

        if ($has('attrtext')) {
            return self::attributes($m['attrs'][0], self::mejiroNodes($m['attrtext'][0]));
        }

        return [match (true) {
            $has('esc') => new TextRun($m['esc'][0]),
            $has('linktext') => new Link($m['url'][0], self::mejiroNodes($m['linktext'][0]), $m[0][0]),
            $has('note') => new Footnote($m['note'][0], self::mejiroNodes($m['note'][0])),
            $has('bouten') => new Emphasis($m['bouten'][0]),
            $has('rp') => new Ruby($m['rp'][0], $m['rr'][0]),
            $has('bp') => new Ruby($m['bp'][0], $m['br'][0]),
            $has('bold') => new Span(SpanKind::BOLD, self::mejiroNodes($m['bold'][0])),
            $has('strike') => new Span(SpanKind::STRIKETHROUGH, self::mejiroNodes($m['strike'][0])),
            $has('high') => new Span(SpanKind::HIGHLIGHT, self::mejiroNodes($m['high'][0])),
            // Taken verbatim, as in MejiroPDF: the cell is atomic.
            $has('tcy') => new Tcy($m['tcy'][0]),
            $has('italic') => new Span(SpanKind::ITALIC, self::mejiroNodes($m['italic'][0])),
            default => throw new \LogicException('A notation match carried no known group.'),
        }];
    }

    /**
     * `[text]{.bold color=#c00 …}`: one span per word, the later word
     * innermost (it wins, as later words override earlier ones in MejiroPDF).
     * A word MejiroPDF does not know is kept as {@see SpanKind::UNKNOWN}
     * so the writer can say it was ignored.
     *
     * With no words at all (`[x]{}`) the text is simply the text.
     *
     * @param list<InlineNode> $children
     *
     * @return list<InlineNode>
     */
    private static function attributes(string $attrs, array $children): array
    {
        $words = \array_values(\array_filter(\preg_split('/\s+/', \trim($attrs)) ?: [], static fn (string $w): bool => $w !== ''));

        foreach (\array_reverse($words) as $word) {
            $span = match (true) {
                $word === '.bold' => new Span(SpanKind::BOLD, $children),
                $word === '.italic' => new Span(SpanKind::ITALIC, $children),
                $word === '.underline' => new Span(SpanKind::UNDERLINE, $children),
                $word === '.strikethrough' => new Span(SpanKind::STRIKETHROUGH, $children),
                $word === '.bouten' => new Span(SpanKind::BOUTEN, $children),
                $word === '.tcy' => new Span(SpanKind::TCY, $children),
                $word === '.dropcap' => new Span(SpanKind::DROPCAP, $children),
                $word === '.keepnext' => new Span(SpanKind::KEEP_NEXT, $children),
                $word === '.subhead' => new Span(SpanKind::SUBHEAD, $children),
                \str_starts_with($word, 'color=') => new Span(SpanKind::COLOR, $children, \substr($word, 6)),
                \str_starts_with($word, 'bg=') => new Span(SpanKind::BACKGROUND, $children, \substr($word, 3)),
                \str_starts_with($word, 'size=') => new Span(SpanKind::SIZE, $children, \substr($word, 5)),
                default => new Span(SpanKind::UNKNOWN, $children, $word),
            };
            $children = [$span];
        }

        return $children;
    }

    /**
     * `preg_match_all` fills groups that did not take part with an empty string
     * at offset -1, so "matched" is judged by the offset, not by the value.
     *
     * @param array<int|string, array{0: string, 1: int}> $match
     */
    private static function node(array $match): InlineNode
    {
        if (isset($match['em']) && $match['em'][1] !== -1) {
            return new Emphasis($match['em'][0]);
        }
        foreach (self::RUBY_GROUPS as $base => $reading) {
            if (isset($match[$base]) && $match[$base][1] !== -1) {
                return new Ruby($match[$base][0], $match[$reading][0]);
            }
        }

        throw new \LogicException('A notation match carried no known group.');
    }
}
