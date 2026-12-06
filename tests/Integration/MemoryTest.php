<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Integration;

use MejiroEPUB\Document;
use MejiroEPUB\DocumentInfo;
use MejiroEPUB\Text\Notation;
use MejiroEPUB\Text\Paragraph;
use MejiroEPUB\Text\WritingMode;
use PHPUnit\Framework\TestCase;

/**
 * The library's central promise, measured: memory does not follow the length
 * of the book. Same bound as MejiroPDF's DocumentFlowMemoryTest — eight times
 * the input must cost less than twice the peak. Anything that holds the text
 * (a section's markup, its lines, a copy of the body, an image's bytes) shows
 * up as a multiple; allocator noise does not.
 *
 * Output goes to a file sink, so what is measured is the library and not the
 * buffer it writes into (php://temp keeps its first 2 MB in memory).
 *
 * Bytes are measured from just before the work, after the input exists: a
 * string body is the caller's memory, and what matters is that the library
 * makes no copy of it in proportion to its size. (One line is one paragraph
 * and is handled whole, so the bound is the longest line, not the book.)
 */
final class MemoryTest extends TestCase
{
    private const string LINE = '　｜吾輩《わがはい》は猫である。名前はまだ無い。どこで生れたかとんと見当（けんとう）がつかぬ。'
        . '何でも薄暗いじめじめした所で《《ニャーニャー》》泣いていた事だけは記憶している。12時34分。';

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @\unlink($file);
        }
    }

    public function testEightTimesTheLinesInOneSectionDoesNotCostMoreMemory(): void
    {
        $this->assertFlat(
            function (int $scale): int {
                // Built before measuring starts: the string is the caller's.
                $body = \implode("\n", \array_fill(0, 2_000 * $scale, self::LINE));

                return $this->peak(static fn (Document $book): Document => $book->section('一', $body));
            },
            'lines of one string-bodied section',
        );
    }

    public function testEightTimesTheLinesFromAGeneratorDoesNotCostMoreMemory(): void
    {
        $this->assertFlat(
            fn (int $scale): int => $this->peak(static function (Document $book) use ($scale): void {
                $book->section('一', (static function () use ($scale): \Generator {
                    for ($i = 0; $i < 2_000 * $scale; $i++) {
                        yield $i % 3 === 0 ? Paragraph::of()->text('　')->ruby('吾輩', 'わがはい')->tcy('12') : self::LINE;
                    }
                })());
            }),
            'lines yielded by a generator',
        );
    }

    public function testEightTimesTheImageBytesDoesNotCostMoreMemory(): void
    {
        $this->assertFlat(
            fn (int $scale): int => $this->peak(function (Document $book) use ($scale): void {
                $image = $book->image($this->pngOfSize(2_000_000 * $scale));
                $book->section('一', ['挿絵', $image]);
            }),
            'bytes of one image',
        );
    }

    /**
     * Sections are the one thing the library keeps: a manifest entry, a ZIP
     * central-directory entry and a name each, because the navigation document
     * and the package document list every section and are written last.
     * What it must not keep is their text. Each section here carries ~40 KB of
     * body; were any of it retained, the growth per section would be that.
     */
    public function testEachSectionCostsAFixedSmallAmountWhateverItsLength(): void
    {
        $body = \implode("\n", \array_fill(0, 200, self::LINE));
        $measure = fn (int $sections): int => $this->peak(static function (Document $book) use ($sections, $body): void {
            for ($i = 1; $i <= $sections; $i++) {
                $book->section("第{$i}話", $body);
            }
        });

        $few = $measure(100);
        $many = $measure(800);
        $perSection = ($many - $few) / 700;

        self::assertLessThan(
            4096,
            $perSection,
            \sprintf('Each section should cost about 1 KB, not its text: %.0f bytes per section (%.2f MB for 100, %.2f MB for 800).', $perSection, $few / 1048576, $many / 1048576),
        );
    }

    /**
     * @param \Closure(int): int $peakAt
     */
    private function assertFlat(\Closure $peakAt, string $what): void
    {
        $small = $peakAt(1);
        $large = $peakAt(8);

        self::assertLessThan(
            $small * 2.0,
            $large,
            \sprintf('Memory should not follow the %s: %.2f MB at 1x, %.2f MB at 8x.', $what, $small / 1048576, $large / 1048576),
        );
    }

    /**
     * Peak bytes allocated by building and finalizing one book.
     *
     * @param \Closure(Document): mixed $build
     */
    private function peak(\Closure $build): int
    {
        $path = $this->tempFile('.epub');
        $sink = \fopen($path, 'wb');
        self::assertIsResource($sink);

        $book = new Document(
            new DocumentInfo('計測', 'ja', identifier: 'urn:uuid:9d8c7b6a-5f4e-4d3c-8b2a-1f0e9d8c7b6a'),
            writingMode: WritingMode::VERTICAL_RL,
            notation: Notation::novel(),
            modified: new \DateTimeImmutable('2026-12-06T00:00:00Z'),
            sink: $sink,
        );

        \gc_collect_cycles();
        \memory_reset_peak_usage();
        $before = \memory_get_usage();

        $build($book);
        $book->finalize();

        $peak = \memory_get_peak_usage() - $before;
        \fclose($sink);
        self::assertGreaterThan(0, (int) \filesize($path));


        return $peak;
    }

    /**
     * A PNG whose header is valid and whose data is padding: enough for the
     * library (which reads the header and copies the bytes) and cheap to make.
     */
    private function pngOfSize(int $bytes): string
    {
        $chunk = static fn (string $type, string $data): string => \pack('N', \strlen($data)) . $type . $data . \pack('N', \crc32($type . $data));

        $path = $this->tempFile('.png');
        $file = \fopen($path, 'wb');
        self::assertIsResource($file);
        \fwrite($file, "\x89PNG\r\n\x1A\n" . $chunk('IHDR', \pack('NNCCCCC', 640, 480, 8, 2, 0, 0, 0)));
        $block = \str_repeat("\x5A", 1 << 20);
        for ($written = 0; $written < $bytes; $written += \strlen($block)) {
            \fwrite($file, $chunk('teXt', $block));
        }
        \fwrite($file, $chunk('IEND', ''));
        \fclose($file);

        return $path;
    }

    private function tempFile(string $suffix): string
    {
        $path = \sys_get_temp_dir() . '/mejiroepub-mem-' . \bin2hex(\random_bytes(6)) . $suffix;
        $this->files[] = $path;

        return $path;
    }
}
