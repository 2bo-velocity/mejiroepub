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

namespace MejiroEPUB\Archive;

use MejiroEPUB\Exception\StreamException;

/**
 * An open entry of a {@see StreamingZipWriter}. Every {@see write()} is
 * compressed and pushed to the output immediately; nothing of the entry's body
 * is retained. Only the running CRC-32 and the two byte counts are kept, and
 * they are written after the data (in the data descriptor) when the entry is
 * closed — which is what lets the body be streamed without knowing its size.
 */
final class ZipEntryStream
{
    private \DeflateContext $deflate;

    private \HashContext $crc;

    private int $uncompressed = 0;

    private int $compressed = 0;

    private bool $closed = false;

    /**
     * @param \Closure(string): void $emit        Writes compressed bytes to the archive.
     * @param \Closure(self): void   $onClose     Hands the finished entry back to the archive.
     */
    public function __construct(
        public readonly string $name,
        public readonly int $localHeaderOffset,
        private readonly \Closure $emit,
        private readonly \Closure $onClose,
    ) {
        $deflate = \deflate_init(\ZLIB_ENCODING_RAW, ['level' => 6]);
        if ($deflate === false) {
            throw StreamException::writeFailed($localHeaderOffset);
        }
        $this->deflate = $deflate;
        $this->crc = \hash_init('crc32b');
    }

    /**
     * @throws StreamException ME-SIO-3001 / ME-SIO-3003
     */
    public function write(string $bytes): void
    {
        if ($this->closed) {
            throw new \LogicException("ZIP entry '{$this->name}' is already closed.");
        }
        if ($bytes === '') {
            return;
        }

        \hash_update($this->crc, $bytes);
        $this->uncompressed += \strlen($bytes);
        StreamingZipWriter::assertWithinLimit('entry size', $this->uncompressed);

        $out = \deflate_add($this->deflate, $bytes, \ZLIB_NO_FLUSH);
        if ($out === false) {
            throw StreamException::writeFailed($this->localHeaderOffset);
        }
        $this->emitCompressed($out);
    }

    /**
     * Flush the compressor and hand the entry back to the archive, which writes
     * the data descriptor. Idempotent.
     */
    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $out = \deflate_add($this->deflate, '', \ZLIB_FINISH);
        if ($out === false) {
            throw StreamException::writeFailed($this->localHeaderOffset);
        }
        $this->emitCompressed($out);
        $this->closed = true;

        ($this->onClose)($this);
    }

    public function crc32(): int
    {
        if (!$this->closed) {
            throw new \LogicException("ZIP entry '{$this->name}' is still open.");
        }

        // hash_final() consumes the context, so it may only be read once —
        // which the closed/finished lifecycle guarantees.
        $digest = \unpack('N', \hash_final($this->crc, true));
        if ($digest === false) {
            throw new \LogicException('Could not decode the CRC-32 digest.');
        }

        return (int) $digest[1];
    }

    public function compressedSize(): int
    {
        return $this->compressed;
    }

    public function uncompressedSize(): int
    {
        return $this->uncompressed;
    }

    private function emitCompressed(string $out): void
    {
        if ($out === '') {
            return;
        }
        $this->compressed += \strlen($out);
        StreamingZipWriter::assertWithinLimit('entry size', $this->compressed);
        ($this->emit)($out);
    }
}
