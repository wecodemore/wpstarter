<?php

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Step;

final readonly class StepsRunStatus
{
    private const IDLE = 0;
    private const RUNNING = 4;
    private const RUNNING_STEPS = 8;
    private const RUNNING_PRE_SCRIPTS = 16;
    private const RUNNING_POST_SCRIPTS = 32;
    private const STOP = 128;
    private const STOP_FATAL = 256;

    /**
     * @return static
     */
    public static function inititalize(): static
    {
        return new self(self::IDLE);
    }

    /**
     * @param int $flags
     * @param int<0, max> $errors
     */
    private function __construct(
        private int $flags,
        private int $errors = 0
    ) {
    }

    /**
     * @return static
     */
    public function start(): static
    {
        $this->assertIsFlag(self::IDLE);

        return new self(self::RUNNING);
    }

    /**
     * @return static
     */
    public function startRunningSteps(): static
    {
        $this->assertHasFlag(self::RUNNING);

        return $this->withAddedFlag(self::RUNNING_STEPS);
    }

    /**
     * @return static
     */
    public function doneRunningSteps(): static
    {
        $this->assertHasFlag(self::RUNNING);
        $this->assertHasFlag(self::RUNNING_STEPS);

        return $this->withRemovedFlag(self::RUNNING_STEPS);
    }

    /**
     * @return static
     */
    public function startPreScripts(): static
    {
        $this->assertHasFlag(self::RUNNING);
        $this->assertHasNotFlag(self::RUNNING_STEPS);

        return $this->withAddedFlag(self::RUNNING_PRE_SCRIPTS);
    }

    /**
     * @return static
     */
    public function donePreScripts(): static
    {
        $this->assertHasFlag(self::RUNNING);
        $this->assertHasNotFlag(self::RUNNING_STEPS);
        $this->assertHasFlag(self::RUNNING_PRE_SCRIPTS);

        return $this->withRemovedFlag(self::RUNNING_PRE_SCRIPTS);
    }

    /**
     * @return static
     */
    public function startPostScripts(): static
    {
        $this->assertHasFlag(self::RUNNING);
        $this->assertHasNotFlag(self::RUNNING_STEPS);

        return $this->withAddedFlag(self::RUNNING_POST_SCRIPTS);
    }

    /**
     * @return static
     */
    public function donePostScripts(): static
    {
        $this->assertHasFlag(self::RUNNING);
        $this->assertHasNotFlag(self::RUNNING_STEPS);
        $this->assertHasFlag(self::RUNNING_POST_SCRIPTS);

        return $this->withRemovedFlag(self::RUNNING_POST_SCRIPTS);
    }

    /**
     * @return static
     */
    public function withError(): static
    {
        return new self($this->flags, $this->errors + 1);
    }

    /**
     * @return static
     */
    public function stop(): static
    {
        $this->assertHasNotFlag(self::STOP);

        return new self(self::STOP, $this->errors);
    }

    /**
     * @return static
     */
    public function stopWithFatal(): static
    {
        $this->assertHasNotFlag(self::STOP);

        return new self(self::STOP_FATAL | self::STOP, $this->errors);
    }

    /**
     * @return static
     */
    public function ensureStopped(): static
    {
        if ($this->isStopped()) {
            return clone $this;
        }

        return new self(self::STOP, $this->errors);
    }

    /**
     * @return static
     */
    public function reset(): static
    {
        return new self(self::IDLE);
    }

    /**
     * @return bool
     */
    public function isRunning(): bool
    {
        return $this->hasFlag(self::RUNNING);
    }

    /**
     * @return bool
     */
    public function isRunningSteps(): bool
    {
        return $this->hasFlag(self::RUNNING_STEPS);
    }

    /**
     * @return bool
     */
    public function isRunningPreScripts(): bool
    {
        return $this->hasFlag(self::RUNNING_PRE_SCRIPTS);
    }

    /**
     * @return bool
     */
    public function isRunningPostScripts(): bool
    {
        return $this->hasFlag(self::RUNNING_POST_SCRIPTS);
    }

    /**
     * @return bool
     */
    public function isStopped(): bool
    {
        return $this->hasFlag(self::STOP);
    }

    /**
     * @return bool
     */
    public function isCompleted(): bool
    {
        return $this->hasFlag(self::STOP)
            && !$this->hasFlag(self::STOP_FATAL);
    }

    /**
     * @return bool
     */
    public function isStoppedWithFatal(): bool
    {
        return $this->hasFlag(self::STOP_FATAL);
    }

    /**
     * @return bool
     */
    public function isErrored(): bool
    {
        return $this->errors > 0;
    }

    /**
     * @return int<0, max>
     */
    public function errors(): int
    {
        return $this->errors;
    }

    /**
     * @param int $flag
     * @return static
     */
    private function withAddedFlag(int $flag): static
    {
        return new self($this->flags | $flag, $this->errors);
    }

    /**
     * @param int $flag
     * @return static
     */
    private function withRemovedFlag(int $flag): static
    {
        return new self($this->flags & ~$flag, $this->errors);
    }

    /**
     * @param int $flag
     * @return bool
     */
    private function hasFlag(int $flag): bool
    {
        return ($this->flags & $flag) === $flag;
    }

    /**
     * @param int $flag
     * @return void
     */
    private function assertIsFlag(int $flag): void
    {
        if ($this->flags !== $flag) {
            throw new \Error('Unexpected steps run status.');
        }
    }

    /**
     * @param int $flag
     * @return void
     */
    private function assertHasFlag(int $flag): void
    {
        if (!$this->hasFlag($flag)) {
            throw new \Error('Unexpected steps run status.');
        }
    }

    /**
     * @param int $flag
     * @return void
     */
    private function assertHasNotFlag(int $flag): void
    {
        if ($this->hasFlag($flag)) {
            throw new \Error('Unexpected steps run status.');
        }
    }
}
