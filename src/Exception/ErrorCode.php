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
 * Canonical, language-independent error codes.
 *
 * Format: ME-[COMPONENT]-[####]. The code is the contract: it is stable across
 * releases and across languages, so callers may switch on it while the message
 * text stays free to change. Every case has at least one place that throws it;
 * a code is added together with the code path that raises it, never ahead.
 *
 * Component slugs:
 *  - VAL  : validation (arguments, document metadata)
 *  - SIO  : stream / IO (output writes, input reads, archive limits)
 *  - IMG  : images (format, integrity)
 *  - PKG  : package (OCF / OPF / navigation document assembly)
 */
enum ErrorCode: string
{
    // Validation (VAL)
    case INVALID_ARGUMENT = 'ME-VAL-1001';

    // Stream / IO (SIO)
    case STREAM_WRITE_FAILED = 'ME-SIO-3001';
    case INPUT_READ_FAILED = 'ME-SIO-3002';
    case ARCHIVE_LIMIT_EXCEEDED = 'ME-SIO-3003';

    // Images (IMG)
    case IMAGE_UNSUPPORTED = 'ME-IMG-5001';
    case IMAGE_CORRUPT = 'ME-IMG-5002';

    // Package (PKG)
    case NO_SECTIONS = 'ME-PKG-7001';
    case ALREADY_FINALIZED = 'ME-PKG-7002';

    /**
     * Prefix a human-readable detail with the code and case name, e.g.
     * `[ME-SIO-3001] STREAM_WRITE_FAILED Failed to write bytes.`
     */
    public function message(string $detail = ''): string
    {
        $detail = $detail === '' ? '' : ' ' . $detail;

        return \sprintf('[%s] %s%s', $this->value, $this->name, $detail);
    }
}
