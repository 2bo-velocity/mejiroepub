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
 * The raster formats EPUB 3 lists as core media types. SVG is a core type too
 * but is refused for now: it can carry script and external references, and
 * passing it safely means inspecting it, which this library does not do yet.
 */
enum ImageType: string
{
    case JPEG = 'image/jpeg';
    case PNG = 'image/png';
    case GIF = 'image/gif';
    case WEBP = 'image/webp';

    public function extension(): string
    {
        return match ($this) {
            self::JPEG => 'jpg',
            self::PNG => 'png',
            self::GIF => 'gif',
            self::WEBP => 'webp',
        };
    }

    /** By leading bytes only; the file name is never consulted. */
    public static function sniff(string $head): ?self
    {
        return match (true) {
            \str_starts_with($head, "\xFF\xD8\xFF") => self::JPEG,
            \str_starts_with($head, "\x89PNG\r\n\x1A\n") => self::PNG,
            \str_starts_with($head, 'GIF87a'), \str_starts_with($head, 'GIF89a') => self::GIF,
            \str_starts_with($head, 'RIFF') && \substr($head, 8, 4) === 'WEBP' => self::WEBP,
            default => null,
        };
    }

    /** The matching IMAGETYPE_* constant, to cross-check getimagesize(). */
    public function imageTypeConstant(): int
    {
        return match ($this) {
            self::JPEG => \IMAGETYPE_JPEG,
            self::PNG => \IMAGETYPE_PNG,
            self::GIF => \IMAGETYPE_GIF,
            self::WEBP => \IMAGETYPE_WEBP,
        };
    }
}
