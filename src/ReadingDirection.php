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

namespace MejiroEPUB;

/**
 * The order in which a reading system turns pages — the spine's
 * `page-progression-direction`. Same cases as MejiroPDF's `ReadingDirection`
 * and the same default: AUTO follows the writing mode, so a vertical book reads
 * right to left without being told twice.
 */
enum ReadingDirection
{
    case AUTO;

    case LEFT_TO_RIGHT;

    case RIGHT_TO_LEFT;

    /**
     * @return 'ltr'|'rtl'
     */
    public function resolve(bool $documentIsVertical): string
    {
        return match ($this) {
            self::LEFT_TO_RIGHT => 'ltr',
            self::RIGHT_TO_LEFT => 'rtl',
            self::AUTO => $documentIsVertical ? 'rtl' : 'ltr',
        };
    }
}
