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

/**
 * How Latin letters and digits stand in vertical text — CSS
 * `text-orientation`. Same idea as MejiroPDF's `LatinInVertical`, but only
 * the two choices CSS can express everywhere:
 *
 *  - MIXED: Latin runs lie on their side and read top to bottom (the CSS and
 *    reading-system default; suits works with whole English words).
 *  - UPRIGHT: every letter stands upright, one per cell (MejiroPDF's default;
 *    matches a PDF made from the same text).
 *
 * Two-digit numbers become tate-chu-yoko either way ({@see StyleOptions::$autoTcy}).
 */
enum LatinInVertical: string
{
    case MIXED = 'mixed';
    case UPRIGHT = 'upright';
}
