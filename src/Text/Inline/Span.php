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
 * A run of inline nodes under one style: `**…**`, `[…]{.bold color=#c00}`
 * and the like. Attributes nest — `[x]{.bold .underline}` is a bold span
 * holding an underline span — with the later word innermost, so it wins
 * where two words disagree, as in MejiroPDF.
 */
final readonly class Span implements InlineNode
{
    /**
     * @param list<InlineNode> $children
     */
    public function __construct(
        public SpanKind $kind,
        public array $children,
        public ?string $value = null,
    ) {
    }

    public function plainText(): string
    {
        return Nodes::plainText($this->children);
    }
}
