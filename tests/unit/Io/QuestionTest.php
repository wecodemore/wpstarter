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
use WeCodeMore\WpStarter\Io\Question;
use WeCodeMore\WpStarter\Tests\TestCase;

#[CoversClass(Question::class)]
class QuestionTest extends TestCase
{
    #[Test]
    public function questionWithoutLinesHasNothingToAsk(): void
    {
        $question = new Question(['', '  '], ['y' => 'Yes'], 'y');

        static::assertSame([], $question->questionLines());
        static::assertSame('', $question->defaultAnswerKey());
        static::assertNull($question->filterAnswer('y'));
    }

    #[Test]
    public function questionLinesIncludeTextAnswersAndDefault(): void
    {
        $question = new Question(['Proceed?', '', 'Really?'], ['y' => '[Y]es', 'n' => '[N]o'], 'n');

        $lines = $question->questionLines();
        $text = implode("\n", $lines);

        static::assertMatchesRegularExpression('/question/i', $lines[0]);
        static::assertMatchesRegularExpression('/Proceed\?\s+Really\?/', $text);
        static::assertMatchesRegularExpression('/\[Y\]es.+?\[N\]o/', $text);
        static::assertMatchesRegularExpression('/default.+?\bn\b/i', $text);
        static::assertSame($lines, $question->questionLines());
    }

    #[Test]
    public function questionLinesWithoutAnswersHaveNoDefault(): void
    {
        $lines = (new Question(['What?']))->questionLines();

        static::assertCount(2, $lines);
        static::assertSame('What?', $lines[1]);
    }

    #[Test]
    #[DataProvider('defaultProvider')]
    public function defaultAnswerIsAlwaysAValidAnswer(
        ?string $default,
        string $expectedKey,
        string $expectedText
    ): void {

        $question = new Question(['Proceed?'], ['y' => 'Yes', 'n' => 'No'], $default);

        static::assertSame($expectedKey, $question->defaultAnswerKey());
        static::assertSame($expectedText, $question->defaultAnswerText());
    }

    #[Test]
    public function invalidAnswersAreDiscarded(): void
    {
        $question = new Question(['Proceed?'], ['' => 'Empty', 'a' => ' ', ' B ' => 'Bee']);

        static::assertSame('b', $question->defaultAnswerKey());
        static::assertNull($question->filterAnswer('a'));
    }

    #[Test]
    #[DataProvider('filterAnswerProvider')]
    public function filterAnswerAcceptsOnlyAnswerKeys(string $answer, ?string $expected): void
    {
        $question = new Question(['Proceed?'], ['y' => 'Yes', 'n' => 'No']);

        static::assertSame($expected, $question->filterAnswer($answer));
    }

    #[Test]
    public function questionWithValidatorFiltersWithValidator(): void
    {
        $question = Question::newWithValidator(['How many?'], 'is_numeric', '3');

        static::assertSame('42', $question->filterAnswer(' 42 '));
        static::assertNull($question->filterAnswer('many'));
        static::assertSame('3', $question->defaultAnswerKey());
        static::assertSame('3', $question->defaultAnswerText());
        $text = implode("\n", $question->questionLines());
        static::assertMatchesRegularExpression('/default.+?3/i', $text);
    }

    #[Test]
    public function questionWithValidatorKeepsCase(): void
    {
        $notEmpty = static fn (mixed $name): bool => $name !== '';
        $question = Question::newWithValidator(['Name?'], $notEmpty);

        static::assertSame('John', $question->filterAnswer('John'));
    }

    #[Test]
    public function questionWithValidatorIgnoresInvalidDefault(): void
    {
        $question = Question::newWithValidator(['How many?'], 'is_numeric', 'many');

        static::assertSame('', $question->defaultAnswerKey());
        $lines = $question->questionLines();
        static::assertDoesNotMatchRegularExpression('/default/i', implode("\n", $lines));
    }

    /**
     * @return iterable<string, array{string|null, string, string}>
     */
    public static function defaultProvider(): iterable
    {
        yield 'given default' => ['n', 'n', 'No'];
        yield 'default is normalized' => [' N ', 'n', 'No'];
        yield 'unknown default falls back to first answer' => ['x', 'y', 'Yes'];
        yield 'missing default falls back to first answer' => [null, 'y', 'Yes'];
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function filterAnswerProvider(): iterable
    {
        yield 'exact' => ['y', 'y'];
        yield 'uppercase' => ['Y', 'y'];
        yield 'with spaces' => [' n ', 'n'];
        yield 'answer label' => ['Yes', null];
        yield 'unknown' => ['x', null];
        yield 'empty' => ['', null];
    }
}
