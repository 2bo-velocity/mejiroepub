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

namespace MejiroEPUB;

/**
 * The library's own version, following Semantic Versioning 2.0.0.
 *
 * While the major version is 0 the public API may still change in a minor
 * release; such changes are called out in the release notes. The string is
 * recorded in every generated content document (see {@see generator()}), so an
 * EPUB alone reveals which build made it.
 */
final class Version
{
    /** The current release, SemVer `MAJOR.MINOR.PATCH`. */
    public const string VERSION = '0.1.0';

    public const int MAJOR = 0;
    public const int MINOR = 1;
    public const int PATCH = 0;

    private function __construct()
    {
    }

    /** The version string, e.g. `"0.1.0"` — for logging and `>=` checks. */
    public static function version(): string
    {
        return self::VERSION;
    }

    /**
     * The generator string recorded in generated EPUBs, e.g. `"MejiroEPUB 0.1.0"`.
     */
    public static function generator(): string
    {
        return 'MejiroEPUB ' . self::VERSION;
    }
}
