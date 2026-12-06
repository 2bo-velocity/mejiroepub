<?php

declare(strict_types=1);

/**
 * A vertical novel in a few calls: web-novel notation in, EPUB 3 out.
 *
 *     php examples/hello.php   # writes examples/hello.epub
 */

require __DIR__ . '/../vendor/autoload.php';

use MejiroEPUB\Document;
use MejiroEPUB\DocumentInfo;
use MejiroEPUB\Text\Notation;
use MejiroEPUB\Text\Paragraph;
use MejiroEPUB\Text\WritingMode;

$book = new Document(
    new DocumentInfo(
        title: '吾輩は猫である',
        language: 'ja',
        author: '夏目漱石',
        // A stable identifier lets reading systems recognise a regenerated
        // file as the same book. Derive it from your own record id.
        identifier: 'urn:uuid:5d7d2c1e-3f4a-4b6c-8d9e-0a1b2c3d4e5f',
    ),
    // Vertical text; pages then turn right to left without being told.
    writingMode: WritingMode::VERTICAL_RL,
    // Read ruby and emphasis the way web-novel sites write them.
    notation: Notation::novel(),
);

// The cover goes first: the output is a stream, and the cover page opens the book.
$book->cover(__DIR__ . '/../tests/Fixtures/images/cover.jpg', alt: '表紙');

// Images are written when given and placed by yielding them in a body.
$illustration = $book->image(__DIR__ . '/../tests/Fixtures/images/wide.png', alt: '挿絵');

$book->section('一', <<<'TEXT'
　｜吾輩《わがはい》は猫である。名前はまだ無い。

　どこで生れたかとんと見当（けんとう）がつかぬ。何でも薄暗いじめじめした所で《《ニャーニャー》》泣いていた事だけは記憶している。
TEXT);

// A body may also be any iterable — a generator reading rows from a database
// keeps only the current line in memory — and may mix strings with
// paragraphs built from parts, which are never reinterpreted as notation.
$book->section('二', (static function () use ($illustration): Generator {
    yield '　吾輩はここで始めて人間というものを見た。';
    yield $illustration;
    yield Paragraph::of()->text('　それは')->tcy('12')->text('月のことで、')->ruby('書生', 'しょせい')->text('という人間であった。');
})());

$book->save(__DIR__ . '/hello.epub');

echo 'Wrote ' . __DIR__ . "/hello.epub\n";
