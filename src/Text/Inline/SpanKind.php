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
 * What a {@see Span} does to the text inside it — one per construct of the
 * MejiroPDF notation, and one per word of its attribute syntax (`[x]{…}`).
 *
 * Parsing keeps every kind, including those EPUB cannot show, so the tree
 * says exactly what the author wrote; what to do with each is the writer's
 * decision (see {@see self::isParagraphLevel()} and the section writer).
 */
enum SpanKind: string
{
    case BOLD = 'bold';
    case ITALIC = 'italic';
    case UNDERLINE = 'underline';
    case STRIKETHROUGH = 'strikethrough';
    case HIGHLIGHT = 'highlight';
    case BOUTEN = 'bouten';
    case TCY = 'tcy';
    /** `color=…`; the value is as written, checked only when written out. */
    case COLOR = 'color';
    /** `bg=…`. */
    case BACKGROUND = 'bg';
    /** `size=…`. A fixed size overrides the reader's own; not carried over. */
    case SIZE = 'size';
    /** `.dropcap`. Not carried over (no reliable reader support). */
    case DROPCAP = 'dropcap';
    /** `.keepnext`: the paragraph is kept with the one after it. */
    case KEEP_NEXT = 'keepnext';
    /** `.subhead`: the paragraph is a subheading (and kept with what follows). */
    case SUBHEAD = 'subhead';
    /** An attribute word MejiroPDF does not know either; the value is the word. */
    case UNKNOWN = 'unknown';

    /** Kinds that describe the whole paragraph rather than the run they wrap. */
    public function isParagraphLevel(): bool
    {
        return $this === self::KEEP_NEXT || $this === self::SUBHEAD;
    }
}
