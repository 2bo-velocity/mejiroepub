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
 * `[text](url)`. The URL is kept as written; whether it may become a link
 * (http, https, mailto) is decided when the section is written, and a link
 * that may not is shown as {@see $source}, the markup the author typed.
 */
final readonly class Link implements InlineNode
{
    /**
     * @param list<InlineNode> $children
     */
    public function __construct(
        public string $url,
        public array $children,
        public string $source,
    ) {
    }

    public function plainText(): string
    {
        return Nodes::plainText($this->children);
    }
}
