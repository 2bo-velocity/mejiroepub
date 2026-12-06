<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Unit\Archive;

use MejiroEPUB\Archive\StreamingZipWriter;
use MejiroEPUB\Exception\StreamException;
use MejiroEPUB\Stream\SafeStreamWriter;
use MejiroEPUB\Tests\Support\ZipReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StreamingZipWriterTest extends TestCase
{
    private const string MODIFIED = '2026-12-06T09:41:37+00:00';

    public function testMimetypeIsTheFirstEntryStoredWithoutExtraFieldOrDescriptor(): void
    {
        $zip = $this->build(static function (StreamingZipWriter $z): void {
            $z->addStored('mimetype', 'application/epub+zip');
            $z->addDeflated('META-INF/container.xml', '<container/>');
        });

        // The container spec's fixed signature: the literal bytes at offset 30.
        self::assertSame("PK\x03\x04", \substr($zip, 0, 4));
        self::assertSame('mimetypeapplication/epub+zip', \substr($zip, 30, 28));

        $entries = ZipReader::read($zip);
        self::assertSame('mimetype', $entries[0]['name']);
        self::assertSame(0, $entries[0]['offset']);
        self::assertSame(StreamingZipWriter::METHOD_STORED, $entries[0]['method']);
        self::assertSame(0, $entries[0]['flags']);
        self::assertSame(0, $entries[0]['extraLength']);
    }

    public function testStreamedEntriesAreDeflatedWithADataDescriptor(): void
    {
        $zip = $this->build(static function (StreamingZipWriter $z): void {
            $z->addDeflated('a.txt', 'hello');
        });

        $entry = ZipReader::read($zip)[0];
        self::assertSame(StreamingZipWriter::METHOD_DEFLATED, $entry['method']);
        self::assertSame(StreamingZipWriter::FLAG_DATA_DESCRIPTOR, $entry['flags']);
        self::assertSame('hello', $entry['data']);
    }

    public function testAnEntryWrittenInManyChunksRoundTrips(): void
    {
        $chunk = \str_repeat("吾輩は猫である。名前はまだ無い。\n", 1000);
        $zip = $this->build(static function (StreamingZipWriter $z) use ($chunk): void {
            $entry = $z->open('EPUB/big.xhtml');
            for ($i = 0; $i < 20; $i++) {
                $entry->write($chunk);
            }
            $entry->close();
        });

        $files = ZipReader::files($zip);
        self::assertSame(\str_repeat($chunk, 20), $files['EPUB/big.xhtml']);
    }

    public function testAnEmptyEntryIsValid(): void
    {
        $zip = $this->build(static function (StreamingZipWriter $z): void {
            $z->open('empty.txt')->close();
            $z->addStored('empty-stored.txt', '');
        });

        self::assertSame(['empty.txt' => '', 'empty-stored.txt' => ''], ZipReader::files($zip));
    }

    public function testEntriesKeepTheOrderTheyWereWritten(): void
    {
        $zip = $this->build(static function (StreamingZipWriter $z): void {
            $z->addStored('mimetype', 'application/epub+zip');
            $z->addDeflated('c', '3');
            $z->addDeflated('a', '1');
            $z->addDeflated('b', '2');
        });

        self::assertSame(['mimetype', 'c', 'a', 'b'], \array_keys(ZipReader::files($zip)));
    }

    public function testEntriesCarryTheGivenTimestampInDosFormat(): void
    {
        $zip = $this->build(static function (StreamingZipWriter $z): void {
            $z->addStored('mimetype', 'application/epub+zip');
        });

        /** @var array{time: int, date: int} $h */
        $h = \unpack('vtime/vdate', \substr($zip, 10, 4));
        // 09:41:37 → seconds are stored halved (37 >> 1 = 18).
        self::assertSame((9 << 11) | (41 << 5) | 18, $h['time']);
        self::assertSame(((2026 - 1980) << 9) | (12 << 5) | 6, $h['date']);
    }

    public function testSameInputGivesByteIdenticalArchives(): void
    {
        $write = static function (StreamingZipWriter $z): void {
            $z->addStored('mimetype', 'application/epub+zip');
            $z->addDeflated('x', \str_repeat('abc', 500));
        };

        self::assertSame($this->build($write), $this->build($write));
    }

    public function testFinishIsIdempotent(): void
    {
        $out = new SafeStreamWriter(\fopen('php://memory', 'w+b'));
        $zip = new StreamingZipWriter($out, new \DateTimeImmutable(self::MODIFIED));
        $zip->addDeflated('a', 'b');
        $zip->finish();
        $size = $out->getOffset();
        $zip->finish();

        self::assertSame($size, $out->getOffset());
    }

    public function testStartingAnEntryWhileAnotherIsOpenIsRejected(): void
    {
        $zip = new StreamingZipWriter(new SafeStreamWriter(\fopen('php://memory', 'w+b')), new \DateTimeImmutable(self::MODIFIED));
        $zip->open('a');

        $this->expectException(\LogicException::class);
        $zip->open('b');
    }

    public function testFinishingWithAnOpenEntryIsRejected(): void
    {
        $zip = new StreamingZipWriter(new SafeStreamWriter(\fopen('php://memory', 'w+b')), new \DateTimeImmutable(self::MODIFIED));
        $zip->open('a');

        $this->expectException(\LogicException::class);
        $zip->finish();
    }

    public function testWritingAfterFinishIsRejected(): void
    {
        $zip = new StreamingZipWriter(new SafeStreamWriter(\fopen('php://memory', 'w+b')), new \DateTimeImmutable(self::MODIFIED));
        $zip->finish();

        $this->expectException(\LogicException::class);
        $zip->addDeflated('a', 'b');
    }

    public function testDuplicateNamesAreRejected(): void
    {
        $zip = new StreamingZipWriter(new SafeStreamWriter(\fopen('php://memory', 'w+b')), new \DateTimeImmutable(self::MODIFIED));
        $zip->addDeflated('a', 'b');

        $this->expectException(\LogicException::class);
        $zip->addDeflated('a', 'c');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badNames(): iterable
    {
        yield 'absolute' => ['/etc/passwd'];
        yield 'parent' => ['EPUB/../x'];
        yield 'leading parent' => ['../x'];
        yield 'current dir' => ['./x'];
        yield 'non-ASCII' => ['EPUB/章.xhtml'];
        yield 'space' => ['a b'];
        yield 'empty' => [''];
    }

    #[DataProvider('badNames')]
    public function testEntryNamesMustBePlainRelativeAscii(string $name): void
    {
        $zip = new StreamingZipWriter(new SafeStreamWriter(\fopen('php://memory', 'w+b')), new \DateTimeImmutable(self::MODIFIED));

        $this->expectException(\LogicException::class);
        $zip->addDeflated($name, 'x');
    }

    /**
     * @param \Closure(StreamingZipWriter): void $write
     */
    private function build(\Closure $write): string
    {
        $stream = \fopen('php://memory', 'w+b');
        self::assertIsResource($stream);
        $zip = new StreamingZipWriter(new SafeStreamWriter($stream), new \DateTimeImmutable(self::MODIFIED));
        $write($zip);
        $zip->finish();
        \rewind($stream);

        return (string) \stream_get_contents($stream);
    }

    public function testStoredStreamFailsWhenTheSourceDiffersFromItsMeasurement(): void
    {
        $out = \fopen('php://memory', 'w+b');
        self::assertIsResource($out);
        $zip = new StreamingZipWriter(new SafeStreamWriter($out), new \DateTimeImmutable('2026-01-01T00:00:00Z'));
        $source = \fopen('php://memory', 'w+b');
        self::assertIsResource($source);
        \fwrite($source, 'changed');
        \rewind($source);

        $this->expectException(StreamException::class);
        $this->expectExceptionMessage('ME-SIO-3002');
        $zip->addStoredStream('a.bin', $source, 7, \crc32('original'), 'a.bin');
    }

    public function testStoredStreamCopiesInChunksWithSizesUpFront(): void
    {
        $out = \fopen('php://memory', 'w+b');
        self::assertIsResource($out);
        $zip = new StreamingZipWriter(new SafeStreamWriter($out), new \DateTimeImmutable('2026-01-01T00:00:00Z'));
        $data = \random_bytes(200_000);
        $source = \fopen('php://memory', 'w+b');
        self::assertIsResource($source);
        \fwrite($source, $data);
        \rewind($source);

        $zip->addStoredStream('big.bin', $source, \strlen($data), \crc32($data), 'big.bin');
        $zip->finish();
        \rewind($out);
        $entry = ZipReader::read((string) \stream_get_contents($out))[0];

        self::assertSame([0, 0, $data], [$entry['method'], $entry['flags'], $entry['data']]);
    }
}
