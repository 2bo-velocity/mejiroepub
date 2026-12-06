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

namespace MejiroEPUB\Stream;

use MejiroEPUB\Exception\StreamException;

/**
 * Writes bytes straight to an underlying PHP stream while tracking the exact
 * cumulative byte offset — the number a ZIP central directory records for
 * every entry, exactly as a PDF cross-reference table does for every object.
 * No layout logic lives here; it only writes and counts. Any failure is
 * Fail-Fast (ME-SIO-3001).
 */
final class SafeStreamWriter
{
    /** @var resource */
    private $stream;

    private int $offset = 0;

    private bool $closed = false;

    /**
     * @param mixed $stream A valid, writable PHP stream (php://temp, php://output, a file).
     *
     * @throws StreamException ME-SIO-3001 when $stream is not a stream resource.
     */
    public function __construct(mixed $stream)
    {
        if (!\is_resource($stream) || \get_resource_type($stream) !== 'stream') {
            throw StreamException::invalidResource();
        }

        $this->stream = $stream;
    }

    /**
     * @throws StreamException ME-SIO-3001
     */
    public function write(string $bytes): int
    {
        if ($bytes === '') {
            return 0;
        }

        if ($this->closed) {
            throw StreamException::writeFailed($this->offset);
        }

        $total = \strlen($bytes);
        $remaining = $total;

        // fwrite may perform a partial write; loop until everything is out.
        while ($remaining > 0) {
            $chunk = $remaining === $total ? $bytes : \substr($bytes, $total - $remaining);
            $written = @\fwrite($this->stream, $chunk);

            if ($written === false || $written === 0) {
                throw StreamException::writeFailed($this->offset);
            }

            $remaining -= $written;
            $this->offset += $written;
        }

        return $total;
    }

    public function getOffset(): int
    {
        return $this->offset;
    }

    /**
     * @return resource
     */
    public function stream()
    {
        return $this->stream;
    }
}
