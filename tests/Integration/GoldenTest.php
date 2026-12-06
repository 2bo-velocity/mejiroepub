<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Integration;

use MejiroEPUB\Document;
use MejiroEPUB\DocumentInfo;
use MejiroEPUB\Style\LatinInVertical;
use MejiroEPUB\Style\StyleOptions;
use MejiroEPUB\Tests\Support\ZipReader;
use MejiroEPUB\Text\FootnoteStyle;
use MejiroEPUB\Text\Notation;
use MejiroEPUB\Text\Paragraph;
use MejiroEPUB\Text\WritingMode;
use MejiroEPUB\Version;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Golden comparison: fixed input, fixed `modified` and identifier, and the
 * output must not change by a byte — any change to the markup, the package
 * documents or the stylesheet shows up here as a readable diff.
 *
 * What is compared is the archive's *content*, not its compressed bytes:
 * entry order, name, method, flags, size and CRC-32 of every entry
 * (`entries.txt`), and the text of every text entry, kept as files under
 * tests/Fixtures/golden/<case>/. Deflate output is not part of the contract
 * — zlib and zlib-ng compress the same input differently, and the golden
 * would otherwise fail on a distribution that ships the other — while the
 * CRC of the uncompressed bytes still pins every entry, images included.
 * That the same input gives the same archive bytes on one machine is checked
 * separately (DocumentTest).
 *
 * After a deliberate change, regenerate and review the diff:
 *
 *     MEJIROEPUB_UPDATE_GOLDEN=1 vendor/bin/phpunit --filter GoldenTest
 */
final class GoldenTest extends TestCase
{
    private const string GOLDEN = __DIR__ . '/../Fixtures/golden';
    private const string IMAGES = __DIR__ . '/../Fixtures/images';
    private const string ID = 'urn:uuid:7e2d4c6a-1b3f-4a5e-9c8d-0f1e2d3c4b5a';
    private const string TEXT_ENTRY = '/(?:^mimetype|\.(?:xml|xhtml|opf|css))\z/';

    /**
     * @return iterable<string, array{string, \Closure(): Document}>
     */
    public static function publications(): iterable
    {
        yield 'vertical-novel' => ['vertical-novel', static function (): Document {
            $book = new Document(
                new DocumentInfo(
                    '目白の物語',
                    'ja',
                    author: '目白 太郎',
                    identifier: self::ID,
                    publisher: '目白書房',
                    description: '目白が旅に出る話。',
                    source: 'https://example.com/novels/42',
                    published: new \DateTimeImmutable('2026-04-01'),
                ),
                writingMode: WritingMode::VERTICAL_RL,
                notation: Notation::novel(),
                style: new StyleOptions(latinInVertical: LatinInVertical::UPRIGHT, lineHeight: 1.75),
                modified: new \DateTimeImmutable('2026-12-06T09:30:00+09:00'),
            );
            $book->cover(self::IMAGES . '/cover.jpg', alt: '表紙');
            $map = $book->image(self::IMAGES . '/wide.png', alt: '王都の<地図>');
            $book->section('第1話　｜旅立《たびだ》ち', \implode("\n", [
                '　｜彼女《かのじょ》は《《静かに》》東京（とうきょう）の扉を開いた。',
                '',
                '　【MejiroEPUB】（めじろ）で12時34分、漢字((かんじ))と漢字（（かんじ））。第123話、第1話。',
                '　括弧のまま 東京 （とうきょう）、\\(^o^)/ ＊＊＊ *強調* <b>&amp;</b>',
            ]));
            $book->section('第2話', [
                Paragraph::of()->text('　西暦')->tcy('20')->text('世紀の')->ruby('東京', 'とうきょう')->emphasis('物語')->text('《《そのまま》》'),
                $map,
                Paragraph::blank(),
                "　制御\x01文字と壊れた\xFFバイト。",
            ]);

            return $book;
        }];

        yield 'mejiro-notation' => ['mejiro-notation', static function (): Document {
            $book = new Document(
                new DocumentInfo('目白の技術書', 'ja', identifier: self::ID),
                notation: Notation::mejiro(),
                footnoteStyle: new FootnoteStyle(),
                modified: new \DateTimeImmutable('2026-12-06T12:00:00+09:00'),
            );
            $book->section('第1章((題の注))　**導入**', \implode("\n", [
                '[はじめに]{.subhead}',
                '**太字**と*斜体*、~~取消~~と==蛍光==、|漢字《かんじ》と{東京|とうきょう}、《《傍点》》、^12^。',
                '[MejiroPDF](https://mejiropdf.com)((リンクは http / https / mailto のみ))と[危険](javascript:x)。',
                '[色]{.bold color=#C00 bg=#FFFFEE}[大]{size=20pt}[昔]{.dropcap}\\*エスケープ\\*',
                '[続く]{.keepnext}',
                '',
                '[リンク((内側の注))](mailto:a@example.com)',
            ]));
            $book->section('第2章', [Paragraph::of()->text('通し番号')->footnote('三つ目の注')]);

            return $book;
        }];

        yield 'horizontal-plain' => ['horizontal-plain', static fn (): Document => (new Document(
            new DocumentInfo('Plain', 'en', identifier: self::ID),
            modified: new \DateTimeImmutable('2026-12-06T00:00:00Z'),
        ))->section('Chapter 1', "Nothing here is markup: ｜漢字《かんじ》 **bold** 12.\n\nThe end.")];
    }

    /**
     * @param \Closure(): Document $make
     */
    #[DataProvider('publications')]
    public function testOutputMatchesTheGolden(string $case, \Closure $make): void
    {
        $actual = self::canonical($make()->output());
        $dir = self::GOLDEN . "/{$case}";

        if (\getenv('MEJIROEPUB_UPDATE_GOLDEN') === '1') {
            self::write($dir, $actual);
            self::markTestIncomplete("Golden '{$case}' regenerated; review the diff and commit it.");
        }

        self::assertDirectoryExists($dir, "No golden for '{$case}'; generate it with MEJIROEPUB_UPDATE_GOLDEN=1.");
        self::assertSame(self::read($dir), $actual);
    }

    /**
     * @return array<string, string> Relative file => content; "entries.txt" lists every entry.
     */
    private static function canonical(string $zip): array
    {
        $files = [];
        $listing = '';
        foreach (ZipReader::read($zip) as $entry) {
            [$size, $crc] = [$entry['size'], $entry['crc']];
            if (\preg_match(self::TEXT_ENTRY, $entry['name']) === 1) {
                // The generator stamp changes with every release; the golden
                // should change when the output does, not when the version does.
                // The size and CRC are of the same stamped-out text, or the
                // listing would still move with the version.
                $text = \str_replace(Version::generator(), 'MejiroEPUB {VERSION}', $entry['data']);
                $files["files/{$entry['name']}"] = $text;
                [$size, $crc] = [\strlen($text), \crc32($text)];
            }
            $listing .= \sprintf(
                "%s\tmethod=%d\tflags=%d\tsize=%d\tcrc=%08x\n",
                $entry['name'],
                $entry['method'],
                $entry['flags'],
                $size,
                $crc,
            );
        }
        $files['entries.txt'] = $listing;
        \ksort($files);

        return $files;
    }

    /**
     * @param array<string, string> $files
     */
    private static function write(string $dir, array $files): void
    {
        if (\is_dir($dir)) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $item) {
                \assert($item instanceof \SplFileInfo);
                $item->isDir() ? \rmdir($item->getPathname()) : \unlink($item->getPathname());
            }
        }
        foreach ($files as $name => $content) {
            $path = "{$dir}/{$name}";
            if (!\is_dir(\dirname($path))) {
                \mkdir(\dirname($path), 0o777, true);
            }
            \file_put_contents($path, $content);
        }
    }

    /**
     * @return array<string, string>
     */
    private static function read(string $dir): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            \assert($item instanceof \SplFileInfo);
            $files[\substr($item->getPathname(), \strlen($dir) + 1)] = (string) \file_get_contents($item->getPathname());
        }
        \ksort($files);

        return $files;
    }
}
