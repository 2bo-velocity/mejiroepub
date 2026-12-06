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

use MejiroEPUB\Exception\ValidationException;

/**
 * Publication metadata. The field names mean what they mean in MejiroPDF's
 * `DocumentInfo`; what differs is that EPUB *requires* a title and a language,
 * so here they are mandatory and checked on construction instead of producing
 * a package that fails validation.
 *
 * `identifier` should be stable for a given work (e.g. a `urn:uuid:` derived
 * from your own record id): reading systems use it to recognise a re-generated
 * file as the same book. Left null, a random one is generated per file.
 */
final readonly class DocumentInfo
{
    /** A loose BCP 47 shape: primary subtag, then any number of subtags. */
    private const string LANGUAGE_TAG = '/\A[A-Za-z]{2,3}(?:-[A-Za-z0-9]{1,8})*\z/';

    /**
     * @throws ValidationException ME-VAL-1001
     */
    /**
     * @param string|null $publisher   Who publishes it — for a web novel, the site (`dc:publisher`).
     * @param string|null $description A synopsis, shown by reading systems on the book's details page (`dc:description`).
     * @param string|null $source      Where the text comes from, such as the work's page on the site (`dc:source`).
     * @param \DateTimeImmutable|null $published When the work was published (`dc:date`, written as a day).
     *        Not the same as `modified` on the Document, which says when this file was made.
     *
     * @throws ValidationException ME-VAL-1001
     */
    public function __construct(
        public string $title,
        public string $language,
        public ?string $author = null,
        public ?string $identifier = null,
        public ?string $publisher = null,
        public ?string $description = null,
        public ?string $source = null,
        public ?\DateTimeImmutable $published = null,
    ) {
        if (\trim($title) === '') {
            throw ValidationException::invalidArgument('title', 'an EPUB requires a non-empty title', $title);
        }
        if (\preg_match(self::LANGUAGE_TAG, $language) !== 1) {
            throw ValidationException::invalidArgument('language', 'expected a BCP 47 language tag such as "ja" or "en-US"', $language);
        }
        if ($author !== null && \trim($author) === '') {
            throw ValidationException::invalidArgument('author', 'pass null rather than an empty author', $author);
        }
        foreach (['identifier' => $identifier, 'publisher' => $publisher, 'description' => $description, 'source' => $source] as $name => $value) {
            if ($value !== null && \trim($value) === '') {
                throw ValidationException::invalidArgument($name, "pass null rather than an empty {$name}", $value);
            }
        }
    }
}
