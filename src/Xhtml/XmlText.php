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

namespace MejiroEPUB\Xhtml;

/**
 * Makes arbitrary text safe to place in an XML document.
 *
 * XMLWriter escapes `<`, `&` and friends but passes through characters XML 1.0
 * forbids outright — most C0 controls — and malformed UTF-8; either makes the
 * whole content document unparsable, and the whole EPUB with it. Body text is
 * written by third parties (a novel site's authors), so such characters do turn
 * up. They are repaired here rather than rejected: losing an entire book to one
 * stray byte in one episode is the worse outcome. The counts are returned so the
 * caller can log one warning per section rather than one per character.
 */
final class XmlText
{
    /**
     * Characters removed: C0 controls except tab and line feed (CR goes too: body
     * lines are split on it before they get here, so a CR that survives — in a
     * title, say — is stray), DEL and the C1 range, and the
     * two noncharacters U+FFFE / U+FFFF. Surrogates cannot occur: they are not
     * valid UTF-8 and are replaced by the repair step before this runs.
     */
    private const string FORBIDDEN = '/[\x{0}-\x{8}\x{B}\x{C}\x{D}\x{E}-\x{1F}\x{7F}-\x{9F}\x{FFFE}\x{FFFF}]/u';

    private function __construct()
    {
    }

    /**
     * @return array{text: string, removed: int, replaced: int}
     *         `removed` = forbidden characters dropped, `replaced` = invalid
     *         UTF-8 sequences turned into U+FFFD.
     */
    public static function sanitize(string $text): array
    {
        $replaced = 0;

        if (\preg_match('//u', $text) !== 1) {
            $before = \substr_count($text, "\u{FFFD}");
            // htmlspecialchars() with ENT_SUBSTITUTE is the one core function that
            // repairs UTF-8 into U+FFFD without touching global state
            // (mb_scrub() would substitute '?' unless mb_substitute_character()
            // is changed process-wide). It also escapes, and decoding exactly
            // undoes that: it escapes every '&', so the round trip is lossless.
            $text = \htmlspecialchars_decode(
                \htmlspecialchars($text, \ENT_NOQUOTES | \ENT_SUBSTITUTE, 'UTF-8'),
                \ENT_NOQUOTES,
            );
            $replaced = \substr_count($text, "\u{FFFD}") - $before;
        }

        $clean = \preg_replace(self::FORBIDDEN, '', $text, -1, $removed);

        return ['text' => $clean ?? $text, 'removed' => $removed, 'replaced' => $replaced];
    }
}
