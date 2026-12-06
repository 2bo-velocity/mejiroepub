<?php

declare(strict_types=1);

namespace MejiroEPUB\Tests\Unit\Style;

use MejiroEPUB\Exception\ValidationException;
use MejiroEPUB\Style\LatinInVertical;
use MejiroEPUB\Style\StyleOptions;
use MejiroEPUB\Style\Stylesheet;
use MejiroEPUB\Text\WritingMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StylesheetTest extends TestCase
{
    private const string CSS = __DIR__ . '/../../../resources/css';

    public function testDefaultsAddNothingToTheBaseFile(): void
    {
        self::assertSame(\file_get_contents(self::CSS . '/base-vertical.css'), Stylesheet::for(WritingMode::VERTICAL_RL));
        self::assertSame(\file_get_contents(self::CSS . '/base-horizontal.css'), Stylesheet::for(WritingMode::HORIZONTAL_TB));
    }

    public function testUprightLatinSetsTextOrientationButLeavesTheCoverPageMixed(): void
    {
        $css = Stylesheet::for(WritingMode::VERTICAL_RL, new StyleOptions(latinInVertical: LatinInVertical::UPRIGHT));

        self::assertStringContainsString("html {\n  -epub-text-orientation: upright;\n  -webkit-text-orientation: upright;\n  text-orientation: upright;\n}", $css);
        self::assertStringContainsString("html.hltr {\n  -epub-text-orientation: mixed;", $css);
    }

    public function testLatinOrientationDoesNothingInHorizontalText(): void
    {
        self::assertStringNotContainsString(
            'text-orientation',
            Stylesheet::for(WritingMode::HORIZONTAL_TB, new StyleOptions(latinInVertical: LatinInVertical::UPRIGHT)),
        );
    }

    public function testLineHeightIsUnitless(): void
    {
        self::assertStringEndsWith("p {\n  line-height: 1.75;\n}\n", Stylesheet::for(WritingMode::VERTICAL_RL, new StyleOptions(lineHeight: 1.75)));
        self::assertStringEndsWith("p {\n  line-height: 2;\n}\n", Stylesheet::for(WritingMode::VERTICAL_RL, new StyleOptions(lineHeight: 2.0)));
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function badLineHeights(): iterable
    {
        yield 'too small' => [0.9];
        yield 'too large' => [3.5];
        yield 'nan' => [\NAN];
    }

    #[DataProvider('badLineHeights')]
    public function testLineHeightOutOfRangeIsRejected(float $value): void
    {
        $this->expectException(ValidationException::class);
        new StyleOptions(lineHeight: $value);
    }

    public function testNoBodyFontFamilyOrFixedSizes(): void
    {
        foreach (['base-vertical.css', 'base-horizontal.css'] as $file) {
            $css = (string) \preg_replace('#/\*.*?\*/#s', '', (string) \file_get_contents(self::CSS . "/{$file}"));
            self::assertStringNotContainsString('font-family', $css, $file);
            self::assertDoesNotMatchRegularExpression('/\d(?:px|pt)\b/', $css, $file);
            self::assertStringNotContainsString('column', $css, "{$file}: columns collide with how readers paginate");
        }
    }
}
