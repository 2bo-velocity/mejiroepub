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

/** How footnotes are counted. */
enum FootnoteNumbering: string
{
    /** 1, 2, 3 … through the whole book — what MejiroPDF does. */
    case CONTINUOUS = 'continuous';

    /** From 1 again in every section. */
    case PER_SECTION = 'per-section';
}
