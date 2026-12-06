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

namespace MejiroEPUB\Xhtml;

use MejiroEPUB\Archive\ZipEntryStream;
use MejiroEPUB\Image\Image;
use MejiroEPUB\Package\PackageDocuments;
use MejiroEPUB\Text\FootnoteStyle;
use MejiroEPUB\Text\Inline\Emphasis;
use MejiroEPUB\Text\Inline\Footnote;
use MejiroEPUB\Text\Inline\InlineNode;
use MejiroEPUB\Text\Inline\Link;
use MejiroEPUB\Text\Inline\Ruby;
use MejiroEPUB\Text\Inline\Span;
use MejiroEPUB\Text\Inline\SpanKind;
use MejiroEPUB\Text\Inline\Tcy;
use MejiroEPUB\Text\Inline\TextRun;
use MejiroEPUB\Text\Lines;
use MejiroEPUB\Text\Notation;
use MejiroEPUB\Text\Paragraph;

/**
 * Writes one section as one XHTML content document, straight into its ZIP
 * entry. The XMLWriter buffer is flushed into the (compressing) entry after
 * every paragraph, so at no point does the whole section exist in memory as
 * markup — only the current paragraph does.
 *
 * One line of the body is one paragraph; an empty line is kept as an empty
 * paragraph holding a `<br/>`, which reading systems do not collapse the way
 * they collapse an empty `<p/>` (blank lines carry meaning in fiction).
 *
 * Text is repaired ({@see XmlText}) before notation is parsed, so a removed
 * character can never shift where a construct starts.
 *
 * Footnotes are the one thing held past their paragraph: a reference is
 * written where it stands and the note waits for the end of the section
 * (EPUB places notes in the same document as their reference). What is held
 * is the section's notes, never its text.
 *
 * Notation the format cannot carry — a fixed `size=`, a drop cap, a colour
 * that is not a hex colour, a link to anything but http, https or mailto —
 * is reported, not guessed at: the text inside still appears, and a link
 * that may not be one is shown exactly as typed.
 *
 * @internal
 */
final class SectionWriter
{
    /** Exactly two half-width digits, not part of a longer run. */
    private const string AUTO_TCY = '/(?<![0-9])([0-9]{2})(?![0-9])/';

    /** Schemes a link may use; anything else (javascript:, file:, relative) stays text. */
    private const string LINK_SCHEME = '/\A(?:https?|mailto):/i';

    /** `#rgb` or `#rrggbb` — anything else in a style attribute is refused. */
    private const string HEX_COLOR = '/\A#(?:[0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})\z/';

    private bool $inTcy = false;

    private bool $inLink = false;

    private bool $inNote = false;

    /** @var list<array{int, list<InlineNode>}> Notes of this section, written at its end. */
    private array $notes = [];

    /** @var list<int> References met inside a link, written once it closes (links do not nest). */
    private array $deferred = [];

    /** @var array<string, string> Problem key => message, once each. */
    private array $issues = [];

    private int $paragraphs = 0;

    private int $removed = 0;

    private int $replaced = 0;

    private ?int $firstLine = null;

    /**
     * @param \Closure(Image): void $acceptImage Throws if the image is not the document's own.
     */
    private function __construct(
        private readonly \XMLWriter $w,
        private readonly bool $autoTcy,
        private readonly \Closure $acceptImage,
        private readonly FootnoteStyle $footnotes,
        private int $noteNumber,
    ) {
    }

    /**
     * @param string|iterable<mixed> $body
     * @param bool $autoTcy Set two-digit runs as tate-chu-yoko (vertical text only).
     * @param \Closure(Image): void $acceptImage Throws if the image is not the document's own.
     * @param int $notesBefore Number of the last footnote before this section (0 to start at 1).
     *
     * @return array{paragraphs: int, removed: int, replaced: int, firstLine: ?int, notes: int, issues: array<string, string>}
     *         Repair statistics for the caller's single per-section warning, the
     *         number of footnotes written, and notation that could not be carried
     *         (key => message; the caller reports each key once).
     */
    public static function write(
        ZipEntryStream $entry,
        string $title,
        string $language,
        string|iterable $body,
        Notation $notation,
        bool $autoTcy,
        \Closure $acceptImage,
        FootnoteStyle $footnotes = new FootnoteStyle(),
        int $notesBefore = 0,
    ): array {
        $w = PackageDocuments::xhtmlHead($title, $language);
        $self = new self($w, $autoTcy, $acceptImage, $footnotes, $notesBefore);

        $w->startElement('body');
        $w->writeAttribute('epub:type', 'bodymatter');
        $w->startElement('section');
        $w->writeAttribute('epub:type', 'chapter');
        $w->writeRaw("\n");
        $w->startElement('h2');
        $w->text($title);
        $w->endElement();
        $w->writeRaw("\n");
        $entry->write((string) $w->flush());

        foreach (Lines::of($body) as $item) {
            if ($item instanceof Image) {
                $self->image($item);
                $entry->write((string) $w->flush());
                continue;
            }
            $self->paragraphs++;
            $nodes = $item instanceof Paragraph
                ? \array_map($self->clean(...), $item->nodes())
                : $notation->parse($self->repair($item));
            $self->paragraph($nodes);
            $entry->write((string) $w->flush());
        }

        foreach ($self->notes as [$number, $body]) {
            $self->note($number, $body);
            $entry->write((string) $w->flush());
        }

        $w->endElement();   // section
        $w->endElement();   // body
        $w->endElement();   // html
        $w->endDocument();
        $entry->write((string) $w->flush());

        return [
            'paragraphs' => $self->paragraphs,
            'removed' => $self->removed,
            'replaced' => $self->replaced,
            'firstLine' => $self->firstLine,
            'notes' => \count($self->notes),
            'issues' => $self->issues,
        ];
    }

    /**
     * @param list<InlineNode> $nodes
     */
    private function paragraph(array $nodes): void
    {
        // `.subhead` / `.keepnext` describe the paragraph, wherever in it they
        // are written — as in MejiroPDF, where any run carrying them marks it.
        $levels = self::paragraphLevels($nodes);

        $w = $this->w;
        $w->startElement(isset($levels[SpanKind::SUBHEAD->value]) ? 'h3' : 'p');
        if ($nodes === []) {
            $w->writeAttribute('class', 'blank');
            $w->startElement('br');
            $w->endElement();
        } elseif (isset($levels[SpanKind::KEEP_NEXT->value]) && !isset($levels[SpanKind::SUBHEAD->value])) {
            $w->writeAttribute('class', 'keepnext');
        }
        $this->inlines($nodes);
        $w->endElement();
        $w->writeRaw("\n");
    }

    /**
     * @param list<InlineNode> $nodes
     */
    private function inlines(array $nodes): void
    {
        foreach ($nodes as $node) {
            match (true) {
                $node instanceof TextRun => $this->text($node->text),
                $node instanceof Ruby => $this->ruby($node),
                $node instanceof Emphasis => $this->span('em', 'boten', $node->text),
                $node instanceof Tcy => $this->span('span', 'tcy', $node->text),
                $node instanceof Span => $this->styled($node),
                $node instanceof Link => $this->link($node),
                $node instanceof Footnote => $this->reference($node),
                default => throw new \LogicException('Unknown inline node ' . $node::class),
            };
        }
    }

    /**
     * The element a style becomes. Bold and italics are `<strong>` and `<em>`
     * (they carry stress, not just looks); the rest are their HTML elements, or
     * a span with a checked inline style for colours.
     */
    private function styled(Span $span): void
    {
        [$element, $attributes] = match ($span->kind) {
            SpanKind::BOLD => ['strong', []],
            SpanKind::ITALIC => ['em', []],
            SpanKind::UNDERLINE => ['u', []],
            SpanKind::STRIKETHROUGH => ['s', []],
            SpanKind::HIGHLIGHT => ['mark', []],
            SpanKind::BOUTEN => ['em', ['class' => 'boten']],
            SpanKind::TCY => ['span', ['class' => 'tcy']],
            SpanKind::COLOR => $this->color('color', (string) $span->value),
            SpanKind::BACKGROUND => $this->color('background-color', (string) $span->value),
            SpanKind::SIZE => $this->unsupported('size', "Ignored the attribute 'size={$span->value}': a fixed size would override the reader's own text size."),
            SpanKind::DROPCAP => $this->unsupported('dropcap', "Ignored the attribute '.dropcap': reading systems do not lay out drop caps reliably."),
            SpanKind::UNKNOWN => $this->unsupported("unknown:{$span->value}", "Ignored the attribute '{$span->value}': it is not part of the notation."),
            SpanKind::KEEP_NEXT, SpanKind::SUBHEAD => [null, []],
        };

        if ($element === null) {
            $this->inlines($span->children);

            return;
        }

        $w = $this->w;
        $w->startElement($element);
        foreach ($attributes as $name => $value) {
            $w->writeAttribute($name, $value);
        }
        $wasTcy = $this->inTcy;
        $this->inTcy = $wasTcy || $span->kind === SpanKind::TCY;
        $this->inlines($span->children);
        $this->inTcy = $wasTcy;
        $w->endElement();
    }

    /**
     * @return array{?string, array<string, string>}
     */
    private function color(string $property, string $value): array
    {
        if (\preg_match(self::HEX_COLOR, $value) !== 1) {
            return $this->unsupported("color:{$value}", "Ignored the colour '{$value}': only #rgb and #rrggbb are written into a style.");
        }

        return ['span', ['style' => "{$property}: {$value}"]];
    }

    /**
     * @return array{null, array<string, string>}
     */
    private function unsupported(string $key, string $message): array
    {
        $this->issues[$key] ??= $message;

        return [null, []];
    }

    /**
     * A link the book can follow, or — for any other scheme, including a
     * relative address that would point nowhere inside the EPUB — the markup
     * as the author typed it, so nothing is silently lost.
     */
    private function link(Link $link): void
    {
        if ($this->inLink) {
            $this->inlines($link->children);

            return;
        }
        if (\preg_match(self::LINK_SCHEME, $link->url) !== 1) {
            $this->issues["link:{$link->url}"] ??= "Wrote the link to '{$link->url}' as text: only http, https and mailto addresses become links.";
            $this->text($link->source);

            return;
        }

        $w = $this->w;
        $w->startElement('a');
        $w->writeAttribute('href', $link->url);
        $this->inLink = true;
        $this->inlines($link->children);
        $this->inLink = false;
        $w->endElement();

        // A note inside link text cannot put its anchor inside this one.
        foreach ($this->deferred as $number) {
            $this->referenceMark($number);
        }
        $this->deferred = [];
    }

    private function reference(Footnote $note): void
    {
        if ($this->inNote) {
            // Notes do not nest; the notation cannot produce this, but say it as written.
            $this->text("(({$note->source}))");

            return;
        }

        $number = ++$this->noteNumber;
        $this->notes[] = [$number, $note->body];
        if ($this->inLink) {
            $this->deferred[] = $number;
        } else {
            $this->referenceMark($number);
        }
    }

    private function referenceMark(int $number): void
    {
        $w = $this->w;
        $w->startElement('a');
        $w->writeAttribute('class', 'noteref');
        $w->writeAttribute('epub:type', 'noteref');
        $w->writeAttribute('role', 'doc-noteref');
        $w->writeAttribute('href', "#fn-{$number}");
        $w->writeAttribute('id', "fnref-{$number}");
        $w->text($this->footnotes->label($number));
        $w->endElement();
    }

    /**
     * One note at the end of the section, opening with its number as a link
     * back to the reference.
     *
     * @param list<InlineNode> $body
     */
    private function note(int $number, array $body): void
    {
        $w = $this->w;
        $w->startElement('aside');
        $w->writeAttribute('class', 'footnote');
        $w->writeAttribute('epub:type', 'footnote');
        $w->writeAttribute('role', 'doc-footnote');
        $w->writeAttribute('id', "fn-{$number}");
        $w->startElement('p');
        $w->startElement('a');
        $w->writeAttribute('class', 'backlink');
        $w->writeAttribute('role', 'doc-backlink');
        $w->writeAttribute('href', "#fnref-{$number}");
        $w->text($this->footnotes->label($number));
        $w->endElement();
        $w->text(' ');
        $this->inNote = true;
        $this->inlines($body);
        $this->inNote = false;
        $w->endElement();   // p
        $w->endElement();   // aside
        $w->writeRaw("\n");
    }

    /**
     * Paragraph-level kinds anywhere in the paragraph (not inside its notes).
     *
     * @param list<InlineNode> $nodes
     *
     * @return array<string, true>
     */
    private static function paragraphLevels(array $nodes): array
    {
        $found = [];
        foreach ($nodes as $node) {
            if ($node instanceof Span) {
                if ($node->kind->isParagraphLevel()) {
                    $found[$node->kind->value] = true;
                }
                $found += self::paragraphLevels($node->children);
            } elseif ($node instanceof Link) {
                $found += self::paragraphLevels($node->children);
            }
        }

        return $found;
    }

    /**
     * An illustration is a block between paragraphs, not part of one: a
     * reader keeps it whole and the text flows around it as separate lines.
     */
    private function image(Image $image): void
    {
        ($this->acceptImage)($image);

        $w = $this->w;
        $w->startElement('div');
        $w->writeAttribute('class', 'illust');
        $w->startElement('img');
        $w->writeAttribute('src', '../' . $image->href);
        $w->writeAttribute('alt', $image->alt);
        $w->endElement();
        $w->endElement();
        $w->writeRaw("\n");
    }

    private function text(string $text): void
    {
        if (!$this->autoTcy || $this->inTcy || \preg_match(self::AUTO_TCY, $text) !== 1) {
            $this->w->text($text);

            return;
        }

        // With a capturing delimiter, odd indices are the digit pairs.
        $parts = (array) \preg_split(self::AUTO_TCY, $text, -1, \PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            $part = (string) $part;
            if ($i % 2 === 1) {
                $this->span('span', 'tcy', $part);
            } elseif ($part !== '') {
                $this->w->text($part);
            }
        }
    }

    /**
     * `<rp>` keeps the reading legible — `親（るび）` — where ruby is not
     * supported or styles are off. Same markup the novel site uses on screen.
     */
    private function ruby(Ruby $ruby): void
    {
        $w = $this->w;
        $w->startElement('ruby');
        $w->text($ruby->base);
        $w->writeElement('rp', '（');
        $w->writeElement('rt', $ruby->reading);
        $w->writeElement('rp', '）');
        $w->endElement();
    }

    /**
     * Emphasis is `<em>`, not a bare span: where CSS does not apply (speech,
     * reader modes) the stress still comes through. The dots themselves, and
     * the cancelled italics, come from the stylesheet.
     */
    private function span(string $element, string $class, string $text): void
    {
        $this->w->startElement($element);
        $this->w->writeAttribute('class', $class);
        $this->w->text($text);
        $this->w->endElement();
    }

    private function repair(string $text): string
    {
        $clean = XmlText::sanitize($text);
        if (($clean['removed'] > 0 || $clean['replaced'] > 0) && $this->firstLine === null) {
            $this->firstLine = $this->paragraphs;
        }
        $this->removed += $clean['removed'];
        $this->replaced += $clean['replaced'];

        return $clean['text'];
    }

    private function clean(InlineNode $node): InlineNode
    {
        return match (true) {
            $node instanceof TextRun => new TextRun($this->repair($node->text)),
            $node instanceof Ruby => new Ruby($this->repair($node->base), $this->repair($node->reading)),
            $node instanceof Emphasis => new Emphasis($this->repair($node->text)),
            $node instanceof Tcy => new Tcy($this->repair($node->text)),
            $node instanceof Footnote => new Footnote($this->repair($node->source), \array_map($this->clean(...), $node->body)),
            $node instanceof Span => new Span($node->kind, \array_map($this->clean(...), $node->children), $node->value === null ? null : $this->repair($node->value)),
            $node instanceof Link => new Link($this->repair($node->url), \array_map($this->clean(...), $node->children), $this->repair($node->source)),
            default => throw new \LogicException('Unknown inline node ' . $node::class),
        };
    }
}
