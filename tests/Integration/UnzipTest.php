<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Integration;

use MejiroEPUB\Document;
use MejiroEPUB\DocumentInfo;
use PHPUnit\Framework\TestCase;

/**
 * Tests the archive with Info-ZIP's `unzip -t`, an independent ZIP
 * implementation, so a writer bug that our own test reader happens to share
 * cannot pass unnoticed. Self-skips when `unzip` is not installed.
 */
final class UnzipTest extends TestCase
{
    public function testArchiveIsAcceptedByInfoZip(): void
    {
        \exec('command -v unzip', $found, $status);
        if ($status !== 0) {
            self::markTestSkipped('unzip is not installed.');
        }

        $path = \sys_get_temp_dir() . '/mejiroepub-unzip-' . \bin2hex(\random_bytes(6)) . '.epub';
        try {
            (new Document(new DocumentInfo('吾輩は猫である', 'ja', identifier: 'urn:uuid:0b3e5c0a-6d0b-4b8e-9c55-1f0b4f2d8e11')))
                ->section('一', \str_repeat("　吾輩は猫である。\n", 5000))
                ->section('二', 'b')
                ->save($path);

            \exec('unzip -t ' . \escapeshellarg($path) . ' 2>&1', $output, $status);

            self::assertSame(0, $status, \implode("\n", $output));
            self::assertStringContainsString('No errors detected', \implode("\n", $output));
        } finally {
            @\unlink($path);
        }
    }
}
