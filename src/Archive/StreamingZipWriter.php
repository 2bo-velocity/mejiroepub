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
use MejiroEPUB\Stream\SafeStreamWriter;

/**
 * A forward-only ZIP writer whose memory use does not grow with the archive.
 *
 * ZIP has the same shape as PDF: each entry is a local header followed by its
 * data, written once and forgotten; the writer records only each entry's byte
 * offset; and an index — the central directory, ZIP's cross-reference table —
 * goes at the very end. So entries can be streamed out as they are produced
 * and nothing but a few integers per entry stays behind.
 *
 * Two kinds of entry:
 *  - {@see addStored()} for content known up front (the EPUB `mimetype`): stored
 *    uncompressed, with its CRC and sizes in the local header and no data
 *    descriptor — exactly what the EPUB container format demands of `mimetype`.
 *  - {@see open()} for everything else: deflated as it is written, with the CRC
 *    and sizes in a data descriptor after the data (general-purpose flag bit 3),
 *    so the body never has to be held to learn its size.
 *
 * Deliberately not implemented: ZIP64 (an EPUB nowhere near 4 GiB or 65,535
 * files), encryption, comments and extra fields. Exceeding a classic-ZIP limit
 * throws ME-SIO-3003 rather than writing an archive no reader could open.
 */
final class StreamingZipWriter
{
    public const int METHOD_STORED = 0;
    public const int METHOD_DEFLATED = 8;

    /** General-purpose bit 3: CRC and sizes follow the data. */
    public const int FLAG_DATA_DESCRIPTOR = 0x0008;

    private const int SIG_LOCAL = 0x04034b50;
    private const int SIG_DESCRIPTOR = 0x08074b50;
    private const int SIG_CENTRAL = 0x02014b50;
    private const int SIG_END = 0x06054b50;

    /** "Version needed to extract" / "made by": 2.0 = deflate + data descriptor. */
    private const int VERSION = 20;

    private const int MAX_U16 = 0xFFFF;
    private const int MAX_U32 = 0xFFFFFFFF;

    /** @var list<CentralEntry> */
    private array $entries = [];

    /** @var array<string, true> */
    private array $names = [];

    private ?ZipEntryStream $open = null;

    private bool $finished = false;

    private readonly int $dosTime;

    private readonly int $dosDate;

    /**
     * @param \DateTimeImmutable $modified Stamped on every entry. Taking it as an
     *        argument (rather than reading the clock) is what makes the same
     *        input produce a byte-identical archive.
     */
    public function __construct(
        private readonly SafeStreamWriter $out,
        \DateTimeImmutable $modified,
    ) {
        [$this->dosTime, $this->dosDate] = self::dosDateTime($modified);
    }

    /**
     * Write a small entry whose whole content is known now, uncompressed and
     * without a data descriptor.
     */
    public function addStored(string $name, string $data): void
    {
        $this->assertCanStartEntry($name);

        $crc = self::crc32($data);
        $size = \strlen($data);
        self::assertWithinLimit('entry size', $size);

        $offset = $this->out->getOffset();
        $this->writeLocalHeader($name, self::METHOD_STORED, 0, $crc, $size, $size);
        $this->out->write($data);

        $this->record(new CentralEntry($name, self::METHOD_STORED, 0, $crc, $size, $size, $offset));
    }

    /**
     * Copy a file into a stored entry in chunks, never holding it in memory.
     *
     * Stored entries carry their CRC and size in the local header (a data
     * descriptor on a stored entry leaves readers no way to find its end), so
     * the caller measures the file first. The copy hashes what it actually
     * reads and fails if that differs — a file that changed in between would
     * otherwise yield an archive whose header lies about its content.
     *
     * @param resource $source Positioned at the start of the data.
     *
     * @throws StreamException ME-SIO-3002 when the bytes read differ from the measurement.
     */
    public function addStoredStream(string $name, $source, int $size, int $crc, string $label): void
    {
        $this->assertCanStartEntry($name);
        self::assertWithinLimit('entry size', $size);

        $offset = $this->out->getOffset();
        $this->writeLocalHeader($name, self::METHOD_STORED, 0, $crc, $size, $size);

        $hash = \hash_init('crc32b');
        $copied = 0;
        while (!\feof($source)) {
            $chunk = \fread($source, 65536);
            if ($chunk === false) {
                throw StreamException::readFailed($label, 'read error while copying');
            }
            if ($chunk === '') {
                continue;
            }
            \hash_update($hash, $chunk);
            $copied += \strlen($chunk);
            $this->out->write($chunk);
            self::assertWithinLimit('archive size', $this->out->getOffset());
        }
        if ($copied !== $size || self::digest(\hash_final($hash, true)) !== $crc) {
            throw StreamException::readFailed($label, 'the file changed while it was being copied');
        }

        $this->record(new CentralEntry($name, self::METHOD_STORED, 0, $crc, $size, $size, $offset));
    }

    /**
     * Start a deflated entry. Write its body through the returned stream and
     * close it before opening the next one.
     */
    public function open(string $name): ZipEntryStream
    {
        $this->assertCanStartEntry($name);

        $offset = $this->out->getOffset();
        $this->writeLocalHeader($name, self::METHOD_DEFLATED, self::FLAG_DATA_DESCRIPTOR, 0, 0, 0);

        $this->open = new ZipEntryStream(
            $name,
            $offset,
            function (string $bytes): void {
                $this->out->write($bytes);
                self::assertWithinLimit('archive size', $this->out->getOffset());
            },
            $this->closeEntry(...),
        );

        return $this->open;
    }

    /** Convenience: a deflated entry whose content is already a string. */
    public function addDeflated(string $name, string $data): void
    {
        $entry = $this->open($name);
        $entry->write($data);
        $entry->close();
    }

    /**
     * Write the central directory and the end record. Idempotent.
     */
    public function finish(): void
    {
        if ($this->finished) {
            return;
        }
        if ($this->open !== null) {
            throw new \LogicException("ZIP entry '{$this->open->name}' must be closed before the archive is finished.");
        }

        $cdOffset = $this->out->getOffset();
        foreach ($this->entries as $entry) {
            $this->out->write(\pack(
                'VvvvvvvVVVvvvvvVV',
                self::SIG_CENTRAL,
                self::VERSION,               // version made by
                self::VERSION,               // version needed to extract
                $entry->flags,
                $entry->method,
                $this->dosTime,
                $this->dosDate,
                $entry->crc32,
                $entry->compressedSize,
                $entry->uncompressedSize,
                \strlen($entry->name),
                0,                           // extra field length
                0,                           // file comment length
                0,                           // disk number start
                0,                           // internal attributes
                0,                           // external attributes
                $entry->localHeaderOffset,
            ) . $entry->name);
        }
        $cdSize = $this->out->getOffset() - $cdOffset;
        self::assertWithinLimit('archive size', $this->out->getOffset());

        $count = \count($this->entries);
        $this->out->write(\pack('VvvvvVVv', self::SIG_END, 0, 0, $count, $count, $cdSize, $cdOffset, 0));

        $this->finished = true;
    }

    public function isFinished(): bool
    {
        return $this->finished;
    }

    /** Number of entries written so far. */
    public function count(): int
    {
        return \count($this->entries);
    }

    /**
     * @throws StreamException ME-SIO-3003
     *
     * @internal
     */
    public static function assertWithinLimit(string $what, int $value): void
    {
        if ($value > self::MAX_U32) {
            throw StreamException::archiveLimitExceeded($what, $value, self::MAX_U32);
        }
    }

    private function closeEntry(ZipEntryStream $entry): void
    {
        $crc = $entry->crc32();
        $this->out->write(\pack(
            'VVVV',
            self::SIG_DESCRIPTOR,
            $crc,
            $entry->compressedSize(),
            $entry->uncompressedSize(),
        ));

        $this->open = null;
        $this->record(new CentralEntry(
            $entry->name,
            self::METHOD_DEFLATED,
            self::FLAG_DATA_DESCRIPTOR,
            $crc,
            $entry->compressedSize(),
            $entry->uncompressedSize(),
            $entry->localHeaderOffset,
        ));
    }

    private function record(CentralEntry $entry): void
    {
        $this->entries[] = $entry;
        if (\count($this->entries) > self::MAX_U16) {
            throw StreamException::archiveLimitExceeded('entry count', \count($this->entries), self::MAX_U16);
        }
    }

    private function writeLocalHeader(string $name, int $method, int $flags, int $crc, int $csize, int $usize): void
    {
        self::assertWithinLimit('archive size', $this->out->getOffset());

        $this->out->write(\pack(
            'VvvvvvVVVvv',
            self::SIG_LOCAL,
            self::VERSION,
            $flags,
            $method,
            $this->dosTime,
            $this->dosDate,
            $crc,
            $csize,
            $usize,
            \strlen($name),
            0,                               // extra field length — none, ever
        ) . $name);
    }

    private function assertCanStartEntry(string $name): void
    {
        if ($this->finished) {
            throw new \LogicException('The ZIP archive is already finished.');
        }
        if ($this->open !== null) {
            throw new \LogicException("ZIP entry '{$this->open->name}' must be closed before '{$name}' is started.");
        }
        // Entry names are generated by the library, never taken from input, so
        // anything but a plain relative ASCII path is a bug, not bad data.
        if (\preg_match('#\A(?!/)(?!.*(?:^|/)\.\.?(?:/|$))[\x21-\x7E]+\z#', $name) !== 1) {
            throw new \LogicException("Invalid ZIP entry name '{$name}'.");
        }
        if (isset($this->names[$name])) {
            throw new \LogicException("Duplicate ZIP entry name '{$name}'.");
        }
        $this->names[$name] = true;
    }

    private static function crc32(string $data): int
    {
        return self::digest(\hash('crc32b', $data, true));
    }

    /** A raw 4-byte crc32b digest as an unsigned integer. */
    public static function digest(string $raw): int
    {
        $digest = \unpack('N', $raw);
        if ($digest === false) {
            throw new \LogicException('Could not decode the CRC-32 digest.');
        }

        return (int) $digest[1];
    }

    /**
     * MS-DOS date/time, as ZIP stores it: 2-second resolution, years 1980–2107.
     * The given time's own wall-clock fields are used as-is (no conversion), so
     * the result depends only on the argument.
     *
     * @return array{0: int, 1: int}
     */
    private static function dosDateTime(\DateTimeImmutable $t): array
    {
        $year = (int) $t->format('Y');
        if ($year < 1980) {
            return [0, (0 << 9) | (1 << 5) | 1];          // 1980-01-01 00:00:00
        }
        if ($year > 2107) {
            return [(23 << 11) | (59 << 5) | 29, (127 << 9) | (12 << 5) | 31];
        }

        $time = ((int) $t->format('G') << 11) | ((int) $t->format('i') << 5) | ((int) $t->format('s') >> 1);
        $date = (($year - 1980) << 9) | ((int) $t->format('n') << 5) | (int) $t->format('j');

        return [$time, $date];
    }
}
