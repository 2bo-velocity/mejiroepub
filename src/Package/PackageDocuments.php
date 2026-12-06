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

namespace MejiroEPUB\Package;

use MejiroEPUB\DocumentInfo;
use MejiroEPUB\Image\Image;
use MejiroEPUB\Version;

/**
 * Renders the three fixed-shape XML documents of an EPUB: the OCF container,
 * the package document (OPF) and the navigation document. They are produced
 * last (except the container) because they list every section — just as a PDF's
 * cross-reference table is written after every object it indexes. Their size
 * grows with the number of sections, not with the amount of text.
 *
 * @internal
 */
final class PackageDocuments
{
    public const string OPF_PATH = 'EPUB/package.opf';
    public const string NAV_ID = 'nav';
    public const string NAV_HREF = 'xhtml/nav.xhtml';
    public const string CSS_ID = 'css';
    public const string CSS_HREF = 'style/base.css';
    public const string COVER_ID = 'cover';
    public const string COVER_HREF = 'xhtml/cover.xhtml';

    private const string NS_OPF = 'http://www.idpf.org/2007/opf';
    private const string NS_DC = 'http://purl.org/dc/elements/1.1/';
    private const string NS_XHTML = 'http://www.w3.org/1999/xhtml';
    private const string NS_OPS = 'http://www.idpf.org/2007/ops';
    private const string NS_SVG = 'http://www.w3.org/2000/svg';
    private const string NS_XLINK = 'http://www.w3.org/1999/xlink';
    private const string NS_CONTAINER = 'urn:oasis:names:tc:opendocument:xmlns:container';

    private function __construct()
    {
    }

    public static function container(): string
    {
        $w = self::writer();
        $w->startElement('container');
        $w->writeAttribute('version', '1.0');
        $w->writeAttribute('xmlns', self::NS_CONTAINER);
        $w->startElement('rootfiles');
        $w->startElement('rootfile');
        $w->writeAttribute('full-path', self::OPF_PATH);
        $w->writeAttribute('media-type', 'application/oebps-package+xml');
        $w->endElement();
        $w->endElement();
        $w->endElement();

        return self::finish($w);
    }

    /**
     * @param list<ManifestItem> $manifest
     * @param list<string>       $spine    Manifest ids, in reading order.
     */
    public static function package(
        DocumentInfo $info,
        string $identifier,
        \DateTimeImmutable $modified,
        array $manifest,
        array $spine,
        string $progression,
        ?string $coverImageId = null,
    ): string {
        $w = self::writer();
        $w->startElement('package');
        $w->writeAttribute('xmlns', self::NS_OPF);
        $w->writeAttribute('version', '3.0');
        $w->writeAttribute('unique-identifier', 'pub-id');
        $w->writeAttribute('xml:lang', $info->language);

        $w->startElement('metadata');
        $w->writeAttribute('xmlns:dc', self::NS_DC);
        self::element($w, 'dc:identifier', $identifier, ['id' => 'pub-id']);
        // Declared as the main title explicitly: harmless where a reader needs
        // no telling, and some pick a title only when it is marked as such.
        self::element($w, 'dc:title', $info->title, ['id' => 'title']);
        self::element($w, 'meta', 'main', ['refines' => '#title', 'property' => 'title-type']);
        self::element($w, 'dc:language', $info->language);
        if ($info->author !== null) {
            self::element($w, 'dc:creator', $info->author, ['id' => 'creator']);
            self::element($w, 'meta', 'aut', ['refines' => '#creator', 'property' => 'role', 'scheme' => 'marc:relators']);
        }
        if ($info->publisher !== null) {
            self::element($w, 'dc:publisher', $info->publisher);
        }
        if ($info->published !== null) {
            self::element($w, 'dc:date', $info->published->format('Y-m-d'));
        }
        if ($info->description !== null) {
            self::element($w, 'dc:description', $info->description);
        }
        if ($info->source !== null) {
            self::element($w, 'dc:source', $info->source);
        }
        self::element($w, 'meta', $modified->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'), ['property' => 'dcterms:modified']);
        if ($coverImageId !== null) {
            // The EPUB 2 way of naming the cover. EPUB 3 readers use the
            // cover-image property instead, but Kindle's converter still looks
            // for this, and EPUB 3 keeps it valid for exactly that reason.
            $w->startElement('meta');
            $w->writeAttribute('name', 'cover');
            $w->writeAttribute('content', $coverImageId);
            $w->endElement();
        }
        $w->endElement();

        $w->startElement('manifest');
        foreach ($manifest as $item) {
            $w->startElement('item');
            $w->writeAttribute('id', $item->id);
            $w->writeAttribute('href', $item->href);
            $w->writeAttribute('media-type', $item->mediaType);
            if ($item->properties !== null) {
                $w->writeAttribute('properties', $item->properties);
            }
            $w->endElement();
        }
        $w->endElement();

        $w->startElement('spine');
        $w->writeAttribute('page-progression-direction', $progression);
        foreach ($spine as $idref) {
            $w->startElement('itemref');
            $w->writeAttribute('idref', $idref);
            $w->endElement();
        }
        $w->endElement();

        $w->endElement();

        return self::finish($w);
    }

    /**
     * @param list<ManifestItem> $sections Content documents in reading order; each carries its title.
     * @param bool $hasCover Whether the spine opens with the cover page.
     */
    public static function navigation(DocumentInfo $info, array $sections, bool $hasCover = false): string
    {
        $w = self::xhtmlHead($info->title, $info->language);
        $w->startElement('body');
        $w->startElement('nav');
        $w->writeAttribute('epub:type', 'toc');
        $w->writeAttribute('id', 'toc');
        $w->startElement('ol');
        foreach ($sections as $section) {
            $w->startElement('li');
            $w->startElement('a');
            // nav.xhtml and the sections share the xhtml/ directory.
            $w->writeAttribute('href', \basename($section->href));
            $w->text($section->title ?? $section->id);
            $w->endElement();
            $w->endElement();
        }
        $w->endElement();
        $w->endElement();

        // Landmarks let a reader jump to the cover or "start reading" — Apple
        // Books opens a new book at bodymatter. Hidden: it is for the reader's
        // menus, not a list to show the user.
        $w->startElement('nav');
        $w->writeAttribute('epub:type', 'landmarks');
        $w->writeAttribute('id', 'landmarks');
        $w->writeAttribute('hidden', 'hidden');
        $w->startElement('ol');
        $landmarks = [];
        if ($hasCover) {
            $landmarks[] = ['cover', \basename(self::COVER_HREF), 'Cover'];
        }
        $landmarks[] = ['bodymatter', \basename($sections[0]->href), 'Start of content'];
        foreach ($landmarks as [$type, $href, $label]) {
            $w->startElement('li');
            $w->startElement('a');
            $w->writeAttribute('epub:type', $type);
            $w->writeAttribute('href', $href);
            $w->text($label);
            $w->endElement();
            $w->endElement();
        }
        $w->endElement();
        $w->endElement();

        $w->endElement();
        $w->endElement();

        return self::finish($w);
    }

    /**
     * The cover page: the picture in an SVG wrapper whose viewBox is the
     * image's own size, so readers scale it to the screen with proportions
     * kept and nothing cropped. The page itself is horizontal (`hltr`) even in
     * a vertical book. Listed in the manifest with the `svg` property.
     */
    public static function coverPage(DocumentInfo $info, Image $cover): string
    {
        $w = self::xhtmlHead($info->title, $info->language, 'hltr');
        $w->startElement('body');
        $w->writeAttribute('class', 'cover');
        $w->writeAttribute('epub:type', 'cover');
        $w->startElement('div');
        $w->writeAttribute('class', 'cover');
        $w->startElement('svg');
        $w->writeAttribute('xmlns', self::NS_SVG);
        $w->writeAttribute('xmlns:xlink', self::NS_XLINK);
        $w->writeAttribute('version', '1.1');
        $w->writeAttribute('width', '100%');
        $w->writeAttribute('height', '100%');
        $w->writeAttribute('viewBox', "0 0 {$cover->width} {$cover->height}");
        $w->writeAttribute('preserveAspectRatio', 'xMidYMid meet');
        if ($cover->alt !== '') {
            $w->writeAttribute('role', 'img');
            $w->writeAttribute('aria-label', $cover->alt);
            self::element($w, 'title', $cover->alt);
        }
        $w->startElement('image');
        $w->writeAttribute('width', (string) $cover->width);
        $w->writeAttribute('height', (string) $cover->height);
        $w->writeAttribute('xlink:href', '../' . $cover->href);
        $w->endElement();
        $w->endElement();
        $w->endElement();
        $w->endElement();
        $w->endElement();

        return self::finish($w);
    }

    /**
     * Opens an XHTML content document up to and including `</head>`, leaving the
     * writer positioned to start `<body>`. Shared by the navigation document and
     * the section writer so every content document has the same prologue.
     */
    public static function xhtmlHead(string $title, string $language, ?string $htmlClass = null): \XMLWriter
    {
        $w = self::writer();
        $w->writeDtd('html');
        $w->writeRaw("\n");
        $w->startElement('html');
        $w->writeAttribute('xmlns', self::NS_XHTML);
        $w->writeAttribute('xmlns:epub', self::NS_OPS);
        $w->writeAttribute('xml:lang', $language);
        $w->writeAttribute('lang', $language);
        if ($htmlClass !== null) {
            $w->writeAttribute('class', $htmlClass);
        }
        $w->startElement('head');
        $w->startElement('meta');
        $w->writeAttribute('charset', 'UTF-8');
        $w->endElement();
        self::element($w, 'title', $title);
        $w->startElement('meta');
        $w->writeAttribute('name', 'generator');
        $w->writeAttribute('content', Version::generator());
        $w->endElement();
        $w->startElement('link');
        $w->writeAttribute('rel', 'stylesheet');
        $w->writeAttribute('type', 'text/css');
        // Content documents live in xhtml/, the stylesheet in style/.
        $w->writeAttribute('href', '../' . self::CSS_HREF);
        $w->endElement();
        $w->endElement();

        return $w;
    }

    private static function writer(): \XMLWriter
    {
        $w = new \XMLWriter();
        $w->openMemory();
        // No indentation: inside a paragraph, whitespace between inline elements
        // is rendered, and shows as stray gaps around ruby in a reading system.
        $w->setIndent(false);
        $w->startDocument('1.0', 'UTF-8');

        return $w;
    }

    /**
     * @param array<string, string> $attributes
     */
    private static function element(\XMLWriter $w, string $name, string $text, array $attributes = []): void
    {
        $w->startElement($name);
        foreach ($attributes as $key => $value) {
            $w->writeAttribute($key, $value);
        }
        $w->text($text);
        $w->endElement();
    }

    private static function finish(\XMLWriter $w): string
    {
        $w->endDocument();

        return (string) $w->outputMemory();
    }
}
