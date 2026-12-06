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

namespace MejiroEPUB\Package;

/**
 * One resource of the publication, as the package document lists it. `href` is
 * relative to the package document (`EPUB/`). `title` is carried for content
 * documents so the navigation document can be built at the end without
 * re-reading anything — it is the only text kept once a section is written.
 *
 * @internal
 */
final readonly class ManifestItem
{
    public function __construct(
        public string $id,
        public string $href,
        public string $mediaType,
        public ?string $properties = null,
        public ?string $title = null,
    ) {
    }
}
