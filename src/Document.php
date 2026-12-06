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

use MejiroEPUB\Archive\StreamingZipWriter;
use MejiroEPUB\Exception\ImageException;
use MejiroEPUB\Exception\PackageException;
use MejiroEPUB\Exception\StreamException;
use MejiroEPUB\Exception\ValidationException;
use MejiroEPUB\Image\Image;
use MejiroEPUB\Image\ImageSource;
use MejiroEPUB\Package\ManifestItem;
use MejiroEPUB\Package\PackageDocuments;
use MejiroEPUB\Stream\SafeStreamWriter;
use MejiroEPUB\Style\StyleOptions;
use MejiroEPUB\Style\Stylesheet;
use MejiroEPUB\Text\FootnoteNumbering;
use MejiroEPUB\Text\FootnoteStyle;
use MejiroEPUB\Text\Notation;
use MejiroEPUB\Text\WritingMode;
use MejiroEPUB\Xhtml\SectionWriter;
use MejiroEPUB\Xhtml\XmlText;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The entry point: build an EPUB 3 publication section by section.
 *
 * Output is streamed. The container files are written on construction, each
 * {@see section()} is written — and forgotten — when it is called, and the
 * package and navigation documents are written by {@see finalize()}. What stays
 * in memory between calls is a manifest entry per section (id, file name,
 * title), so memory grows with the number of sections, never with their length.
 *
 * By default the EPUB is assembled in a `php://temp` buffer and retrieved with
 * {@see output()} or {@see save()}, the same two calls as MejiroPDF. Pass `sink`
 * (a writable stream — `php://output`, an opened file) to send bytes there as
 * they are produced instead; then only {@see finalize()} applies, and any HTTP
 * headers must be sent before the Document is constructed.
 */
final class Document
{
    private const string MIMETYPE = 'application/epub+zip';
    private const string XHTML = 'application/xhtml+xml';

    private readonly DocumentInfo $info;

    private readonly string $identifier;

    private readonly \DateTimeImmutable $modified;

    private readonly LoggerInterface $logger;

    private readonly SafeStreamWriter $out;

    private readonly StreamingZipWriter $zip;

    private readonly bool $ownsSink;

    private readonly Notation $notation;

    /** @var list<ManifestItem> Content documents, in reading order. */
    private array $sections = [];

    /** @var array<string, Image> Images written so far, by id (holding them keeps identity checks sound). */
    private array $images = [];

    /** @var array<string, string> Source file identity => image id, for de-duplication. */
    private array $imageKeys = [];

    private ?string $coverImageId = null;

    /** Numbers img-NNNN; the cover has its own name and does not take one. */
    private int $imageNumber = 0;

    private bool $finalized = false;

    /** Number of the last footnote written (continuous numbering carries it across sections). */
    private int $footnotes = 0;

    /** @var array<string, true> Notation problems already reported: each is logged once per book. */
    private array $reported = [];

    /**
     * @param WritingMode $writingMode Horizontal by default, as in MejiroPDF.
     * @param ReadingDirection $direction Page order; AUTO turns right to left for vertical text.
     * @param Notation|null $notation How body strings are read; null = {@see Notation::plain()},
     *        so nothing is reinterpreted unless asked for. Novels want {@see Notation::novel()},
     *        manuscripts shared with MejiroPDF {@see Notation::mejiro()}.
     * @param FootnoteStyle $footnoteStyle How footnotes are numbered (continuous, as in MejiroPDF).
     * @param \DateTimeImmutable|null $modified Recorded as `dcterms:modified` and
     *        on every ZIP entry. Defaults to now; fix it to get byte-identical output.
     * @param mixed $sink Optional writable stream to stream the EPUB into.
     *
     * @throws ValidationException ME-VAL-1001
     * @throws StreamException     ME-SIO-3001
     */
    public function __construct(
        DocumentInfo $info,
        private readonly WritingMode $writingMode = WritingMode::HORIZONTAL_TB,
        private readonly ReadingDirection $direction = ReadingDirection::AUTO,
        ?Notation $notation = null,
        private readonly StyleOptions $style = new StyleOptions(),
        private readonly FootnoteStyle $footnoteStyle = new FootnoteStyle(),
        ?LoggerInterface $logger = null,
        ?\DateTimeImmutable $modified = null,
        mixed $sink = null,
    ) {
        PhpVersion::guard(\PHP_VERSION_ID, \PHP_VERSION);

        $this->logger = $logger ?? new NullLogger();
        $this->notation = $notation ?? Notation::plain();
        $this->info = self::cleanInfo($info);
        $this->modified = ($modified ?? new \DateTimeImmutable())->setTimezone(new \DateTimeZone('UTC'));

        if ($this->info->identifier !== null) {
            $this->identifier = $this->info->identifier;
        } else {
            $this->identifier = self::randomUrnUuid();
            $this->logger->info('No identifier given; generated {identifier}. Pass a stable identifier so reading systems recognise a regenerated file as the same book.', [
                'identifier' => $this->identifier,
            ]);
        }

        $this->ownsSink = $sink === null;
        $stream = $sink ?? \fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw StreamException::invalidResource();
        }
        $this->out = new SafeStreamWriter($stream);
        $this->zip = new StreamingZipWriter($this->out, $this->modified);

        // The container format requires `mimetype` first: stored, no extra field.
        $this->zip->addStored('mimetype', self::MIMETYPE);
        $this->zip->addDeflated('META-INF/container.xml', PackageDocuments::container());
        // Settled by the constructor, so it can go out now rather than at the end.
        $this->zip->addDeflated('EPUB/' . PackageDocuments::CSS_HREF, Stylesheet::for($this->writingMode, $this->style));

        $this->logger->info('MejiroEPUB {version} started "{title}".', [
            'version' => Version::VERSION,
            'title' => $this->info->title,
        ]);
    }

    /**
     * Use an image as the cover: it is written now, followed by a cover page
     * that opens the book. Must come before the first {@see section()} — the
     * output is a stream, so nothing can be placed ahead of what has already
     * been written (the same constraint as MejiroPDF's ABSOLUTE blocks).
     *
     * @param string $alt Describes the cover for screen readers.
     *
     * @throws \LogicException     after a section, or when a cover is already set.
     * @throws StreamException     ME-SIO-3002 when the file cannot be read.
     * @throws ImageException      ME-IMG-5001 / ME-IMG-5002
     */
    public function cover(string $path, string $alt = ''): Image
    {
        if ($this->finalized) {
            throw PackageException::alreadyFinalized('set the cover');
        }
        if ($this->coverImageId !== null) {
            throw new \LogicException('The cover is already set.');
        }
        if ($this->sections !== []) {
            throw new \LogicException('cover() must be called before the first section(): the cover page opens the book, and sections already written cannot be moved behind it.');
        }

        $image = $this->store($path, $alt, 'cover-image', 'images/cover');
        $this->coverImageId = $image->id;
        $this->zip->addDeflated('EPUB/' . PackageDocuments::COVER_HREF, PackageDocuments::coverPage($this->info, $image));

        return $image;
    }

    /**
     * Write an image into the publication now and return it, to be placed in
     * a section body (yield the returned {@see Image} as a body element). The
     * file is copied in chunks, never loaded whole. The same file given twice
     * is stored once and the first Image is returned again.
     *
     * The format is judged by the file's leading bytes: JPEG, PNG, GIF or WebP.
     * SVG is refused (it can carry script).
     *
     * @param string $alt Text for readers that cannot show the picture.
     *
     * @throws StreamException ME-SIO-3002 when the file cannot be read.
     * @throws ImageException  ME-IMG-5001 / ME-IMG-5002
     * @throws PackageException ME-PKG-7002 after {@see finalize()}.
     */
    public function image(string $path, string $alt = ''): Image
    {
        if ($this->finalized) {
            throw PackageException::alreadyFinalized('add an image');
        }

        return $this->store($path, $alt);
    }

    private function store(string $path, string $alt, ?string $id = null, ?string $base = null): Image
    {
        $source = ImageSource::probe($path);
        if (isset($this->imageKeys[$source->key])) {
            return $this->images[$this->imageKeys[$source->key]];
        }

        if ($id === null || $base === null) {
            $number = ++$this->imageNumber;
            $id = \sprintf('img-%04d', $number);
            $base = \sprintf('images/img-%04d', $number);
        }
        $href = $base . '.' . $source->type->extension();

        $source->copyInto($this->zip, "EPUB/{$href}");

        $image = new Image($id, $href, $source->type, $source->width, $source->height, XmlText::sanitize($alt)['text']);
        $this->images[$id] = $image;
        $this->imageKeys[$source->key] = $id;

        return $image;
    }

    /**
     * Write one section (an episode, a chapter) as its own content document.
     * The body is a string or an iterable of strings and {@see Text\Paragraph}
     * objects; every line becomes a paragraph, read with the document's
     * {@see Notation}. Returns once the section is written; nothing of the body
     * is kept.
     *
     * The title is shown as the section heading and in the table of contents.
     * Both are single lines, so notation in it is reduced to plain text (ruby
     * keeps its base) rather than expanded.
     *
     * @param string|iterable<mixed> $body
     *
     * @throws ValidationException ME-VAL-1001 when the title is empty.
     * @throws PackageException    ME-PKG-7002 after {@see finalize()}.
     */
    public function section(string $title, string|iterable $body): self
    {
        if ($this->finalized) {
            throw PackageException::alreadyFinalized('add a section');
        }

        $clean = XmlText::sanitize($title);
        $title = \trim($this->notation->plainText($clean['text']));
        if ($title === '') {
            throw ValidationException::invalidArgument('section title', 'the table of contents needs a non-empty title for every section');
        }

        $id = \sprintf('sec-%04d', \count($this->sections) + 1);
        $href = "xhtml/{$id}.xhtml";

        $entry = $this->zip->open("EPUB/{$href}");
        $stats = SectionWriter::write(
            $entry,
            $title,
            $this->info->language,
            $body,
            $this->notation,
            $this->writingMode->isVertical() && $this->style->autoTcy,
            function (Image $image): void {
                if (($this->images[$image->id] ?? null) !== $image) {
                    throw new \LogicException("Image '{$image->id}' was not created by this Document; get images from its image() method.");
                }
            },
            $this->footnoteStyle,
            $this->footnoteStyle->numbering === FootnoteNumbering::CONTINUOUS ? $this->footnotes : 0,
        );
        $entry->close();

        if ($this->footnoteStyle->numbering === FootnoteNumbering::CONTINUOUS) {
            $this->footnotes += $stats['notes'];
        }
        foreach ($stats['issues'] as $key => $message) {
            // Once per kind of problem per book: a manuscript that uses size=
            // on every page should produce one line, not one per page.
            if (!isset($this->reported[$key])) {
                $this->reported[$key] = true;
                $this->logger->warning('Section "{title}": {message}', ['title' => $title, 'section' => $id, 'message' => $message]);
            }
        }

        $removed = $stats['removed'] + $clean['removed'];
        $replaced = $stats['replaced'] + $clean['replaced'];
        if ($removed > 0 || $replaced > 0) {
            // One line per section, however many characters were repaired: the
            // log should grow with the number of problems, not with the text.
            $this->logger->warning('Section "{title}": removed {removed} character(s) not allowed in XML and replaced {replaced} invalid UTF-8 sequence(s).', [
                'title' => $title,
                'section' => $id,
                'removed' => $removed,
                'replaced' => $replaced,
                'first_line' => $stats['firstLine'],
            ]);
        }

        $this->sections[] = new ManifestItem($id, $href, self::XHTML, title: $title);

        return $this;
    }

    /**
     * Write the navigation and package documents and close the archive.
     * Idempotent.
     *
     * @throws PackageException ME-PKG-7001 when no section was added.
     */
    public function finalize(): void
    {
        if ($this->finalized) {
            return;
        }
        if ($this->sections === []) {
            throw PackageException::noSections();
        }

        $hasCover = $this->coverImageId !== null;
        $this->zip->addDeflated('EPUB/' . PackageDocuments::NAV_HREF, PackageDocuments::navigation($this->info, $this->sections, $hasCover));

        $manifest = [
            new ManifestItem(PackageDocuments::NAV_ID, PackageDocuments::NAV_HREF, self::XHTML, 'nav'),
            new ManifestItem(PackageDocuments::CSS_ID, PackageDocuments::CSS_HREF, 'text/css'),
        ];
        if ($hasCover) {
            $manifest[] = new ManifestItem(PackageDocuments::COVER_ID, PackageDocuments::COVER_HREF, self::XHTML, 'svg');
        }
        foreach ($this->images as $image) {
            $manifest[] = new ManifestItem(
                $image->id,
                $image->href,
                $image->type->value,
                $image->id === $this->coverImageId ? 'cover-image' : null,
            );
        }
        \array_push($manifest, ...$this->sections);

        $spine = \array_map(static fn (ManifestItem $item): string => $item->id, $this->sections);
        if ($hasCover) {
            \array_unshift($spine, PackageDocuments::COVER_ID);
        }

        $this->zip->addDeflated(PackageDocuments::OPF_PATH, PackageDocuments::package(
            $this->info,
            $this->identifier,
            $this->modified,
            $manifest,
            $spine,
            $this->direction->resolve($this->writingMode->isVertical()),
            $this->coverImageId,
        ));
        $this->zip->finish();
        $this->finalized = true;

        $this->logger->info('MejiroEPUB finalized "{title}": {sections} section(s), {bytes} bytes.', [
            'title' => $this->info->title,
            'sections' => \count($this->sections),
            'bytes' => $this->out->getOffset(),
        ]);
    }

    /**
     * Finalize and return the whole EPUB as a string.
     */
    public function output(): string
    {
        $stream = $this->ownedStream('output()');
        $this->finalize();
        \rewind($stream);

        return (string) \stream_get_contents($stream);
    }

    /**
     * Finalize and copy the EPUB to a file, without loading it into memory.
     *
     * @throws StreamException ME-SIO-3001
     */
    public function save(string $path): void
    {
        $stream = $this->ownedStream('save()');
        $this->finalize();

        $file = @\fopen($path, 'wb');
        if ($file === false) {
            throw StreamException::writeFailed(0);
        }
        try {
            \rewind($stream);
            if (\stream_copy_to_stream($stream, $file) !== $this->out->getOffset()) {
                throw StreamException::writeFailed(0);
            }
        } finally {
            \fclose($file);
        }
    }

    /** The publication identifier recorded in the package (given or generated). */
    public function identifier(): string
    {
        return $this->identifier;
    }

    /**
     * @return resource
     */
    private function ownedStream(string $method)
    {
        if (!$this->ownsSink) {
            throw new \LogicException("{$method} is not available when a sink was given: the bytes have already been written to it. Call finalize() instead.");
        }

        return $this->out->stream();
    }

    /**
     * Metadata ends up in XML too, so it gets the same repair as body text.
     * Repairing can empty a title, which the DocumentInfo constructor rejects.
     */
    private static function cleanInfo(DocumentInfo $info): DocumentInfo
    {
        $clean = static fn (?string $value): ?string => $value === null ? null : XmlText::sanitize($value)['text'];

        return new DocumentInfo(
            title: (string) $clean($info->title),
            language: $info->language,
            author: $clean($info->author),
            identifier: $clean($info->identifier),
            publisher: $clean($info->publisher),
            description: $clean($info->description),
            source: $clean($info->source),
            published: $info->published,
        );
    }

    private static function randomUrnUuid(): string
    {
        $bytes = \random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x40);   // version 4
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80);   // RFC 4122 variant
        $hex = \bin2hex($bytes);

        return \sprintf(
            'urn:uuid:%s-%s-%s-%s-%s',
            \substr($hex, 0, 8),
            \substr($hex, 8, 4),
            \substr($hex, 12, 4),
            \substr($hex, 16, 4),
            \substr($hex, 20, 12),
        );
    }
}
