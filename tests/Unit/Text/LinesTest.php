<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Unit\Text;

use MejiroEPUB\Exception\ValidationException;
use MejiroEPUB\Text\Lines;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LinesTest extends TestCase
{
    /**
     * @return iterable<string, array{string|list<mixed>, list<string>}>
     */
    public static function cases(): iterable
    {
        yield 'empty string has no lines' => ['', []];
        yield 'one line' => ['a', ['a']];
        yield 'LF' => ["a\nb", ['a', 'b']];
        yield 'CRLF' => ["a\r\nb", ['a', 'b']];
        yield 'CR' => ["a\rb", ['a', 'b']];
        yield 'mixed endings' => ["a\r\nb\rc\nd", ['a', 'b', 'c', 'd']];
        yield 'one trailing break adds nothing' => ["a\n", ['a']];
        yield 'two trailing breaks add a blank line' => ["a\n\n", ['a', '']];
        yield 'blank lines are kept' => ["a\n\n\nb", ['a', '', '', 'b']];
        yield 'leading blank line' => ["\na", ['', 'a']];
        yield 'CR then LF at the end' => ["a\r\n", ['a']];
        yield 'full-width indent kept' => ["　吾輩は猫である。", ['　吾輩は猫である。']];
        yield 'iterable of lines' => [['a', 'b'], ['a', 'b']];
        yield 'iterable element may hold several lines' => [["a\nb", 'c'], ['a', 'b', 'c']];
        yield 'empty iterable element is a blank line' => [['a', '', 'b'], ['a', '', 'b']];
    }

    /**
     * @param string|list<mixed> $body
     * @param list<string>       $expected
     */
    #[DataProvider('cases')]
    public function testSplitsBodyIntoLines(string|array $body, array $expected): void
    {
        self::assertSame($expected, \iterator_to_array(Lines::of($body), false));
    }

    public function testAcceptsAGenerator(): void
    {
        $gen = (static function (): \Generator {
            yield 'one';
            yield 'two';
        })();

        self::assertSame(['one', 'two'], \iterator_to_array(Lines::of($gen), false));
    }

    public function testRejectsNonStringElements(): void
    {
        $this->expectException(ValidationException::class);
        \iterator_to_array(Lines::of(['a', 42]));
    }
}
