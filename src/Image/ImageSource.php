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
namespace MejiroEPUB\Image;

use MejiroEPUB\Archive\StreamingZipWriter;
use MejiroEPUB\Exception\ImageException;
use MejiroEPUB\Exception\StreamException;

/**
 * An image file, measured but not loaded: format (from its leading bytes),
 * pixel size (from its header), byte size and CRC-32 (streamed). Nothing is
 * decoded, so there is no decompression bomb to defuse; how large an image the
 * host accepts is the host's decision.
 *
 * @internal
 */
final readonly class ImageSource
{
    private function __construct(
        public string $path,
        public ImageType $type,
        public int $width,
        public int $height,
        public int $size,
        public int $crc32,
        /** Identity for de-duplication: same file, same size, same mtime. */
        public string $key,
    ) {
    }

    /**
     * @throws StreamException ME-SIO-3002 when the file cannot be read.
     * @throws ImageException  ME-IMG-5001 for an unsupported format, ME-IMG-5002 for a broken header.
     */
    public static function probe(string $path): self
    {
        $real = \realpath($path);
        if ($real === false || !\is_file($real) || !\is_readable($real)) {
            throw StreamException::readFailed($path, 'no such readable file');
        }
        $stat = @\stat($real);
        $head = @\file_get_contents($real, length: 16);
        if ($stat === false || $head === false) {
            throw StreamException::readFailed($path, 'cannot read the file');
        }

        $type = ImageType::sniff($head);
        if ($type === null) {
            $looksSvg = \preg_match('/\A(?:\xEF\xBB\xBF)?\s*<(?:\?xml|svg|!--)/i', $head) === 1;
            throw ImageException::unsupported($path, $looksSvg ? 'SVG is not accepted' : 'unrecognised leading bytes');
        }

        $info = @\getimagesize($real);
        if ($info === false || $info[2] !== $type->imageTypeConstant() || $info[0] < 1 || $info[1] < 1) {
            throw ImageException::corrupt($path, $type->name);
        }

        $crc = @\hash_file('crc32b', $real, true);
        if ($crc === false) {
            throw StreamException::readFailed($path, 'cannot read the file');
        }

        return new self(
            $real,
            $type,
            $info[0],
            $info[1],
            (int) $stat['size'],
            StreamingZipWriter::digest($crc),
            $real . "\0" . $stat['size'] . "\0" . $stat['mtime'],
        );
    }

    /**
     * Copy the file into the archive as a stored entry (already compressed
     * data does not shrink under deflate; it only costs CPU).
     */
    public function copyInto(StreamingZipWriter $zip, string $entryName): void
    {
        $handle = @\fopen($this->path, 'rb');
        if ($handle === false) {
            throw StreamException::readFailed($this->path, 'cannot open the file');
        }
        try {
            $zip->addStoredStream($entryName, $handle, $this->size, $this->crc32, $this->path);
        } finally {
            \fclose($handle);
        }
    }
}
