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
 * Stream / IO failures (ME-SIO-*): an unusable resource, a failed write, or an
 * archive that would exceed what a non-ZIP64 container can describe.
 */
final class StreamException extends AbstractEpubException
{
    public static function invalidResource(): self
    {
        return new self(
            ErrorCode::STREAM_WRITE_FAILED->message('Invalid stream resource provided.'),
            ErrorCode::STREAM_WRITE_FAILED,
        );
    }

    public static function writeFailed(int $offset): self
    {
        return new self(
            ErrorCode::STREAM_WRITE_FAILED->message('Failed to write bytes to the output stream.'),
            ErrorCode::STREAM_WRITE_FAILED,
            context: ['offset' => $offset],
        );
    }

    /**
     * An input file (an image) could not be opened or read, or changed while
     * it was being copied into the archive.
     */
    public static function readFailed(string $path, string $reason): self
    {
        return new self(
            ErrorCode::INPUT_READ_FAILED->message("Cannot read '{$path}': {$reason}"),
            ErrorCode::INPUT_READ_FAILED,
            context: ['path' => $path, 'reason' => $reason],
        );
    }

    /**
     * The archive outgrew the classic ZIP format (65,535 entries or 4 GiB).
     * ZIP64 is deliberately not implemented: no real EPUB gets near this, and
     * writing a silently corrupt archive would be worse than stopping.
     */
    public static function archiveLimitExceeded(string $what, int $value, int $limit): self
    {
        return new self(
            ErrorCode::ARCHIVE_LIMIT_EXCEEDED->message(
                "The archive's {$what} ({$value}) exceeds the ZIP limit of {$limit}; ZIP64 is not supported."
            ),
            ErrorCode::ARCHIVE_LIMIT_EXCEEDED,
            context: ['what' => $what, 'value' => $value, 'limit' => $limit],
        );
    }
}
