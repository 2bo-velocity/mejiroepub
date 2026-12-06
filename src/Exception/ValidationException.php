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
 * Invalid arguments and document metadata (ME-VAL-*), rejected at the point
 * they enter the library rather than surfacing later as an invalid EPUB.
 */
final class ValidationException extends AbstractEpubException
{
    public static function invalidArgument(string $name, string $reason, mixed $value = null): self
    {
        return new self(
            ErrorCode::INVALID_ARGUMENT->message("Invalid {$name}: {$reason}"),
            ErrorCode::INVALID_ARGUMENT,
            context: ['argument' => $name, 'value' => $value],
        );
    }
}
