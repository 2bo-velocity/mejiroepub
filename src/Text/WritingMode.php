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
 * The direction lines run in. Same cases and values as MejiroPDF's
 * `WritingMode`; here the value is the CSS `writing-mode` it becomes. The
 * library default is horizontal, as in MejiroPDF; a novel opts in to vertical.
 */
enum WritingMode: string
{
    case HORIZONTAL_TB = 'horizontal-tb';

    case VERTICAL_RL = 'vertical-rl';

    public function isVertical(): bool
    {
        return $this === self::VERTICAL_RL;
    }
}
