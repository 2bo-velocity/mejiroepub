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
namespace MejiroEPUB\Style;

use MejiroEPUB\Exception\ValidationException;

/**
 * Presentation choices that become CSS or markup. Everything here defaults to
 * "leave it to the reading system": a reader's users pick their own font,
 * size and spacing, and the stylesheet must not take that away from them.
 *
 * `autoTcy` means what it means in MejiroPDF: in vertical text, a run of
 * exactly two half-width digits is set as tate-chu-yoko. One digit or three
 * and more are left as they are — a single digit sits fine in a vertical line,
 * and squeezing three into one cell becomes unreadable.
 */
final readonly class StyleOptions
{
    /**
     * @param bool $autoTcy Two-digit runs become tate-chu-yoko (vertical only).
     * @param LatinInVertical $latinInVertical How Latin text stands in vertical lines.
     * @param float|null $lineHeight Paragraph line height as a multiple of the font
     *        size (1.0–3.0), or null to keep the reading system's own.
     *
     * @throws ValidationException ME-VAL-1001 when lineHeight is out of range.
     */
    public function __construct(
        public bool $autoTcy = true,
        public LatinInVertical $latinInVertical = LatinInVertical::MIXED,
        public ?float $lineHeight = null,
    ) {
        if ($lineHeight !== null && (!\is_finite($lineHeight) || $lineHeight < 1.0 || $lineHeight > 3.0)) {
            throw ValidationException::invalidArgument('lineHeight', 'must be between 1.0 and 3.0, or null', $lineHeight);
        }
    }
}
