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

/**
 * Footnotes: written `((…))` in the MejiroPDF notation (or added with
 * {@see Paragraph::footnote()}), shown as a numbered reference where they
 * stand and collected at the end of their section.
 *
 * The markup is EPUB 3's own (`epub:type="noteref"` / `"footnote"` with the
 * matching DPUB-ARIA roles), which Apple Books and Kobo open as a pop-up and
 * other readers show at the end of the chapter with a link back.
 *
 * Same name as MejiroPDF's class, same idea; what is left to choose differs.
 * A PDF has a page whose foot must be laid out; a reflowable book does not,
 * so only the numbering is a choice here.
 */
final readonly class FootnoteStyle
{
    /**
     * @param FootnoteNumbering $numbering Continuous by default, so a
     *        manuscript gives the same note numbers in MejiroPDF and here.
     */
    public function __construct(
        public FootnoteNumbering $numbering = FootnoteNumbering::CONTINUOUS,
    ) {
    }

    /** How a note is labelled, both at the reference and at the note. */
    public function label(int $number): string
    {
        return (string) $number;
    }
}
