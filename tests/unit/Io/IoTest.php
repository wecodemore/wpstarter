<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Io;

use Composer\IO\IOInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Io\Formatter;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Io\Question;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;

#[CoversClass(Io::class)]
class IoTest extends TestCase
{
    private const LONG_TEXT = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do '
        . 'eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam.';

    #[Test]
    public function writeWrapsLongTextInIndentedLines(): void
    {
        $composerIo = new TestIo();

        (new Io($composerIo))->write(self::LONG_TEXT);

        $outputs = $composerIo->outputs();
        static::assertGreaterThan(1, count($outputs));
        static::assertSame([], $composerIo->errors());
        foreach ($outputs as $line) {
            static::assertMatchesRegularExpression('/^ {2}\S/', $line);
        }
        static::assertSame(self::LONG_TEXT, implode(' ', array_map('trim', $outputs)));
    }

    #[Test]
    #[DataProvider('listIndentProvider')]
    public function writeIndentsWrappedLinesOfListItems(string $indent): void
    {
        $composerIo = new TestIo();

        (new Io($composerIo))->write("{$indent}- " . self::LONG_TEXT);

        $outputs = $composerIo->outputs();
        static::assertGreaterThan(1, count($outputs));
        static::assertStringStartsWith('  - Lorem', (string) array_shift($outputs));
        foreach ($outputs as $line) {
            static::assertMatchesRegularExpression('/^ {4}\S/', $line);
        }
    }

    #[Test]
    public function writeSuccessUsesOkPrefix(): void
    {
        $composerIo = new TestIo();

        (new Io($composerIo))->writeSuccess('All done.');

        static::assertTrue($composerIo->hasOutputThatMatches('~<info>\[OK]</info>.+All done\.$~'));
    }

    #[Test]
    public function writeCommentWrapsEachLineInCommentTag(): void
    {
        $composerIo = new TestIo();

        static::assertTrue((new Io($composerIo))->writeComment(self::LONG_TEXT));

        static::assertGreaterThan(1, count($composerIo->outputs()));
        foreach ($composerIo->outputs() as $line) {
            static::assertMatchesRegularExpression('~^\s*<comment>[^<]+</comment>$~', $line);
        }
    }

    #[Test]
    public function writeErrorWritesToErrorStreamInRed(): void
    {
        $composerIo = new TestIo();

        (new Io($composerIo))->writeError('Something failed.');

        static::assertSame([], $composerIo->outputs());
        static::assertTrue($composerIo->hasErrorThatMatches('~<fg=red>Something failed\.</>~'));
    }

    #[Test]
    #[DataProvider('verboseWriteProvider')]
    public function verboseWritesNeedVerboseIo(string $method, bool $isError): void
    {
        $normalIo = new TestIo();
        $verboseIo = new TestIo(IOInterface::VERBOSE);
        $ioNormal = new Io($normalIo);
        $ioVerbose = new Io($verboseIo);

        switch ($method) {
            case 'writeIfVerbose':
                $ioNormal->writeIfVerbose('Details here');
                $ioVerbose->writeIfVerbose('Details here');
                break;
            case 'writeCommentIfVerbose':
                static::assertTrue($ioNormal->writeCommentIfVerbose('Details here'));
                static::assertTrue($ioVerbose->writeCommentIfVerbose('Details here'));
                break;
            case 'writeErrorIfVerbose':
                $ioNormal->writeErrorIfVerbose('Details here');
                $ioVerbose->writeErrorIfVerbose('Details here');
                break;
        }

        static::assertSame('', $normalIo->allOutput());
        static::assertSame([], $isError ? $verboseIo->outputs() : $verboseIo->errors());
        static::assertTrue(
            $isError
                ? $verboseIo->hasErrorThatMatches('/Details here/')
                : $verboseIo->hasOutputThatMatches('/Details here/')
        );
    }

    #[Test]
    public function isVerboseReflectsComposerIo(): void
    {
        static::assertFalse((new Io(new TestIo()))->isVerbose());
        static::assertTrue((new Io(new TestIo(IOInterface::VERBOSE)))->isVerbose());
    }

    #[Test]
    #[DataProvider('blockProvider')]
    public function blocksAreColoredAndWrittenToRightStream(
        string $method,
        string $color,
        bool $isError
    ): void {

        $composerIo = new TestIo();
        $io = new Io($composerIo);
        match ($method) {
            'success' => $io->writeSuccessBlock('First line', 'Second line'),
            'comment' => $io->writeCommentBlock('First line', 'Second line'),
            'error' => $io->writeErrorBlock('First line', 'Second line'),
            default => null,
        };

        $lines = $isError ? $composerIo->errors() : $composerIo->outputs();
        static::assertSame([], $isError ? $composerIo->outputs() : $composerIo->errors());
        static::assertNotEmpty(preg_grep('/First line/', $lines));
        static::assertNotEmpty(preg_grep('/Second line/', $lines));

        $colored = (array) preg_grep("/^<bg={$color};fg=\w+>.+<\/>$/", $lines);
        $nonEmpty = array_filter($lines, static fn (string $line): bool => $line !== '');
        static::assertSame(count($nonEmpty), count($colored));
    }

    #[Test]
    #[DataProvider('customBlockProvider')]
    public function customColorBlocksUseGivenColors(string $method, bool $isError): void
    {
        $composerIo = new TestIo();
        $io = new Io($composerIo);

        match ($method) {
            'filled' => $io->writeFilledColorBlock('blue', 'white', 'Message'),
            'centered' => $io->writeCenteredColorBlock('blue', 'white', 'Message'),
            'filled error' => $io->writeFilledErrorColorBlock('blue', 'white', 'Message'),
            'centered error' => $io->writeCenteredErrorColorBlock('blue', 'white', 'Message'),
            default => null,
        };

        $lines = $isError ? $composerIo->errors() : $composerIo->outputs();
        $formatter = new Formatter();
        $expected = str_starts_with($method, 'centered')
            ? $formatter->createCenteredBlock('<bg=blue;fg=white>', '</>', 'Message')
            : $formatter->createFilledBlock('<bg=blue;fg=white>', '</>', 'Message');
        static::assertSame($expected, $lines);
        static::assertSame([], $isError ? $composerIo->outputs() : $composerIo->errors());
    }

    #[Test]
    #[DataProvider('confirmProvider')]
    public function askConfirmReturnsAnswer(?string $answer, bool $default, bool $expected): void
    {
        $composerIo = new TestIo(answers: [$answer]);

        $confirmed = (new Io($composerIo))->askConfirm(['Do you want to continue?'], $default);

        static::assertSame($expected, $confirmed);
        static::assertCount(1, $composerIo->questions());
    }

    #[Test]
    public function askConfirmDefaultsToYes(): void
    {
        $composerIo = new TestIo(answers: [null]);

        static::assertTrue((new Io($composerIo))->askConfirm(['Continue?']));
    }

    #[Test]
    public function askFormatsQuestionAsBlock(): void
    {
        $composerIo = new TestIo(answers: ['b']);
        $question = new Question(['Pick one'], ['a' => 'Option A', 'b' => 'Option B']);

        $answer = (new Io($composerIo))->ask($question);

        static::assertSame('b', $answer);
        $asked = $composerIo->questions()[0] ?? '';
        static::assertMatchesRegularExpression('~<question>.*pick one.*</question>~i', $asked);
        static::assertMatchesRegularExpression('~option a.+?option b~i', $asked);
        static::assertSame('', $composerIo->allOutput());
    }

    #[Test]
    public function askRetriesOnInvalidAnswer(): void
    {
        $composerIo = new TestIo(answers: ['maybe', 'n']);

        $confirmed = (new Io($composerIo))->askConfirm(['Continue?']);

        static::assertFalse($confirmed);
        static::assertCount(2, $composerIo->questions());
        static::assertTrue($composerIo->hasOutputThatMatches('/invalid.+?again/i'));
    }

    #[Test]
    public function askFallsBackToDefaultAfterTooManyInvalidAnswers(): void
    {
        $composerIo = new TestIo(answers: array_fill(0, 10, 'maybe'));

        $question = new Question(['Continue?'], ['y' => 'Yes', 'n' => 'No'], 'n');

        $answer = (new Io($composerIo))->ask($question);

        static::assertSame('n', $answer);
        static::assertCount(5, $composerIo->questions());
        static::assertTrue($composerIo->hasErrorThatMatches('/tries/i'));
        static::assertTrue($composerIo->hasErrorThatMatches('/default.+?No/i'));
    }

    #[Test]
    public function askWithValidatorQuestionReturnsValidAnswer(): void
    {
        $composerIo = new TestIo(answers: ['42']);
        $question = Question::newWithValidator(['How many?'], 'is_numeric');

        static::assertSame('42', (new Io($composerIo))->ask($question));
    }

    #[Test]
    public function askWithoutQuestionLinesAsksNothing(): void
    {
        $composerIo = new TestIo(answers: ['y']);

        $answer = (new Io($composerIo))->ask(new Question([], ['y' => 'Yes']));

        static::assertNull($answer);
        static::assertSame([], $composerIo->questions());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function listIndentProvider(): iterable
    {
        yield 'no indent' => [''];
        yield 'indent' => ['  '];
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function blockProvider(): iterable
    {
        yield 'success' => ['success', 'green', false];
        yield 'comment' => ['comment', 'yellow', false];
        yield 'error' => ['error', 'red', true];
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function customBlockProvider(): iterable
    {
        yield 'filled' => ['filled', false];
        yield 'centered' => ['centered', false];
        yield 'filled error' => ['filled error', true];
        yield 'centered error' => ['centered error', true];
    }

    /**
     * @return iterable<string, array{string|null, bool, bool}>
     */
    public static function confirmProvider(): iterable
    {
        yield 'yes' => ['y', true, true];
        yield 'no' => ['n', true, false];
        yield 'uppercase yes' => ['Y', false, true];
        yield 'default yes' => [null, true, true];
        yield 'default no' => [null, false, false];
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function verboseWriteProvider(): iterable
    {
        yield 'writeIfVerbose' => ['writeIfVerbose', false];
        yield 'writeCommentIfVerbose' => ['writeCommentIfVerbose', false];
        yield 'writeErrorIfVerbose' => ['writeErrorIfVerbose', true];
    }
}
