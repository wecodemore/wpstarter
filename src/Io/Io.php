<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Io;

use Composer\IO\IOInterface;

/**
 * Wrapper around Composer IO with helper for WP Starter specific input and output.
 */
final readonly class Io
{
    /**
     * @param IOInterface $io
     * @param Formatter $formatter
     */
    public function __construct(
        private IOInterface $io,
        private Formatter $formatter = new Formatter()
    ) {
    }

    /**
     * @param  string $message
     * @return void
     */
    public function writeSuccess(string $message): void
    {
        $lines = $this->formatter->createListWithPrefix('  - <info>[OK]</info>', $message);
        array_map($this->io->write(...), $lines);
    }

    /**
     * @param string ...$lines
     * @return void
     */
    public function writeSuccessBlock(string ...$lines): void
    {
        $this->writeCenteredColorBlock('green', 'black', ...$lines);
    }

    /**
     * @param  string $line
     * @return bool
     */
    public function writeComment(string $line): bool
    {
        $this->writeNormalized($line, type: 'comment', verbose: false, error: false);

        return true;
    }

    /**
     * @param string $line
     * @return bool
     */
    public function writeCommentIfVerbose(string $line): bool
    {
        $this->writeNormalized($line, type: 'comment', verbose: true, error: false);

        return true;
    }

    /**
     * @param string ...$lines
     * @return void
     */
    public function writeCommentBlock(string ...$lines): void
    {
        $this->writeFilledColorBlock('yellow', 'black', ...$lines);
    }

    /**
     * @param string $line
     * @return void
     */
    public function writeError(string $line): void
    {
        $this->writeNormalized($line, type: 'error', verbose: false, error: true);
    }

    /**
     * @param string $line
     * @return void
     */
    public function writeErrorIfVerbose(string $line): void
    {
        $this->writeNormalized($line, type: 'error', verbose: true, error: true);
    }

    /**
     * @param string ...$lines
     * @return void
     */
    public function writeErrorBlock(string ...$lines): void
    {
        $this->writeFilledErrorColorBlock('red', 'white', ...$lines);
    }

    /**
     * @param string $line
     * @param bool $error
     * @return void
     */
    public function write(string $line, bool $error = false): void
    {
        $this->writeNormalized($line, type: 'normal', verbose: false, error: $error);
    }

    /**
     * @param string $line
     * @param bool $error
     * @return void
     */
    public function writeIfVerbose(string $line, bool $error = false): void
    {
        $this->writeNormalized($line, type: 'normal', verbose: true, error: $error);
    }

    /**
     * @param string $line
     * @param string $type
     * @param bool $verbose
     * @param bool $error
     *
     * @return void
     */
    private function writeNormalized(string $line, string $type, bool $verbose, bool $error = false): void
    {
        $verbosity = $verbose ? IOInterface::VERBOSE : IOInterface::NORMAL;

        if ($line === '') {
            $error
                ? $this->io->writeError($line, verbosity: $verbosity)
                : $this->io->write($line, verbosity: $verbosity);
            return;
        }

        $isList = str_starts_with(ltrim($line), '- ');
        $tags = match ($type) {
            'error' => ['<fg=red>', '</>'],
            'comment' => ['<comment>', '</comment>'],
            default => ['', '']
        };

        $lines = $this->formatter->ensureDefaultLinesLength($line);
        foreach ($lines as $i => $line) {
            $prefix = (($i > 0) && $isList) ? '    ' : '  ';
            $fullLine = $prefix . $tags[0] . $line . $tags[1];
            $error
                ? $this->io->writeError($fullLine, verbosity: $verbosity)
                : $this->io->write($fullLine, verbosity: $verbosity);
        }
    }

    /**
     * Get an array of question lines and a default response and use them to format and ask a
     * confirmation to console.
     *
     * @param array<string> $lines
     * @param  bool $default
     * @return bool
     */
    public function askConfirm(array $lines, bool $default = true): bool
    {
        $question = new Question($lines, ['y' => '[Y]es', 'n' => '[N]o'], $default ? 'y' : 'n');
        $answer = $this->ask($question);
        if (($answer ?? '') === '') {
            $answer = $question->defaultAnswerKey();
        }

        return $answer === 'y';
    }

    /**
     * Get an array of question lines and a default response and use them to format and ask a
     * question to console.
     *
     * @param Question $question
     * @return string|null
     */
    public function ask(Question $question): ?string
    {
        $lines = $question->questionLines();
        if ($lines === []) {
            return null;
        }

        $block = $this->formatter->createFilledBlock('<question>', '</question>', ...$lines);
        $questionText = implode("\n", $block);

        $tooMuchTriesException = new \Exception('Too much tries.');

        try {
            $answer = null;
            $count = 0;
            while ($answer === null) {
                if ($count > 4) {
                    usleep(250000);
                    throw $tooMuchTriesException;
                }
                if ($count > 0) {
                    $this->writeComment('Invalid answer, try again.');
                    usleep(250000);
                }
                $asked = $this->io->ask($questionText, $question->defaultAnswerKey());
                $answer = is_string($asked) ? $question->filterAnswer($asked) : null;
                $count++;
            }

            return $answer;
        } catch (\Throwable $exception) {
            if ($exception !== $tooMuchTriesException) {
                throw $exception;
            }

            $default = $question->defaultAnswerKey();
            if ($default !== '') {
                $this->writeError($exception->getMessage());
                $defaultText = $question->defaultAnswerText();
                $this->writeError("Going to use default: \"{$defaultText}\".");
            }

            return $default;
        }
    }

    /**
     * @param string $background
     * @param string $frontground
     * @param string ...$lines
     * @return void
     */
    public function writeFilledColorBlock(
        string $background,
        string $frontground = 'black',
        string ...$lines
    ): void {

        $this->writeColorBlock($background, $frontground, false, false, ...$lines);
    }

    /**
     * @param string $background
     * @param string $frontground
     * @param string ...$lines
     * @return void
     */
    public function writeCenteredColorBlock(
        string $background,
        string $frontground = 'black',
        string ...$lines
    ): void {

        $this->writeColorBlock($background, $frontground, true, false, ...$lines);
    }

    /**
     * @param string $background
     * @param string $frontground
     * @param string ...$lines
     * @return void
     */
    public function writeFilledErrorColorBlock(
        string $background,
        string $frontground = 'black',
        string ...$lines
    ): void {

        $this->writeColorBlock($background, $frontground, false, true, ...$lines);
    }

    /**
     * @param string $background
     * @param string $frontground
     * @param string ...$lines
     * @return void
     */
    public function writeCenteredErrorColorBlock(
        string $background,
        string $frontground = 'black',
        string ...$lines
    ): void {

        $this->writeColorBlock($background, $frontground, true, true, ...$lines);
    }

    /**
     * @return bool
     */
    public function isVerbose(): bool
    {
        return $this->io->isVerbose();
    }

    /**
     * @param string $background
     * @param string $frontground
     * @param bool $centered
     * @param bool $isError
     * @param string ...$lines
     * @return void
     */
    private function writeColorBlock(
        string $background,
        string $frontground,
        bool $centered,
        bool $isError,
        string ...$lines
    ): void {

        $before = "<bg={$background};fg={$frontground}>";

        $block = $centered
            ? $this->formatter->createCenteredBlock($before, '</>', ...$lines)
            : $this->formatter->createFilledBlock($before, '</>', ...$lines);

        $isError ? $this->io->writeError($block) : $this->io->write($block);
    }
}
