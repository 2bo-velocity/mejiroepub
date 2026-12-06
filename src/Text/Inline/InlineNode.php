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
 * One piece of a paragraph: plain text, or text with a typographic role. A
 * paragraph is a flat list of these — whether it came from parsing notation
 * or from a {@see \MejiroEPUB\Text\Paragraph} built by the caller, it is
 * rendered the same way, and plain text is always escaped on output.
 */
interface InlineNode
{
    /** The text as a reader without ruby support would read it (ruby base only). */
    public function plainText(): string;
}
