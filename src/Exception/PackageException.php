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
 * Failures assembling the publication itself (ME-PKG-*).
 */
final class PackageException extends AbstractEpubException
{
    /**
     * An EPUB's table of contents must list at least one entry, so a book
     * without a single section cannot be written as a valid publication.
     */
    public static function noSections(): self
    {
        return new self(
            ErrorCode::NO_SECTIONS->message('A publication needs at least one section before it can be finalized.'),
            ErrorCode::NO_SECTIONS,
        );
    }

    public static function alreadyFinalized(string $operation): self
    {
        return new self(
            ErrorCode::ALREADY_FINALIZED->message("Cannot {$operation}: the publication has already been finalized."),
            ErrorCode::ALREADY_FINALIZED,
            context: ['operation' => $operation],
        );
    }
}
