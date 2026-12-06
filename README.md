# MejiroEPUB

A modern, stream-first, and memory-efficient EPUB 3 generation engine for PHP 8.3+.

> 日本語: [README.ja.md](./README.ja.md)

Built for sites that publish long-form Japanese text — web-novel sites above
all — and need to hand readers an EPUB of a whole work: vertical writing, ruby,
emphasis dots and upright digits, from the manuscript the site already stores.

> Status: **0.x**. The API may still change between minor versions; each
> change is listed in the release notes.

## Requirements

- PHP **8.3+**, 64-bit
- ext-mbstring, ext-xmlwriter, ext-zlib, ext-hash
- `psr/log` (interfaces only — the library ships no logging framework)

## Install

```bash
composer require 2bo-velocity/mejiroepub
```

## Quick start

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
        // Stable across regenerations, so readers see the same book.
        identifier: 'https://example.com/novels/42',
    ),
    writingMode: WritingMode::VERTICAL_RL,   // pages then turn right to left
    notation: Notation::novel(),             // ｜漢字《かんじ》, 《《傍点》》 …
);

$book->cover('/path/to/cover.jpg', alt: '表紙');
$book->section('一', "　｜吾輩《わがはい》は猫である。名前はまだ無い。");
$book->section('二', $rowsFromTheDatabase);  // any iterable of lines

$book->save('neko.epub');                    // or ->output(), or a stream sink
```

See [`examples/hello.php`](examples/hello.php) (a vertical novel) and
[`examples/notes.php`](examples/notes.php) (horizontal text with footnotes).

## What it does

- **Memory does not follow the length of the book.** Each section is written
  into the ZIP as soon as it is given and only its table-of-contents entry is
  kept. A 132-chapter, 550,000-character serial is built in about 0.1 s with a
  peak under 1 MB, and the test suite holds the library to that: eight times
  the text must cost less than twice the memory.
- **Valid by construction.** Every test publication is checked with
  [EPUBCheck](https://github.com/w3c/epubcheck) with warnings treated as
  failures.
- **Three notations**, one line per paragraph:
  - `Notation::novel()` — the ruby and emphasis syntax of Japanese web-novel
    sites (`｜漢字《かんじ》`, `【親】（ルビ）`, `漢字（かんじ）`, `《《傍点》》`).
  - `Notation::mejiro()` — the inline syntax of
    [MejiroPDF](https://mejiropdf.com), so one manuscript gives both a PDF and an
    EPUB: `**bold**`, `[link](https://…)`, `((footnote))`,
    `[text]{.subhead}`, `^24^` and more.
  - `Notation::plain()` — nothing is markup.
  - Or build a paragraph from parts, which is never reinterpreted:
    `Paragraph::of()->text('…')->ruby('東京', 'とうきょう')->footnote('…')`.
- **Japanese typesetting the reader understands**: vertical writing with
  `page-progression-direction="rtl"`, ruby with fallback parentheses, sesame
  emphasis dots, automatic upright two-digit numbers, footnotes as EPUB 3
  `noteref`/`footnote` pairs (pop-ups where the reader supports them).
- **Fail-fast errors with stable codes** (`ME-VAL-1001`, `ME-IMG-5002`, …) and a
  `context` array; recoverable problems (an unsupported attribute, a link
  scheme that may not be a link) keep the text and are reported once through
  your PSR-3 logger.
- **Untrusted text is safe to pass.** Markup is escaped, control characters and
  broken UTF-8 are cleaned, links are limited to http, https and mailto, and
  style values are validated before they reach an attribute.

## What it does not do

- Read or edit existing EPUBs.
- Fixed-layout (comic) EPUB.
- EPUB 2. The output is EPUB 3; EPUB 2-only readers are not a target.

## Contributing and support

**Pull requests are not accepted** — see [CONTRIBUTING.md](./CONTRIBUTING.md)
for why. **Bug reports are welcome** in [Issues](../../issues). There is no
support commitment.

## License

[AGPL-3.0-or-later](./LICENSE). Copyright (C) 2026 Yusuke Tsubonoue.

**About the EPUBs you generate.** What you write into a book is yours; the
library's licence does not reach it. One thing from the library does travel
with every book: its base stylesheet. An exception stating that this
stylesheet places no AGPL obligation on the books it ends up in, or on their
readers, is being considered. It would only widen what you may do, so nothing
you do today becomes a problem once it is added.
