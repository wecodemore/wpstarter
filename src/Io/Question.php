<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Io;

final readonly class Question
{
    /** @var list<string> */
    private array $lines;

    /** @var array<string, string> */
    private array $answers;

    private string $default;

    /** @var list<string>  */
    private array $question;

    private \Closure $validator;

    /**
     * @param array<string> $lines
     * @param callable(mixed):bool $validator
     * @param string|null $default
     * @return Question
     */
    public static function newWithValidator(
        array $lines,
        callable $validator,
        ?string $default = null
    ): Question {

        $instanceDefault = null;
        if (($default !== null) && $validator($default)) {
            $instanceDefault = $default;
        }

        $instance = new self($lines, [], $instanceDefault);
        $instance->validator = $validator(...);

        return $instance;
    }

    /**
     * @param array<string> $lines
     * @param array<string, string> $answers
     * @param string|null $default
     */
    public function __construct(array $lines, array $answers = [], ?string $default = null)
    {
        $validLines = [];
        foreach ($lines as $line) {
            if (trim($line) !== '') {
                $validLines[] = $line;
            }
        }
        $this->lines = $validLines;

        if ($validLines === []) {
            $this->answers = [];
            $this->default = '';

            return;
        }

        $validAnswers = [];
        $defaultKey = null;
        foreach ($answers as $key => $value) {
            $key = strtolower(trim($key));
            if (($key !== '') && (trim($value) !== '')) {
                $validAnswers[$key] = $value;
                $defaultKey ??= $key;
            }
        }

        $this->answers = $validAnswers;
        if ($validAnswers === []) {
            $this->default = $default ?? '';

            return;
        }

        if ($default !== null) {
            $default = strtolower(trim($default));
            if (!array_key_exists($default, $this->answers)) {
                $default = null;
            }
        }

        $this->default = $default ?? $defaultKey;
    }

    /**
     * @param string $answer
     * @return string|null
     */
    public function filterAnswer(string $answer): ?string
    {
        $answer = trim($answer);

        if (isset($this->validator)) {
            return ((bool) ($this->validator)($answer))
                ? $answer
                : null;
        }

        $answer = strtolower($answer);

        return array_key_exists($answer, $this->answers) ? $answer : null;
    }

    /**
     * @return string
     */
    public function defaultAnswerKey(): string
    {
        return $this->default;
    }

    /**
     * @return string
     */
    public function defaultAnswerText(): string
    {
        return (($this->default !== '') && ($this->answers !== []))
            ? ($this->answers[$this->default] ?? '')
            : $this->defaultAnswerKey();
    }

    /**
     * @return array<string>
     */
    public function questionLines(): array
    {
        if (isset($this->question)) {
            return $this->question;
        }

        if ($this->lines === []) {
            $this->question = [];

            return [];
        }

        $question = $this->lines;
        array_unshift($question, 'QUESTION:');
        if (($this->answers === []) && ($this->default === '')) {
            $this->question = $question;

            return $this->question;
        }

        $question[] = "";
        if ($this->answers !== []) {
            $question[] = implode(' | ', $this->answers);
        }
        if ($this->default !== '') {
            $question[] = "Default: '{$this->default}'";
        }

        $this->question = $question;

        return $this->question;
    }
}
