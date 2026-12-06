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

namespace MejiroEPUB\Text\Inline;

/**
 * `((note))`: a reference mark where it stands, and the note itself at the
 * end of the section. {@see $source} is the note as written; {@see $body}
 * is that text parsed (a note may hold markup, as in MejiroPDF, but never
 * another note).
 *
 * In running text a footnote reads as nothing — its mark is a number the
 * document assigns — so a heading or the table of contents simply drops it.
 */
final readonly class Footnote implements InlineNode
{
    /**
     * @param list<InlineNode> $body
     */
    public function __construct(
        public string $source,
        public array $body,
    ) {
    }

    public function plainText(): string
    {
        return '';
    }
}
