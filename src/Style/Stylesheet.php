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
namespace MejiroEPUB\Style;

use MejiroEPUB\Text\WritingMode;

/**
 * Produces the publication's single stylesheet: the base rules for the writing
 * mode, kept as real CSS files under `resources/css/` (so they can be read,
 * diffed and commented as CSS, not as PHP strings), followed by the few rules
 * {@see StyleOptions} asks for. Options left at their defaults add nothing, so
 * a default book's stylesheet is exactly the base file.
 *
 * @internal
 */
final class Stylesheet
{
    private function __construct()
    {
    }

    public static function for(WritingMode $mode, StyleOptions $style = new StyleOptions()): string
    {
        $file = \dirname(__DIR__, 2) . '/resources/css/' . ($mode->isVertical() ? 'base-vertical.css' : 'base-horizontal.css');
        $css = @\file_get_contents($file);
        if ($css === false) {
            throw new \LogicException("The bundled stylesheet {$file} is missing; the package is incomplete.");
        }

        $extra = [];
        if ($mode->isVertical() && $style->latinInVertical !== LatinInVertical::MIXED) {
            $v = $style->latinInVertical->value;
            // On html, next to writing-mode, so it reaches every element. The
            // cover page is horizontal and unaffected.
            $extra[] = "html {\n  -epub-text-orientation: {$v};\n  -webkit-text-orientation: {$v};\n  text-orientation: {$v};\n}\nhtml.hltr {\n  -epub-text-orientation: mixed;\n  -webkit-text-orientation: mixed;\n  text-orientation: mixed;\n}";
        }
        if ($style->lineHeight !== null) {
            // Unitless, so it scales with whatever size the reader picks.
            $extra[] = 'p {' . "\n  line-height: " . \rtrim(\rtrim(\sprintf('%.2F', $style->lineHeight), '0'), '.') . ";\n}";
        }

        return $extra === [] ? $css : $css . "\n/* StyleOptions */\n" . \implode("\n", $extra) . "\n";
    }
}
