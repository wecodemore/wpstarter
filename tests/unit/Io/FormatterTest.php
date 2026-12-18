<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Io;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Io\Formatter;
use WeCodeMore\WpStarter\Tests\TestCase;

#[CoversClass(Formatter::class)]
class FormatterTest extends TestCase
{
    private const LONG_TEXT = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do '
        . 'eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, '
        . 'quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat.';

    #[Test]
    public function ensureLinesLengthWrapsWordsWithinLength(): void
    {
        $lines = (new Formatter())->ensureLinesLength(30, self::LONG_TEXT);

        static::assertGreaterThan(5, count($lines));
        foreach ($lines as $line) {
            static::assertLessThanOrEqual(30, strlen($line));
            static::assertSame(trim($line), $line);
        }
        static::assertSame(self::LONG_TEXT, implode(' ', $lines));
    }

    #[Test]
    public function ensureLinesLengthWrapsAtTheLimit(): void
    {
        $limit = 30;

        $formatter = new Formatter();
        // ensureLinesLength removes 4 chars from the limit to allow for left padding
        $word1 = str_repeat('x', random_int(1, max(4, (int) ceil($limit / 2)) - 4));
        // the -1 at the end is to account for the space between $word1 and $word2
        $word2 = str_repeat('x', random_int(2, (int) floor($limit / 2)) - 1);

        $word3 = str_repeat('x', ($limit + 1) - strlen("{$word1} {$word2}"));

        static::assertSame(
            ["{$word1} {$word2}"],
            $formatter->ensureLinesLength($limit, "{$word1} {$word2}")
        );

        static::assertSame(
            ["{$word1} {$word2}", $word3],
            $formatter->ensureLinesLength($limit, "{$word1} {$word2} {$word3}")
        );
    }

    #[Test]
    public function ensureLinesLengthDoesNotSplitWords(): void
    {
        $word = str_repeat('x', 40);

        $lines = (new Formatter())->ensureLinesLength(20, "short {$word} short");

        static::assertSame(['short', $word, 'short'], $lines);
    }

    #[Test]
    public function ensureLinesLengthIgnoresTagsWhenMeasuring(): void
    {
        $formatter = new Formatter();
        $tagged = preg_replace('/(\w+)/', '<info>$1</info>', self::LONG_TEXT);

        $plainLines = $formatter->ensureLinesLength(40, self::LONG_TEXT);
        $taggedLines = $formatter->ensureLinesLength(40, (string) $tagged);

        static::assertSame($plainLines, array_map('strip_tags', $taggedLines));
    }

    #[Test]
    public function ensureLinesLengthSplitsByLineEndingsAndKeepsEmptyLines(): void
    {
        $lines = (new Formatter())->ensureDefaultLinesLength("First\n\nSecond", '', 'Third');

        static::assertSame(['First', 'Second', 'Third'], $lines);
    }

    #[Test]
    public function ensureDefaultLinesLengthUsesDefaultLength(): void
    {
        $lines = (new Formatter())->ensureDefaultLinesLength(self::LONG_TEXT);

        static::assertGreaterThan(1, count($lines));
        foreach ($lines as $line) {
            static::assertLessThanOrEqual(Formatter::DEFAULT_LINE_LENGTH, strlen($line));
        }
    }

    #[Test]
    public function ensureLinesLengthWithoutLinesIsEmpty(): void
    {
        static::assertSame([], (new Formatter())->ensureLinesLength(10));
    }

    #[Test]
    #[DataProvider('blockProvider')]
    public function blocksHaveConsistentWidthAndWrappingTags(string $method): void
    {
        $formatter = new Formatter();
        $block = ($method === 'filled')
            ? $formatter->createFilledBlock('<error>', '</error>', 'Hello', self::LONG_TEXT)
            : $formatter->createCenteredBlock('<error>', '</error>', 'Hello', self::LONG_TEXT);

        static::assertSame('', $block[0] ?? '-');
        static::assertSame('', $block[count($block) - 1] ?? '-');

        $inner = array_slice($block, 1, -1);
        static::assertGreaterThan(4, count($inner));

        $widths = [];
        foreach ($inner as $line) {
            static::assertMatchesRegularExpression('~^<error>.+</error>$~', $line);
            $widths[] = strlen(strip_tags($line));
        }
        static::assertCount(1, array_unique($widths));
        static::assertGreaterThanOrEqual(Formatter::DEFAULT_LINE_LENGTH, $widths[0]);

        // first and last inner lines are padding
        static::assertSame('', trim(strip_tags($inner[0])));
        static::assertSame('', trim(strip_tags($inner[count($inner) - 1])));

        $text = preg_replace('~\s+~', ' ', trim(strip_tags(implode(' ', $inner))));
        static::assertSame('Hello ' . self::LONG_TEXT, $text);
    }

    #[Test]
    #[DataProvider('blockProvider')]
    public function blocksDoNotDuplicatePaddingLines(string $method): void
    {
        $formatter = new Formatter();

        $block1 = ($method === 'filled')
            ? $formatter->createFilledBlock('<info>', '</info>', 'Hello')
            : $formatter->createCenteredBlock('<info>', '</info>', 'Hello');

        $block2 = ($method === 'filled')
            ? $formatter->createFilledBlock('<info>', '</info>', 'Hello')
            : $formatter->createCenteredBlock('<info>', '</info>', '', 'Hello');

        static::assertSame($block1, $block2);
    }

    #[Test]
    #[DataProvider('blockProvider')]
    public function blocksWithoutContentAreEmpty(string $method): void
    {
        $formatter = new Formatter();
        $block1 = ($method === 'filled')
            ? $formatter->createFilledBlock('<info>', '</info>')
            : $formatter->createCenteredBlock('<info>', '</info>');

        $block2 = ($method === 'filled')
            ? $formatter->createFilledBlock('<info>', '</info>', '', ' ')
            : $formatter->createCenteredBlock('<info>', '</info>', '', ' ');

        static::assertSame([], $block1);
        static::assertSame([], $block2);
    }

    #[Test]
    public function filledBlockAlignsLinesLeft(): void
    {
        $block = (new Formatter())->createFilledBlock('', '', 'Short', 'A bit longer line');

        $short = $this->grepBlock('/Short/', $block);
        $long = $this->grepBlock('/longer/', $block);

        static::assertSame(strpos($long, 'A bit'), strpos($short, 'Short'));
    }

    #[Test]
    public function centeredBlockCentersLines(): void
    {
        $block = (new Formatter())->createCenteredBlock('', '', 'Centered');

        $line = $this->grepBlock('/Centered/', $block);
        preg_match('/^( *)Centered( *)$/', $line, $mtch);

        static::assertNotEmpty($mtch);
        static::assertGreaterThan(10, strlen($mtch[1] ?? ''));
        static::assertLessThanOrEqual(1, abs(strlen($mtch[1] ?? '') - strlen($mtch[2] ?? '')));
    }

    #[Test]
    #[DataProvider('blockProvider')]
    public function blocksKeepWidthForLinesAsLongAsTheBlock(string $method): void
    {
        // Visible before/after reduce the space for lines, so a line can fill it exactly.
        $fullWidth = Formatter::DEFAULT_LINE_LENGTH - 4;
        $lines = ['Short', str_repeat('x', $fullWidth), str_repeat('y', $fullWidth - 1)];

        $formatter = new Formatter();
        $block = ($method === 'filled')
            ? $formatter->createFilledBlock('!!', '!!', ...$lines)
            : $formatter->createCenteredBlock('!!', '!!', ...$lines);

        $widths = array_map('strlen', array_slice($block, 1, -1));
        static::assertCount(1, array_unique($widths));
    }

    #[Test]
    public function createListPrefixesEachItem(): void
    {
        $list = (new Formatter())->createList('First', '', 'Second');

        static::assertCount(2, $list);
        static::assertMatchesRegularExpression('/^\s*-\s+First$/', $list[0]);
        static::assertMatchesRegularExpression('/^\s*-\s+Second$/', $list[1]);
    }

    #[Test]
    public function createListWithPrefixIndentsWrappedLinesUnderItem(): void
    {
        $prefix = '<info>[OK]</info>';

        $list = (new Formatter())->createListWithPrefix($prefix, self::LONG_TEXT);
        $first = array_shift($list) ?? '';

        static::assertStringStartsWith("{$prefix} Lorem", $first);
        static::assertNotEmpty($list);

        $indent = str_repeat(' ', strlen('[OK] '));
        foreach ($list as $line) {
            static::assertMatchesRegularExpression('/^' . $indent . '\S/', $line);
            static::assertLessThanOrEqual(Formatter::DEFAULT_LINE_LENGTH, strlen(strip_tags($line)));
        }
    }

    /**
     * @return iterable<string, array{"filled"|"centered"}>
     */
    public static function blockProvider(): iterable
    {
        yield 'filled' => ['filled'];
        yield 'centered' => ['centered'];
    }

    /**
     * @param string $pattern
     * @param list<string> $block
     * @return string
     */
    private function grepBlock(string $pattern, array $block): string
    {
        $grep = preg_grep($pattern, $block);
        if (is_array($grep)) {
            $current = current($grep);

            return is_scalar($current) ? (string) $current : '';
        }

        return '';
    }
}
