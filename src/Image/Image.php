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
namespace MejiroEPUB\Image;

/**
 * An image that has been written into the publication, as returned by
 * {@see \MejiroEPUB\Document::image()}. Yield it from a section body to place
 * it there as a block of its own:
 *
 *     $map = $book->image('/path/to/map.png', alt: '王都の地図');
 *     $book->section('第三話', ['　地図を広げた。', $map, '　ここが王都だ。']);
 *
 * Only the Document that created it accepts it; one Image may be placed any
 * number of times and is stored once.
 */
final readonly class Image
{
    /**
     * @internal Created by Document only.
     */
    public function __construct(
        public string $id,
        /** Path inside the EPUB/ directory, e.g. "images/img-0001.png". */
        public string $href,
        public ImageType $type,
        public int $width,
        public int $height,
        public string $alt,
    ) {
    }
}
