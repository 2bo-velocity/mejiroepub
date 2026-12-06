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

namespace MejiroEPUB\Text\Inline;

/**
 * Helpers over lists of inline nodes.
 *
 * @internal
 */
final class Nodes
{
    /**
     * @param list<InlineNode> $nodes
     */
    public static function plainText(array $nodes): string
    {
        $text = '';
        foreach ($nodes as $node) {
            $text .= $node->plainText();
        }

        return $text;
    }

    /**
     * Join adjacent text runs, so a list never holds two in a row.
     *
     * @param list<InlineNode> $nodes
     * @return list<InlineNode>
     */
    public static function mergeText(array $nodes): array
    {
        $out = [];
        foreach ($nodes as $node) {
            $last = \array_key_last($out);
            if ($node instanceof TextRun && $last !== null && $out[$last] instanceof TextRun) {
                $out[$last] = new TextRun($out[$last]->text . $node->text);
                continue;
            }
            $out[] = $node;
        }

        return $out;
    }
}
