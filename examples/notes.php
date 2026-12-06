<?php

declare(strict_types=1);

/**
 * A horizontal technical text written in MejiroPDF's notation — the same
 * manuscript MejiroPDF typesets — with footnotes, links and subheadings.
 *
 *     php examples/notes.php   # writes examples/notes.epub
 */

require __DIR__ . '/../vendor/autoload.php';

use MejiroEPUB\Document;
use MejiroEPUB\DocumentInfo;
use MejiroEPUB\Text\FootnoteStyle;
use MejiroEPUB\Text\Notation;

$book = new Document(
    new DocumentInfo(
        title: 'ストリームで組む',
        language: 'ja',
        author: '目白 太郎',
        identifier: 'urn:uuid:3b9f1e2d-6c4a-4f8e-a1d7-5e2c9b0a7f13',
    ),
    // MejiroPDF's notation: **bold**, [link](url), ((footnote)), [x]{.subhead} …
    notation: Notation::mejiro(),
    // Notes are numbered through the whole book, as MejiroPDF numbers them.
    // FootnoteStyle(FootnoteNumbering::PER_SECTION) starts each chapter at 1.
    footnoteStyle: new FootnoteStyle(),
);

$book->section('第1章　なぜストリームか', <<<'TEXT'
    [メモリはページ数に比例しない]{.subhead}
    　**MejiroEPUB** は、節を書いた瞬間に ZIP へ流し込み、手元には目次の 1 行だけを残す((節ごとに約 1 KB。本文の長さには依らない。))。
    　同じ考え方は[MejiroPDF](https://mejiropdf.com)にもある。|組版《くみはん》の重い仕事は先に済ませ、出力は書き捨てる。
    [脚注の置き場所]{.subhead}
    　EPUB では脚注を節の末尾に置く。Apple Books や Kobo は==ポップアップ==で開き((リーダーは `epub:type="noteref"` を見て判断する。))、それ以外のリーダーは章末に並べて表示する。
    TEXT);

$book->section('第2章　使えない記法', <<<'TEXT'
    　[大きな字]{size=20pt}のような固定サイズは、読者が選んだ文字サイズを上書きしてしまうので書き出さない（字そのものは残り、警告が 1 回出る）。
    　[ここを押す](javascript:alert(1))のように http / https / mailto 以外を指すリンクは、リンクにせず書いたとおりの文字で出す((本文を黙って消さないため。))。
    TEXT);

$book->save(__DIR__ . '/notes.epub');

echo "Wrote examples/notes.epub\n";
