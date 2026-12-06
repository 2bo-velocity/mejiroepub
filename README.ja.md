# MejiroEPUB

PHP 8.3+ 向けの、ストリーム指向でメモリ効率のよい EPUB 3 生成エンジンです。

> English: [README.md](./README.md)

長い日本語の文章を公開するサイト——とりわけ小説投稿サイト——が、作品まるごとの EPUB を
読者に渡すために作りました。サイトがすでに保存している原稿から、縦書き・ルビ・傍点・縦中横の
EPUB を作ります。

> 状態: **0.x**。マイナーバージョンの間で API が変わることがあります。変更はリリースノートに明記します。

## 動作要件

- PHP **8.3 以上**（64bit）
- ext-mbstring / ext-xmlwriter / ext-zlib / ext-hash
- `psr/log`（インターフェースのみ。ロギングの仕組みは同梱しません）

## インストール

```bash
composer require 2bo-velocity/mejiroepub
```

## 使い方

```php
use MejiroEPUB\Document;
use MejiroEPUB\DocumentInfo;
use MejiroEPUB\Text\Notation;
use MejiroEPUB\Text\WritingMode;

$book = new Document(
    new DocumentInfo(
        title: '吾輩は猫である',
        language: 'ja',
        author: '夏目漱石',
        publisher: 'サイト名',
        // 作り直しても同じ本として扱われるよう、変わらない値を渡す
        identifier: 'https://example.com/novels/42',
    ),
    writingMode: WritingMode::VERTICAL_RL,   // 縦書き。ページは右から左へめくる
    notation: Notation::novel(),             // ｜漢字《かんじ》・《《傍点》》 など
);

$book->cover('/path/to/cover.jpg', alt: '表紙');
$book->section('一', "　｜吾輩《わがはい》は猫である。名前はまだ無い。");
$book->section('二', $rowsFromTheDatabase);  // 行を返すものなら何でもよい

$book->save('neko.epub');                    // ->output() やストリームへの出力も可
```

[`examples/hello.php`](examples/hello.php)（縦書き小説）と
[`examples/notes.php`](examples/notes.php)（脚注のある横書き）もご覧ください。

## できること

- **メモリが本の長さに比例しません。** 節は渡された時点で ZIP へ書き出し、手元には目次の 1 行だけを
  残します。132 話・55 万字の連載作品を約 0.1 秒、ピーク 1 MB 未満で生成します。テストでも
  「本文 8 倍でメモリ 2 倍未満」を守らせています。
- **構造上正しい EPUB。** テストで作る出版物はすべて [EPUBCheck](https://github.com/w3c/epubcheck)
  に、警告も失敗とみなして通しています。
- **3 つの記法**（1 行が 1 段落）:
  - `Notation::novel()` … 小説投稿サイトのルビ・傍点記法（`｜漢字《かんじ》`・`【親】（ルビ）`・
    `漢字（かんじ）`・`《《傍点》》`）
  - `Notation::mejiro()` … [MejiroPDF](https://mejiropdf.com) のインライン記法。1 つの原稿から PDF と
    EPUB の両方を作れます（`**太字**`・`[リンク](https://…)`・`((脚注))`・`[小見出し]{.subhead}`・`^24^` など）
  - `Notation::plain()` … 記法を解釈しません
  - 部品から段落を組み立てることもできます（記法として再解釈されません）:
    `Paragraph::of()->text('…')->ruby('東京', 'とうきょう')->footnote('…')`
- **リーダーが理解できる日本語組版**: `page-progression-direction="rtl"` の縦書き、括弧の
  フォールバック付きルビ、ゴマ傍点、2 桁数字の自動縦中横、EPUB 3 の `noteref`/`footnote` による
  脚注（対応リーダーではポップアップ表示）。
- **安定したエラーコードで即座に失敗します**（`ME-VAL-1001`・`ME-IMG-5002` など。`context` 配列付き）。
  回復できる問題（対応していない属性、リンクにできないスキームなど）は文章を残したまま、
  PSR-3 ロガーへ 1 冊につき 1 回だけ報告します。
- **信頼できない文章をそのまま渡せます。** マークアップはエスケープし、制御文字と壊れた UTF-8 は
  取り除き、リンクは http・https・mailto に限り、スタイルの値は属性へ入れる前に検証します。

## できないこと

- 既存の EPUB の読み込み・編集
- 固定レイアウト（コミック）の EPUB
- EPUB 2（出力は EPUB 3 です）

## 寄稿とサポート

**プルリクエストは受け付けていません**（理由は [CONTRIBUTING.md](./CONTRIBUTING.md)）。
**不具合報告は歓迎します**。[Issues](../../issues) へお寄せください。サポートのお約束はありません。

## ライセンス

[AGPL-3.0-or-later](./LICENSE)。Copyright (C) 2026 Yusuke Tsubonoue.

**生成した EPUB について。** 本に書き込む文章はあなたのものであり、ライブラリのライセンスは及びません。
ただ、ライブラリから 1 つだけ全ての本に入るものがあります。ベースのスタイルシートです。
「このスタイルシートは、それが入った本にも、その読者にも AGPL の義務を課さない」という例外条項を
付けることを検討しています。付ける場合は許可を広げる方向なので、今の使い方が後から問題になることはありません。
