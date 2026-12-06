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

use MejiroEPUB\Exception\ValidationException;
use MejiroEPUB\Text\Inline\Emphasis;
use MejiroEPUB\Text\Inline\Footnote;
use MejiroEPUB\Text\Inline\InlineNode;
use MejiroEPUB\Text\Inline\Ruby;
use MejiroEPUB\Text\Inline\Tcy;
use MejiroEPUB\Text\Inline\TextRun;

/**
 * A paragraph built from parts instead of parsed from notation.
 *
 * For a host that already has its own parser: rather than turning its result
 * back into notation for the library to parse again — a round trip in which
 * one missed escape corrupts the text — it hands over the parts. Text given
 * here is never interpreted as notation, whatever {@see Notation} the document
 * uses. Immutable: every call returns a new paragraph.
 *
 *     Paragraph::of()->text('西暦')->tcy('20')->text('世紀の')->ruby('東京', 'とうきょう')
 */
final class Paragraph
{
    /**
     * @param list<InlineNode> $nodes
     */
    private function __construct(
        private readonly array $nodes,
    ) {
    }

    public static function of(): self
    {
        return new self([]);
    }

    /** An empty line, kept as a visible blank paragraph. */
    public static function blank(): self
    {
        return new self([]);
    }

    public function text(string $text): self
    {
        return $text === '' ? $this : $this->with(new TextRun($text));
    }

    /**
     * @throws ValidationException ME-VAL-1001 when base or reading is empty.
     */
    public function ruby(string $base, string $reading): self
    {
        if ($base === '' || $reading === '') {
            throw ValidationException::invalidArgument('ruby', 'base and reading must both be non-empty', [$base, $reading]);
        }

        return $this->with(new Ruby($base, $reading));
    }

    public function emphasis(string $text): self
    {
        return $text === '' ? $this : $this->with(new Emphasis($text));
    }

    public function tcy(string $text): self
    {
        return $text === '' ? $this : $this->with(new Tcy($text));
    }

    /**
     * A footnote: a numbered reference here, the note at the end of the
     * section. Works whatever notation the document reads strings with — the
     * builder is how a novel (whose `((…))` is ruby) gets notes at all. The
     * note is plain text.
     */
    public function footnote(string $note): self
    {
        if ($note === '') {
            throw ValidationException::invalidArgument('footnote', 'the note must not be empty');
        }

        return $this->with(new Footnote($note, [new TextRun($note)]));
    }

    /**
     * @return list<InlineNode>
     */
    public function nodes(): array
    {
        return $this->nodes;
    }

    private function with(InlineNode $node): self
    {
        return new self([...$this->nodes, $node]);
    }
}
