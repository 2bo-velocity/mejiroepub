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

namespace MejiroEPUB\Archive;

/**
 * What the central directory needs to remember about one entry after its bytes
 * have left memory: a few integers and the name. This is the only per-entry
 * state the archive keeps — it grows with the number of files, never with
 * their size.
 *
 * @internal
 */
final readonly class CentralEntry
{
    public function __construct(
        public string $name,
        public int $method,
        public int $flags,
        public int $crc32,
        public int $compressedSize,
        public int $uncompressedSize,
        public int $localHeaderOffset,
    ) {
    }
}
