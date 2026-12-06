<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Unit;

use MejiroEPUB\Document;
use MejiroEPUB\DocumentInfo;
use MejiroEPUB\Exception\ErrorCode;
use MejiroEPUB\Exception\PackageException;
use MejiroEPUB\Exception\ValidationException;
use MejiroEPUB\Tests\Support\RecordingLogger;
use MejiroEPUB\Tests\Support\ZipReader;
use MejiroEPUB\Version;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DocumentTest extends TestCase
{
    private const string ID = 'urn:uuid:6f1c7a52-0d1e-4c8a-9b0f-2a5e3d4c1b70';

    public function testWritesTheEntriesInStreamingOrder(): void
    {
        $files = ZipReader::files($this->book()->section('一', 'a')->section('二', 'b')->output());

        self::assertSame([
            'mimetype',
            'META-INF/container.xml',
            'EPUB/style/base.css',
            'EPUB/xhtml/sec-0001.xhtml',
            'EPUB/xhtml/sec-0002.xhtml',
            'EPUB/xhtml/nav.xhtml',
            'EPUB/package.opf',
        ], \array_keys($files));
        self::assertSame('application/epub+zip', $files['mimetype']);
        self::assertStringContainsString('full-path="EPUB/package.opf"', $files['META-INF/container.xml']);
    }

    public function testPackageDocumentCarriesTheRequiredMetadata(): void
    {
        $opf = ZipReader::files($this->book()->section('一', 'a')->output())['EPUB/package.opf'];
        $xml = new \SimpleXMLElement($opf);
        $xml->registerXPathNamespace('o', 'http://www.idpf.org/2007/opf');
        $xml->registerXPathNamespace('dc', 'http://purl.org/dc/elements/1.1/');
        $values = static function (string $path) use ($xml): array {
            $nodes = $xml->xpath($path);
            self::assertIsArray($nodes, $path);

            return \array_map('strval', $nodes);
        };

        self::assertSame('3.0', (string) $xml['version']);
        self::assertSame([self::ID], $values('//dc:identifier[@id="pub-id"]'));
        self::assertSame(['吾輩は猫である'], $values('//dc:title'));
        self::assertSame(['ja'], $values('//dc:language'));
        self::assertSame(['夏目漱石'], $values('//dc:creator'));
        self::assertSame(['2026-12-06T00:30:00Z'], $values('//o:meta[@property="dcterms:modified"]'));
        self::assertSame(['nav'], $values('//o:item[@id="nav"]/@properties'));
        self::assertSame(['sec-0001'], $values('//o:spine/o:itemref/@idref'));
        self::assertSame(['main'], $values('//o:meta[@refines="#title"][@property="title-type"]'));
        self::assertSame([], $values('//dc:publisher | //dc:date | //dc:description | //dc:source'));
    }

    public function testPublisherSynopsisSourceAndPublicationDateAreRecordedWhenGiven(): void
    {
        $book = new Document(new DocumentInfo(
            '吾輩は猫である',
            'ja',
            author: '夏目漱石',
            identifier: self::ID,
            publisher: '目白書房',
            description: "あらすじ。\n二行目 <b>&</b>",
            source: 'https://example.com/novels/1?a=1&b=2',
            published: new \DateTimeImmutable('1905-01-01T09:00:00+09:00'),
        ), modified: $this->modified());
        $opf = ZipReader::files($book->section('一', 'a')->output())['EPUB/package.opf'];

        self::assertStringContainsString('<dc:publisher>目白書房</dc:publisher>', $opf);
        self::assertStringContainsString('<dc:date>1905-01-01</dc:date>', $opf);
        self::assertStringContainsString("<dc:description>あらすじ。\n二行目 &lt;b&gt;&amp;&lt;/b&gt;</dc:description>", $opf);
        self::assertStringContainsString('<dc:source>https://example.com/novels/1?a=1&amp;b=2</dc:source>', $opf);
    }

    public function testEmptyOptionalMetadataIsRejectedRatherThanWrittenEmpty(): void
    {
        $this->expectException(ValidationException::class);
        new DocumentInfo('t', 'ja', publisher: '  ');
    }

    public function testModifiedTimeIsRecordedInUtc(): void
    {
        // 09:30 in Tokyo is 00:30 UTC; book() passes the Tokyo time.
        $opf = ZipReader::files($this->book()->section('一', 'a')->output())['EPUB/package.opf'];

        self::assertStringContainsString('>2026-12-06T00:30:00Z<', $opf);
    }

    public function testNavigationListsEverySectionInOrder(): void
    {
        $nav = ZipReader::files($this->book()->section('第一話　旅立ち', 'a')->section('第二話 <展開>', 'b')->output())['EPUB/xhtml/nav.xhtml'];

        self::assertStringContainsString('<nav epub:type="toc" id="toc"><ol><li><a href="sec-0001.xhtml">第一話　旅立ち</a></li><li><a href="sec-0002.xhtml">第二話 &lt;展開&gt;</a></li></ol></nav>', $nav);
    }

    public function testEveryLineIsAParagraphAndBlankLinesSurvive(): void
    {
        $xhtml = ZipReader::files($this->book()->section('一', "　吾輩は猫である。\n\n名前は<まだ>&無い。")->output())['EPUB/xhtml/sec-0001.xhtml'];

        self::assertStringContainsString(
            "<h2>一</h2>\n<p>　吾輩は猫である。</p>\n<p class=\"blank\"><br/></p>\n<p>名前は&lt;まだ&gt;&amp;無い。</p>\n",
            $xhtml,
        );
        self::assertStringContainsString('<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" xml:lang="ja" lang="ja">', $xhtml);
        self::assertStringContainsString('<meta name="generator" content="' . Version::generator() . '"/>', $xhtml);
    }

    public function testEveryContentDocumentIsWellFormedXml(): void
    {
        $files = ZipReader::files($this->book()->section('一', "a\x01b\n\xFF")->output());

        foreach ($files as $name => $content) {
            if (\preg_match('/\.(?:xml|xhtml|opf)\z/', $name) !== 1) {
                continue;
            }
            $doc = new \DOMDocument();
            self::assertTrue(@$doc->loadXML($content), "{$name} is not well-formed XML");
        }
    }

    public function testRepairsBadCharactersAndWarnsOncePerSection(): void
    {
        $logger = new RecordingLogger();
        $files = ZipReader::files(
            $this->book($logger)
                ->section("一\x07", "a\x01b\x02c\nok\n\xFFd")
                ->section('二', 'clean')
                ->output(),
        );

        self::assertStringContainsString("<p>abc</p>\n<p>ok</p>\n<p>\u{FFFD}d</p>", $files['EPUB/xhtml/sec-0001.xhtml']);

        $warnings = $logger->at('warning');
        self::assertCount(1, $warnings);
        self::assertSame(3, $warnings[0]['context']['removed']);
        self::assertSame(1, $warnings[0]['context']['replaced']);
        self::assertSame(1, $warnings[0]['context']['first_line']);
        self::assertSame('sec-0001', $warnings[0]['context']['section']);
    }

    public function testAcceptsAnIterableBody(): void
    {
        $lines = (static function (): \Generator {
            yield '一行目';
            yield '';
            yield '三行目';
        })();

        $xhtml = ZipReader::files($this->book()->section('一', $lines)->output())['EPUB/xhtml/sec-0001.xhtml'];

        self::assertStringContainsString("<p>一行目</p>\n<p class=\"blank\"><br/></p>\n<p>三行目</p>", $xhtml);
    }

    public function testSameInputGivesByteIdenticalEpubs(): void
    {
        self::assertSame(
            $this->book()->section('一', "a\nb")->output(),
            $this->book()->section('一', "a\nb")->output(),
        );
    }

    public function testFinalizingWithoutSectionsFails(): void
    {
        try {
            $this->book()->output();
            self::fail('Expected a PackageException.');
        } catch (PackageException $e) {
            self::assertSame(ErrorCode::NO_SECTIONS->value, $e->getErrorCode());
        }
    }

    public function testAddingASectionAfterFinalizingFails(): void
    {
        $book = $this->book()->section('一', 'a');
        $book->finalize();

        try {
            $book->section('二', 'b');
            self::fail('Expected a PackageException.');
        } catch (PackageException $e) {
            self::assertSame(ErrorCode::ALREADY_FINALIZED->value, $e->getErrorCode());
        }
    }

    public function testFinalizeIsIdempotent(): void
    {
        $book = $this->book()->section('一', 'a');
        $book->finalize();

        self::assertSame($book->output(), $book->output());
    }

    public function testEmptySectionTitleIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->book()->section(" \x01 ", 'a');
    }

    public function testMissingIdentifierIsGeneratedAndReported(): void
    {
        $logger = new RecordingLogger();
        $book = new Document(new DocumentInfo('t', 'en'), logger: $logger);

        self::assertMatchesRegularExpression('/\Aurn:uuid:[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $book->identifier());
        self::assertStringContainsString('No identifier given', $logger->at('info')[0]['message']);
    }

    public function testLogsOnlyStartAndFinishForACleanBook(): void
    {
        $logger = new RecordingLogger();
        $book = $this->book($logger);
        for ($i = 1; $i <= 20; $i++) {
            $book->section("第{$i}話", "本文{$i}");
        }
        $book->finalize();

        self::assertCount(2, $logger->records);
    }

    public function testSaveWritesTheSameBytesAsOutput(): void
    {
        $path = \tempnam(\sys_get_temp_dir(), 'mejiroepub');
        self::assertIsString($path);
        try {
            $this->book()->section('一', 'a')->save($path);
            self::assertSame($this->book()->section('一', 'a')->output(), \file_get_contents($path));
        } finally {
            @\unlink($path);
        }
    }

    public function testStreamsIntoAGivenSink(): void
    {
        $sink = \fopen('php://memory', 'w+b');
        self::assertIsResource($sink);
        $book = new Document($this->info(), modified: $this->modified(), sink: $sink);
        $book->section('一', 'a')->finalize();
        \rewind($sink);

        self::assertSame($this->book()->section('一', 'a')->output(), \stream_get_contents($sink));
    }

    public function testOutputIsUnavailableWithASink(): void
    {
        $book = new Document($this->info(), modified: $this->modified(), sink: \fopen('php://memory', 'w+b'));
        $book->section('一', 'a');

        $this->expectException(\LogicException::class);
        $book->output();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidInfo(): iterable
    {
        yield 'empty title' => ['  ', 'ja'];
        yield 'bad language' => ['t', 'Japanese'];
        yield 'empty language' => ['t', ''];
    }

    #[DataProvider('invalidInfo')]
    public function testInvalidMetadataIsRejectedOnConstruction(string $title, string $language): void
    {
        $this->expectException(ValidationException::class);
        new DocumentInfo($title, $language);
    }

    public function testATitleThatRepairsToNothingIsRejected(): void
    {
        $this->expectException(ValidationException::class);
        new Document(new DocumentInfo("\x01\x02", 'ja', identifier: self::ID));
    }

    private function book(?RecordingLogger $logger = null): Document
    {
        return new Document($this->info(), logger: $logger, modified: $this->modified());
    }

    private function info(): DocumentInfo
    {
        return new DocumentInfo('吾輩は猫である', 'ja', author: '夏目漱石', identifier: self::ID);
    }

    private function modified(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-06 09:30:00', new \DateTimeZone('Asia/Tokyo'));
    }
}
