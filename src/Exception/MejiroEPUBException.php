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
 * Marker interface implemented by every exception MejiroEPUB throws.
 *
 * Consumers can catch all library-originated failures with a single
 * `catch (MejiroEPUBException $e)`. Misuse of the API (calling things in the
 * wrong order) is a programming error and raises `\LogicException` instead.
 */
interface MejiroEPUBException extends \Throwable
{
    /**
     * The language-independent error code (e.g. "ME-SIO-3001").
     */
    public function getErrorCode(): string;

    /**
     * Raw diagnostic context (byte offset, offending value, …).
     *
     * @return array<string, mixed>
     */
    public function getContext(): array;
}
