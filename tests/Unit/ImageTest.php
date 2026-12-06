<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Unit;

use MejiroEPUB\Document;
use MejiroEPUB\DocumentInfo;
use MejiroEPUB\Exception\ErrorCode;
use MejiroEPUB\Exception\ImageException;
use MejiroEPUB\Exception\MejiroEPUBException;
use MejiroEPUB\Exception\StreamException;
use MejiroEPUB\Image\ImageType;
use MejiroEPUB\Tests\Support\ZipReader;
use MejiroEPUB\Text\WritingMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Stage 2: the cover, illustrations placed in sections, and the landmarks and
 * manifest entries that go with them.
 */
final class ImageTest extends TestCase
{
    private const string IMAGES = __DIR__ . '/../Fixtures/images';

    public function testCoverOpensTheBookAndIsDeclaredEveryWayReadersLook(): void
    {
        $book = $this->book(WritingMode::VERTICAL_RL);
        $cover = $book->cover(self::IMAGES . '/cover.jpg', alt: '表紙の絵');
        $book->section('一', 'a');
        $files = ZipReader::files($book->output());
        $opf = $files['EPUB/package.opf'];

        self::assertSame([600, 900], [$cover->width, $cover->height]);
        self::assertSame(\file_get_contents(self::IMAGES . '/cover.jpg'), $files['EPUB/images/cover.jpg']);
        self::assertStringContainsString('<item id="cover-image" href="images/cover.jpg" media-type="image/jpeg" properties="cover-image"/>', $opf);
        self::assertStringContainsString('<item id="cover" href="xhtml/cover.xhtml" media-type="application/xhtml+xml" properties="svg"/>', $opf);
        self::assertStringContainsString('<meta name="cover" content="cover-image"/>', $opf);
        self::assertStringContainsString('<spine page-progression-direction="rtl"><itemref idref="cover"/><itemref idref="sec-0001"/></spine>', $opf);

        $page = $files['EPUB/xhtml/cover.xhtml'];
        self::assertStringContainsString('class="hltr"', $page, 'the cover page is horizontal even in a vertical book');
        self::assertStringContainsString('viewBox="0 0 600 900"', $page);
        self::assertStringContainsString('<image width="600" height="900" xlink:href="../images/cover.jpg"/>', $page);
        self::assertStringContainsString('<title>表紙の絵</title>', $page);

        $nav = $files['EPUB/xhtml/nav.xhtml'];
        self::assertStringContainsString('<a epub:type="cover" href="cover.xhtml">', $nav);
        self::assertStringContainsString('<a epub:type="bodymatter" href="sec-0001.xhtml">', $nav);
        self::assertStringNotContainsString('cover.xhtml">', \explode('landmarks', $nav)[0], 'the cover is not a table-of-contents entry');
    }

    public function testWithoutACoverTheLandmarksStartAtTheFirstSection(): void
    {
        $files = ZipReader::files($this->book()->section('一', 'a')->output());

        self::assertStringNotContainsString('epub:type="cover"', $files['EPUB/xhtml/nav.xhtml']);
        self::assertStringContainsString('<a epub:type="bodymatter" href="sec-0001.xhtml">', $files['EPUB/xhtml/nav.xhtml']);
        self::assertStringNotContainsString('name="cover"', $files['EPUB/package.opf']);
    }

    public function testImagesArePlacedAsBlocksAndStoredOnce(): void
    {
        $book = $this->book();
        $wide = $book->image(self::IMAGES . '/wide.png', alt: '<地図>');
        $again = $book->image(self::IMAGES . '/../images/wide.png');
        $tall = $book->image(self::IMAGES . '/tall.gif');
        $book->section('一', ['前', $wide, '後', $tall, $wide]);

        $entries = ZipReader::read($book->output());
        $byName = \array_column($entries, null, 'name');
        $xhtml = $byName['EPUB/xhtml/sec-0001.xhtml']['data'];

        self::assertSame($wide, $again, 'the same file is stored once');
        self::assertSame(0, $byName['EPUB/images/img-0001.png']['method'], 'images are stored, not deflated');
        self::assertSame(0, $byName['EPUB/images/img-0001.png']['flags'], 'with sizes in the local header');
        self::assertSame(\file_get_contents(self::IMAGES . '/wide.png'), $byName['EPUB/images/img-0001.png']['data']);
        self::assertArrayHasKey('EPUB/images/img-0002.gif', $byName);
        self::assertCount(1, \array_filter(\array_keys($byName), static fn (string $n): bool => \str_ends_with($n, '.png')));
        self::assertStringContainsString(
            "<p>前</p>\n<div class=\"illust\"><img src=\"../images/img-0001.png\" alt=\"&lt;地図&gt;\"/></div>\n<p>後</p>\n"
            . "<div class=\"illust\"><img src=\"../images/img-0002.gif\" alt=\"\"/></div>\n"
            . "<div class=\"illust\"><img src=\"../images/img-0001.png\" alt=\"&lt;地図&gt;\"/></div>\n",
            $xhtml,
        );
    }

    public function testAnImageCanAlsoBeTheCover(): void
    {
        $book = $this->book();
        $image = $book->image(self::IMAGES . '/square.webp');
        $cover = $book->cover(self::IMAGES . '/square.webp');
        $book->section('一', [$cover]);
        $opf = ZipReader::files($book->output())['EPUB/package.opf'];

        self::assertSame($image, $cover);
        self::assertSame(ImageType::WEBP, $cover->type);
        self::assertStringContainsString('<item id="img-0001" href="images/img-0001.webp" media-type="image/webp" properties="cover-image"/>', $opf);
        self::assertStringContainsString('<meta name="cover" content="img-0001"/>', $opf);
    }

    /**
     * @return iterable<string, array{string, ErrorCode, string}>
     */
    public static function badFiles(): iterable
    {
        yield 'text named .png' => ['not-an-image.png', ErrorCode::IMAGE_UNSUPPORTED, 'unrecognised leading bytes'];
        yield 'svg' => ['vector.svg', ErrorCode::IMAGE_UNSUPPORTED, 'SVG is not accepted'];
        yield 'truncated png' => ['truncated.png', ErrorCode::IMAGE_CORRUPT, 'PNG'];
        yield 'missing' => ['no-such-file.jpg', ErrorCode::INPUT_READ_FAILED, 'no such readable file'];
        yield 'directory' => ['.', ErrorCode::INPUT_READ_FAILED, 'no such readable file'];
    }

    #[DataProvider('badFiles')]
    public function testBadFilesAreRefusedWithTheirCode(string $file, ErrorCode $code, string $detail): void
    {
        try {
            $this->book()->image(self::IMAGES . '/' . $file);
            self::fail('Expected an exception.');
        } catch (MejiroEPUBException $e) {
            self::assertInstanceOf($code === ErrorCode::INPUT_READ_FAILED ? StreamException::class : ImageException::class, $e);
            self::assertSame($code->value, $e->getErrorCode());
            self::assertStringContainsString($detail, $e->getMessage());
        }
    }

    public function testCoverMustComeBeforeTheFirstSection(): void
    {
        $book = $this->book()->section('一', 'a');

        $this->expectException(\LogicException::class);
        $book->cover(self::IMAGES . '/cover.jpg');
    }

    public function testCoverCanBeSetOnlyOnce(): void
    {
        $book = $this->book();
        $book->cover(self::IMAGES . '/cover.jpg');

        $this->expectException(\LogicException::class);
        $book->cover(self::IMAGES . '/wide.png');
    }

    public function testAnImageFromAnotherDocumentIsRejected(): void
    {
        $other = $this->book()->image(self::IMAGES . '/wide.png');
        $book = $this->book();
        $book->image(self::IMAGES . '/wide.png');   // same id, different object

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('was not created by this Document');
        $book->section('一', [$other]);
    }

    private function book(WritingMode $mode = WritingMode::HORIZONTAL_TB): Document
    {
        return new Document(
            new DocumentInfo('挿絵', 'ja', identifier: 'urn:uuid:3c1a7e0d-5b2f-4e6a-8d9c-0f1e2d3c4b5a'),
            writingMode: $mode,
            modified: new \DateTimeImmutable('2026-12-06T00:30:00Z'),
        );
    }
}
