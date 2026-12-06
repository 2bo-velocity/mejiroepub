<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Support;

/**
 * A deliberately small, independent ZIP reader for tests. It walks the archive
 * from the end record through the central directory (the way real readers do),
 * then checks each local header against its central record and the CRC against
 * the inflated data. It shares no code with the writer, so it catches the
 * writer disagreeing with the format rather than with itself.
 */
final class ZipReader
{
    /**
     * @return list<array{name: string, method: int, flags: int, offset: int, extraLength: int, crc: int, compressedSize: int, size: int, data: string}>
     */
    public static function read(string $zip): array
    {
        $end = \strrpos($zip, "PK\x05\x06");
        if ($end === false) {
            throw new \RuntimeException('No end of central directory record.');
        }
        /** @var array{count: int, cdSize: int, cdOffset: int, commentLength: int} $eocd */
        $eocd = \unpack('x4/x2/x2/vx/vcount/VcdSize/VcdOffset/vcommentLength', \substr($zip, $end, 22));
        if ($end + 22 + $eocd['commentLength'] !== \strlen($zip)) {
            throw new \RuntimeException('Trailing bytes after the end record.');
        }

        $entries = [];
        $pos = $eocd['cdOffset'];
        for ($i = 0; $i < $eocd['count']; $i++) {
            /** @var array{sig: int, flags: int, method: int, crc: int, csize: int, usize: int, nameLength: int, extraLength: int, commentLength: int, offset: int} $c */
            $c = \unpack('Vsig/x2/x2/vflags/vmethod/x2/x2/Vcrc/Vcsize/Vusize/vnameLength/vextraLength/vcommentLength/x2/x2/x4/Voffset', \substr($zip, $pos, 46));
            if ($c['sig'] !== 0x02014b50) {
                throw new \RuntimeException("Bad central header signature at {$pos}.");
            }
            $name = \substr($zip, $pos + 46, $c['nameLength']);
            $pos += 46 + $c['nameLength'] + $c['extraLength'] + $c['commentLength'];

            /** @var array{sig: int, flags: int, method: int, crc: int, csize: int, usize: int, nameLength: int, extraLength: int} $l */
            $l = \unpack('Vsig/x2/vflags/vmethod/x2/x2/Vcrc/Vcsize/Vusize/vnameLength/vextraLength', \substr($zip, $c['offset'], 30));
            if ($l['sig'] !== 0x04034b50) {
                throw new \RuntimeException("Bad local header signature for {$name}.");
            }
            if (\substr($zip, $c['offset'] + 30, $l['nameLength']) !== $name) {
                throw new \RuntimeException("Local and central names differ for {$name}.");
            }
            if ($l['flags'] !== $c['flags'] || $l['method'] !== $c['method']) {
                throw new \RuntimeException("Local and central headers disagree for {$name}.");
            }

            $dataStart = $c['offset'] + 30 + $l['nameLength'] + $l['extraLength'];
            $raw = \substr($zip, $dataStart, $c['csize']);
            $data = match ($c['method']) {
                0 => $raw,
                8 => (string) \gzinflate($raw),
                default => throw new \RuntimeException("Unknown method {$c['method']} for {$name}."),
            };
            if (\strlen($data) !== $c['usize']) {
                throw new \RuntimeException("Size mismatch for {$name}.");
            }
            if (\crc32($data) !== $c['crc']) {
                throw new \RuntimeException("CRC mismatch for {$name}.");
            }

            if (($c['flags'] & 0x0008) !== 0) {
                /** @var array{sig: int, crc: int, csize: int, usize: int} $d */
                $d = \unpack('Vsig/Vcrc/Vcsize/Vusize', \substr($zip, $dataStart + $c['csize'], 16));
                if ($d['sig'] !== 0x08074b50 || $d['crc'] !== $c['crc'] || $d['csize'] !== $c['csize'] || $d['usize'] !== $c['usize']) {
                    throw new \RuntimeException("Data descriptor disagrees with the central record for {$name}.");
                }
            } elseif ($l['crc'] !== $c['crc'] || $l['csize'] !== $c['csize'] || $l['usize'] !== $c['usize']) {
                throw new \RuntimeException("Local header disagrees with the central record for {$name}.");
            }

            $entries[] = [
                'name' => $name,
                'method' => $c['method'],
                'flags' => $c['flags'],
                'offset' => $c['offset'],
                'extraLength' => $l['extraLength'],
                'crc' => $c['crc'],
                'compressedSize' => $c['csize'],
                'size' => $c['usize'],
                'data' => $data,
            ];
        }

        return $entries;
    }

    /**
     * @return array<string, string> name => content
     */
    public static function files(string $zip): array
    {
        $files = [];
        foreach (self::read($zip) as $entry) {
            $files[$entry['name']] = $entry['data'];
        }

        return $files;
    }
}
