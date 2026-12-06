<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Integration;

use MejiroEPUB\Document;
use MejiroEPUB\DocumentInfo;
use MejiroEPUB\ReadingDirection;
use MejiroEPUB\Style\LatinInVertical;
use MejiroEPUB\Style\StyleOptions;
use MejiroEPUB\Text\FootnoteNumbering;
use MejiroEPUB\Text\FootnoteStyle;
use MejiroEPUB\Text\Notation;
use MejiroEPUB\Text\Paragraph;
use MejiroEPUB\Text\WritingMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Validates generated publications with EPUBCheck, the W3C/DAISY reference
 * validator, with warnings treated as failures — the checks that matter are
 * the ones stores and reading systems act on, and several of those are
 * warnings. Our own tests can only confirm we wrote what we meant to; this
 * confirms what we meant is a valid EPUB 3.
 *
 * Self-skips unless the EPUBCHECK_JAR environment variable points at the jar
 * (the test Docker image sets it). The library itself never reads the
 * environment; only this test harness does.
 */
final class EpubCheckTest extends TestCase
{
    private const string MEJIRO_MANUSCRIPT = "[はじめに]{.subhead}\n"
        . "　**MejiroEPUB** は[MejiroPDF](https://mejiropdf.com)と同じ原稿((記法は MejiroPDF の `TextTokenizer` と同じ。))から本を作る。\n"
        . "　|漢字《かんじ》・{東京|とうきょう}・《《傍点》》・^24^時間・*斜体*・~~取消~~・==蛍光==・[赤]{color=#C00 bg=#FFF .underline}。\n"
        . "[注の中のリンク]{.keepnext}\n"
        . "　参照((詳しくは[連絡先](mailto:a@example.com)へ。))と[リンクの中((注))](https://example.com)と\\*星\\*。\n"
        . "\n"
        . "　使えない記法：[大]{size=20pt}・[x](javascript:alert(1))。";

    private const string ID = 'urn:uuid:0b3e5c0a-6d0b-4b8e-9c55-1f0b4f2d8e11';

    /**
     * @return iterable<string, array{\Closure(): Document}>
     */
    public static function publications(): iterable
    {
        yield 'minimal' => [static fn (): Document => (new Document(new DocumentInfo('Hello', 'en', identifier: self::ID)))
            ->section('Chapter 1', 'Hello, world.')];

        yield 'japanese novel with blank lines and markup characters' => [static function (): Document {
            $book = new Document(new DocumentInfo('吾輩は猫である', 'ja', author: '夏目漱石', identifier: self::ID, publisher: '青空文庫', description: "あらすじ。\n二行目。", source: 'https://www.aozora.gr.jp/cards/000148/card789.html', published: new \DateTimeImmutable('1905-01-01')));
            $book->section('一', "　吾輩は猫である。名前はまだ無い。\n\n　どこで生れたかとんと見当がつかぬ。<>&\"'\n\\(^o^)/ ＊＊＊ *強調* ((かな))");
            $book->section('二', ['　二話目。', '', '　空行の後。']);

            return $book;
        }];

        yield 'vertical novel with every notation' => [static function (): Document {
            $book = new Document(
                new DocumentInfo('縦書きの物語', 'ja', author: '目白', identifier: self::ID),
                writingMode: WritingMode::VERTICAL_RL,
                notation: Notation::novel(),
            );
            $book->section('第1話　｜旅立《たびだ》ち', "　｜彼女《かのじょ》は《《静かに》》東京（とうきょう）の扉を開いた。\n\n　【MejiroEPUB】（めじろ）で12時34分、漢字((かんじ))と漢字（（かんじ））。\n　第123話、第1話。");
            $book->section('第2話', [
                Paragraph::of()->text('西暦')->tcy('20')->text('世紀の')->ruby('東京', 'とうきょう')->emphasis('物語'),
                Paragraph::blank(),
                '　！？　（括弧）「鉤括弧」ー長音――ダッシュ……三点。',
            ]);

            return $book;
        }];

        yield 'horizontal with forced right-to-left pages' => [static fn (): Document => (new Document(
            new DocumentInfo('横書き', 'ja', identifier: self::ID),
            direction: ReadingDirection::RIGHT_TO_LEFT,
            notation: Notation::novel(),
        ))->section('一', '｜漢字《かんじ》と《《傍点》》。12時。')];

        yield 'vertical novel with cover, illustrations and style options' => [static function (): Document {
            $images = __DIR__ . '/../Fixtures/images';
            $book = new Document(
                new DocumentInfo('挿絵入りの物語', 'ja', author: '目白', identifier: self::ID),
                writingMode: WritingMode::VERTICAL_RL,
                notation: Notation::novel(),
                style: new StyleOptions(latinInVertical: LatinInVertical::UPRIGHT, lineHeight: 1.8),
            );
            $book->cover("{$images}/cover.jpg", alt: '表紙');
            $wide = $book->image("{$images}/wide.png", alt: '横長の挿絵');
            $tall = $book->image("{$images}/tall.gif", alt: '縦長の挿絵');
            $square = $book->image("{$images}/square.webp");
            $book->section('第1話', ['　｜旅立《たびだ》ちの朝、ABCと12時。', $wide, '　続き。', $tall]);
            $book->section('第2話', [$square, '　《《終わり》》。']);

            return $book;
        }];

        yield 'horizontal with a cover' => [static function (): Document {
            $book = new Document(new DocumentInfo('Cover', 'en', identifier: self::ID));
            $book->cover(__DIR__ . '/../Fixtures/images/wide.png');

            return $book->section('Chapter 1', 'Hello.');
        }];

        yield 'repaired control characters and broken UTF-8' => [static fn (): Document => (new Document(new DocumentInfo("壊れた\x01題", 'ja', identifier: self::ID)))
            ->section("第\x02一話", "制御\x00文字\x1Fと\x7F壊れた\xFF\xFEバイト")];

        yield 'mejiro notation with footnotes, vertical' => [static function (): Document {
            $book = new Document(new DocumentInfo('目白の本', 'ja', identifier: self::ID), writingMode: WritingMode::VERTICAL_RL, notation: Notation::mejiro());
            $book->section('第一章((章題の注は落ちる))', self::MEJIRO_MANUSCRIPT);
            $book->section('第二章', [Paragraph::of()->text('組み立てた段落')->footnote('二章の注'), self::MEJIRO_MANUSCRIPT]);

            return $book;
        }];

        yield 'mejiro notation with footnotes per section, horizontal' => [static function (): Document {
            $book = new Document(new DocumentInfo('Mejiro', 'en', identifier: self::ID), notation: Notation::mejiro(), footnoteStyle: new FootnoteStyle(FootnoteNumbering::PER_SECTION));
            $book->section('One', self::MEJIRO_MANUSCRIPT);
            $book->section('Two', "A note((with **markup**)) and [a link](https://example.com).");

            return $book;
        }];

        yield 'many sections' => [static function (): Document {
            $book = new Document(new DocumentInfo('長期連載', 'ja', identifier: self::ID));
            for ($i = 1; $i <= 300; $i++) {
                $book->section("第{$i}話", "　第{$i}話の本文。\n\n　続き。");
            }

            return $book;
        }];

        yield 'one long section' => [static function (): Document {
            $book = new Document(new DocumentInfo('長い一話', 'ja', identifier: self::ID));
            $book->section('一', (static function (): \Generator {
                for ($i = 0; $i < 20_000; $i++) {
                    yield "　{$i}行目。吾輩は猫である。名前はまだ無い。";
                }
            })());

            return $book;
        }];
    }

    /**
     * @param \Closure(): Document $make
     */
    #[DataProvider('publications')]
    public function testPublicationPassesEpubCheckWithoutWarnings(\Closure $make): void
    {
        $jar = \getenv('EPUBCHECK_JAR');
        if (!\is_string($jar) || $jar === '' || !\is_file($jar)) {
            self::markTestSkipped('EPUBCHECK_JAR is not set; run the suite in the test Docker image.');
        }

        $path = \sys_get_temp_dir() . '/mejiroepub-check-' . \bin2hex(\random_bytes(6)) . '.epub';
        try {
            $make()->save($path);

            $command = \sprintf('java -jar %s --failonwarnings %s 2>&1', \escapeshellarg($jar), \escapeshellarg($path));
            \exec($command, $output, $status);

            self::assertSame(0, $status, "EPUBCheck rejected the publication:\n" . \implode("\n", $output));
        } finally {
            @\unlink($path);
        }
    }
}
