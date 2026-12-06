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
namespace MejiroEPUB\Exception;

/**
 * Image failures (ME-IMG-*). The format is judged by the file's leading bytes,
 * never by its name, and a file whose leading bytes promise a format its
 * header cannot back up is reported as corrupt rather than guessed at.
 */
final class ImageException extends AbstractEpubException
{
    public static function unsupported(string $path, string $detail): self
    {
        return new self(
            ErrorCode::IMAGE_UNSUPPORTED->message("'{$path}' is not a supported image (JPEG, PNG, GIF, WebP): {$detail}"),
            ErrorCode::IMAGE_UNSUPPORTED,
            context: ['path' => $path],
        );
    }

    public static function corrupt(string $path, string $format): self
    {
        return new self(
            ErrorCode::IMAGE_CORRUPT->message("'{$path}' starts like a {$format} file, but its header cannot be read."),
            ErrorCode::IMAGE_CORRUPT,
            context: ['path' => $path, 'format' => $format],
        );
    }
}
