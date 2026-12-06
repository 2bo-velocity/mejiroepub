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

namespace MejiroEPUB\Text;

use MejiroEPUB\Exception\ValidationException;
use MejiroEPUB\Image\Image;

/**
 * Splits a body into lines lazily. In a novel every line break is part of the
 * text and every line becomes one paragraph, blank lines included.
 *
 * A string body is scanned in place (`strcspn` + `substr`), never `explode`d,
 * so no second copy of a book-length string is made. An iterable body is
 * consumed one element at a time; each string element is itself split, so a
 * generator may yield either single lines or whole chunks. A {@see Paragraph}
 * or {@see Image} element is passed through untouched — it is already one block.
 *
 * Line endings `\r\n`, `\r` and `\n` are all accepted. A single trailing line
 * break does not add an empty line (a file ending in a newline is not a blank
 * paragraph), but a second one does.
 */
final class Lines
{
    private function __construct()
    {
    }

    /**
     * @param string|iterable<mixed> $body
     *
     * @return \Generator<int, string|Paragraph|Image>
     *
     * @throws ValidationException ME-VAL-1001 when an iterable yields anything
     *                             but a string, a Paragraph or an Image.
     */
    public static function of(string|iterable $body): \Generator
    {
        if (\is_string($body)) {
            if ($body !== '') {
                yield from self::split($body);
            }

            return;
        }

        foreach ($body as $chunk) {
            if ($chunk instanceof Paragraph || $chunk instanceof Image) {
                yield $chunk;
                continue;
            }
            if (!\is_string($chunk)) {
                throw ValidationException::invalidArgument('body', 'an iterable body must yield strings, Paragraph or Image objects', \get_debug_type($chunk));
            }
            // An empty element is a deliberate blank line.
            if ($chunk === '') {
                yield '';
                continue;
            }
            yield from self::split($chunk);
        }
    }

    /**
     * @return \Generator<int, string>
     */
    private static function split(string $text): \Generator
    {
        $length = \strlen($text);
        $pos = 0;

        while (true) {
            $run = \strcspn($text, "\r\n", $pos);
            yield \substr($text, $pos, $run);

            $pos += $run;
            if ($pos >= $length) {
                return;
            }
            $pos += ($text[$pos] === "\r" && $pos + 1 < $length && $text[$pos + 1] === "\n") ? 2 : 1;
            if ($pos >= $length) {
                return;
            }
        }
    }
}
