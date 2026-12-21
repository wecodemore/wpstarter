<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests;

use Composer\IO\IOInterface;
use Composer\IO\NullIO;

// phpcs:disable Syde.Functions.ArgumentTypeDeclaration
// phpcs:disable Syde.Functions.ReturnTypeDeclaration
class TestIo extends NullIO
{
    /** @var list<string> */
    private array $outputs = [];

    /** @var list<string> */
    private array $errors = [];

    /** @var list<string> */
    private array $questions = [];

    /**
     * @param 1|2|4|8|16 $verbosity
     * @param bool $interactive
     * @param list<string|null> $answers
     */
    public function __construct(
        private readonly int $verbosity = IOInterface::NORMAL,
        private readonly bool $interactive = false,
        private array $answers = []
    ) {
    }

    /**
     * @return bool
     */
    public function isInteractive(): bool
    {
        return $this->interactive;
    }

    /**
     * @return bool
     */
    public function isVerbose(): bool
    {
        return $this->verbosity >= IOInterface::VERBOSE;
    }

    /**
     * @return bool
     */
    public function isVeryVerbose(): bool
    {
        return $this->verbosity >= IOInterface::VERY_VERBOSE;
    }

    /**
     * @return bool
     */
    public function isDebug(): bool
    {
        return $this->verbosity >= IOInterface::DEBUG;
    }

    /**
     * @param scalar|null|array<scalar|null> $messages
     * @param bool $newline
     * @param int $verbosity
     * @return void
     */
    public function write($messages, bool $newline = true, int $verbosity = self::NORMAL): void
    {
        $this->record($messages, $verbosity, false);
    }

    /**
     * @param scalar|null|array<scalar|null> $messages
     * @param bool $newline
     * @param int $verbosity
     * @return void
     */
    public function writeError($messages, bool $newline = true, int $verbosity = self::NORMAL): void
    {
        $this->record($messages, $verbosity, true);
    }

    /**
     * @param string $question
     * @param bool|float|int|null|string $default
     * @return bool|float|int|null|string
     */
    public function ask($question, $default = null)
    {
        $this->questions[] = $question;
        if ($this->answers === []) {
            return $default;
        }

        return array_shift($this->answers) ?? $default;
    }

    /**
     * @return list<string>
     */
    public function outputs(): array
    {
        return $this->outputs;
    }

    /**
     * @return list<string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @return list<string>
     */
    public function questions(): array
    {
        return $this->questions;
    }

    /**
     * @param string $regex
     * @return bool
     */
    public function hasOutputThatMatches(string $regex): bool
    {
        return preg_grep($regex, $this->outputs) !== [];
    }

    /**
     * @param string $regex
     * @return bool
     */
    public function hasErrorThatMatches(string $regex): bool
    {
        return preg_grep($regex, $this->errors) !== [];
    }

    /**
     * @return string
     */
    public function allOutput(): string
    {
        return implode("\n", [...$this->outputs, ...$this->errors]);
    }

    /**
     * @return void
     */
    public function reset(): void
    {
        $this->outputs = [];
        $this->errors = [];
        $this->questions = [];
    }

    /**
     * @param scalar|null|array<scalar|null> $messages
     * @param int $verbosity
     * @param bool $isError
     * @return void
     */
    private function record(mixed $messages, int $verbosity, bool $isError): void
    {
        if ($verbosity > $this->verbosity) {
            return;
        }

        foreach ((array) $messages as $message) {
            $isError
                ? $this->errors[] = (string) $message
                : $this->outputs[] = (string) $message;
        }
    }
}
