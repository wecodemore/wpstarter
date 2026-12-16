<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Step;

use Composer\Composer;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Util\Locator;
use WeCodeMore\WpStarter\Util\OverwriteHelper;
use WeCodeMore\WpStarter\Util\Paths;
use WeCodeMore\WpStarter\Util\SelectedStepsFactory;

/**
 * A step whose routine consists in running other steps routines.
 *
 * This is used as main "task runner" for WP Starter.
 */
final class Steps implements PostProcessStep, \Countable
{
    private readonly Io $io;
    private readonly OverwriteHelper $overwriteHelper;
    private StepsRunStatus $status;

    /** @var \SplObjectStorage<Step,null> */
    private \SplObjectStorage $steps;

    /** @var \SplObjectStorage<PostProcessStep,null>|null */
    private \SplObjectStorage|null $postProcessSteps = null;

    /** @var array<string, list<string>>|null  */
    private array|null $scripts = null;

    /**
     * @param Locator $locator
     * @param Composer $composer
     * @return Steps
     */
    public static function fullMode(Locator $locator, Composer $composer): Steps
    {
        return new static($locator, $composer, false);
    }

    /**
     * @param Locator $locator
     * @param Composer $composer
     * @return Steps
     */
    public static function partialMode(Locator $locator, Composer $composer): Steps
    {
        return new static($locator, $composer, true);
    }

    /**
     * @param Locator $locator
     * @param Composer $composer
     * @param bool $isPartialMode
     */
    private function __construct(
        private readonly Locator $locator,
        private readonly Composer $composer,
        private readonly bool $isPartialMode
    ) {

        $this->io = $locator->io();
        $this->overwriteHelper = $locator->overwriteHelper();
        $this->steps = new \SplObjectStorage();
        $this->status = StepsRunStatus::inititalize();
    }

    /**
     * @return int<0, max>
     */
    public function count(): int
    {
        return $this->steps->count();
    }

    /**
     * @return string
     */
    public function name(): string
    {
        return 'wpstarter';
    }

    /**
     * @param Step $step
     * @param Step ...$steps
     * @return Steps
     */
    public function addStep(Step $step, Step ...$steps): Steps
    {
        if (!$this->status->isRunning() || $this->status->isRunningPreScripts()) {
            $this->steps->offsetSet($step);
            foreach ($steps as $otherStep) {
                $this->steps->offsetSet($otherStep);
            }
        }

        return $this;
    }

    /**
     * @param Step $step
     * @param Step ...$steps
     * @return Steps
     */
    public function removeStep(Step $step, Step ...$steps): Steps
    {
        if (!$this->status->isRunning() || $this->status->isRunningPreScripts()) {
            $this->steps->offsetUnset($step);
            foreach ($steps as $otherStep) {
                $this->steps->offsetUnset($otherStep);
            }
        }

        return $this;
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return bool
     */
    public function allowed(Config $config, Paths $paths): bool
    {
        return true;
    }

    /**
     * @return bool
     */
    public function hadBlockingStepFailure(): bool
    {
        return $this->status->isStoppedWithFatal();
    }

    /**
     * Process all added steps.
     *
     * "pre-wpstarter" script it is last chance to get steps to run added or removed.
     *
     * @param Config $config
     * @param Paths $paths
     * @return int
     */
    public function run(Config $config, Paths $paths): int
    {
        if ($this->status->isRunning()) {
            return Step::NONE;
        }

        $this->status = $this->status->reset()->start();

        /** @var array<string, list<string>> $scripts */
        $scripts = $config->get(Config::SCRIPTS)->unwrap();
        $this->scripts = $scripts;

        try {
            return $this->runSteps($config, $paths);
        } finally {
            $this->status = $this->status->ensureStopped();
            $this->postProcessSteps = null;
        }
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return int
     */
    private function runSteps(Config $config, Paths $paths): int
    {
        $this->status = $this->status->startPreScripts();
        $this->runStepScripts($this, 'pre-');
        $this->status = $this->status->donePreScripts();

        // We check here because "pre" scripts can add or remove steps.
        if ($this->count() === 0) {
            return Step::NONE;
        }

        $this->steps->rewind();
        $this->status = $this->status->startRunningSteps();
        while ($this->steps->valid()) {
            $step = $this->steps->current();
            if (!$this->runStep($step, $config, $paths)) {
                $this->status = $this->status->stopWithFatal();

                return Step::ERROR;
            }

            $this->steps->next();
        }
        $this->status = $this->status->doneRunningSteps();

        $this->postProcess($this->io);

        $this->status = $this->status->startPostScripts();
        $this->runStepScripts($this, 'post-', Step::SUCCESS);
        $this->status = $this->status->donePostScripts();

        $this->status = $this->status->stop();

        return $this->finalMessage();
    }

    /**
     * @return string
     */
    public function error(): string
    {
        $errors = $this->status->errors();

        return ($errors === 1)
            ? 'One WP Starter step failed, the project might not be configured properly.'
            : "{$errors} WP Starter steps failed, project might not be configured properly.";
    }

    /**
     * @return string
     */
    public function success(): string
    {
        return 'WP Starter finished successfully!';
    }

    /**
     * Runs after all steps have been processed bay calling post process method on all steps.
     *
     * @param Io $io
     * @return void
     */
    public function postProcess(Io $io): void
    {
        if ($this->status->isRunningSteps() || ($this->postProcessSteps === null)) {
            return;
        }

        $postProcessSteps = $this->postProcessSteps;
        $this->postProcessSteps = null;

        $postProcessSteps->rewind();
        while ($postProcessSteps->valid()) {
            $step = $postProcessSteps->current();
            $io->writeIfVerbose('Running post-processing for step "' . $step->name() . '"...');
            $step->postProcess($io);
            $postProcessSteps->next();
        }
    }

    /**
     * @param Step $step
     * @param Config $config
     * @param Paths $paths
     * @return bool
     */
    private function runStep(Step $step, Config $config, Paths $paths): bool
    {
        $name = $step->name();
        if ($name === '') {
            return true;
        }

        $this->io->writeIfVerbose("- Initializing <comment>'{$name}'</comment> step.");

        if (!$this->shouldProcess($step, $paths, $config)) {
            return true;
        }

        if (!$this->runStepScripts($step, 'pre-')) {
            return true;
        }

        if ($step instanceof PostProcessStep) {
            if ($this->postProcessSteps === null) {
                $this->postProcessSteps = new \SplObjectStorage();
            }
            $this->postProcessSteps->offsetSet($step);
        }

        try {
            $result = $step->run($config, $paths);
        } catch (\Throwable $throwable) {
            $this->printMessages($throwable->getMessage(), true);
            $result = self::ERROR;
        }

        $this->runStepScripts($step, 'post-', $result);

        return $this->continueOnStepResult($step, $result);
    }

    /**
     * @param Step $step
     * @param Paths $paths
     * @param Config $config
     * @return bool
     */
    private function shouldProcess(Step $step, Paths $paths, Config $config): bool
    {
        $name = $step->name();

        $comment = '';
        $process = $step->allowed($config, $paths);
        if (!$process) {
            $reason = ($step instanceof ConditionalStep)
                ? $step->conditionsNotMet()
                : 'requisites not met';
            $comment = sprintf("Step '%s' not executed: %s.", $name, $reason);
        }

        if ($process && ($step instanceof FileCreationStep)) {
            $path = $step->targetPath($paths);
            $process = $this->overwriteHelper->shouldOverwrite($path);
            $comment = $process ? '' : basename($path) . ' exists and will be preserved.';
        }

        $isSelected = $config->get(Config::IS_WPSTARTER_SELECTED_COMMAND)->is(true);
        if (!$isSelected && $process && ($step instanceof OptionalStep)) {
            $process = $step->askConfirm($config, $this->io);
            $comment = $process ? '' : $step->skipped();
        }

        if ($process) {
            return true;
        }

        $isSelected
            ? $this->io->writeComment($comment)
            : $this->io->writeIfVerbose("  - {$comment}");

        return false;
    }

    /**
     * @param Step $step
     * @param int $result
     * @return bool
     */
    private function continueOnStepResult(Step $step, int $result): bool
    {
        if ($result === Step::SUCCESS) {
            $this->printMessages($step->success(), false);
        }

        if (($result & Step::ERROR) === Step::ERROR) {
            $this->printMessages($step->error(), true);
            $this->status = $this->status->withError();
        }

        $continue = ($result !== Step::ERROR) || !($step instanceof BlockingStep);
        if (!$continue) {
            $this->finalMessage();
        }

        return $continue;
    }

    /**
     * @param Step $step
     * @param string $prefix
     * @param int $result
     * @return bool
     */
    private function runStepScripts(
        Step $step,
        string $prefix,
        int $result = Step::NONE
    ): bool {

        $name = $step->name();
        $scriptLabel = sprintf("'%s' scripts for '%s' step", rtrim($prefix, '-'), $name);
        $scriptName = $this->findScriptName($name, $prefix);
        $allStepScripts = $this->scripts[$scriptName] ?? [];
        if ($allStepScripts === []) {
            return true;
        }

        $validStepScripts = array_filter($allStepScripts, 'is_callable');

        $invalidScriptsCount = count($allStepScripts) - count($validStepScripts);
        if ($invalidScriptsCount > 0) {
            $message = ($invalidScriptsCount > 1)
                ? "Found {$invalidScriptsCount} invalid script callbacks for {$scriptLabel}, they"
                : "Found one invalid script callback for {$scriptLabel}, it";
            $this->io->writeErrorIfVerbose("{$message} will be ignored.");
        }

        if ($validStepScripts === []) {
            return true;
        }

        $this->io->writeIfVerbose("Start running {$scriptLabel}...");

        $continue = true;
        $exit = true;
        while ($continue && ($validStepScripts !== [])) {
            $script = array_shift($validStepScripts);
            [$stepHalted, $propagationStopped] = $this->handleScriptSignal(
                $this->runStepScript($script, $scriptLabel, $step, $result),
                $name,
                $prefix,
                $exit
            );
            if ($propagationStopped) {
                $continue = false;
            }
            if ($stepHalted) {
                $exit = false;
            }
        }

        return $exit;
    }

    /**
     * @param ScriptHaltSignal|null $signal
     * @param string $name
     * @param string $prefix
     * @param bool $exit
     * @return array{bool, bool}
     */
    private function handleScriptSignal(
        ?ScriptHaltSignal $signal,
        string $name,
        string $prefix,
        bool $exit
    ): array {

        if ($signal === null) {
            return [false, false];
        }

        $stepHalted = ($prefix === 'pre-') && $exit && $signal->isStepHalted();
        $propagationStopped = $signal->isPropagationStopped();
        $actions = [];
        if ($stepHalted) {
            $actions[] = 'halted step execution';
        }
        if ($propagationStopped) {
            $actions[] = 'stopped scripts propagation';
        }
        // E.g. a "halt step" signal from a "post-" script, which can't halt anything.
        $what = ($actions !== [])
            ? implode(' and ', $actions)
            : 'sent a halt signal with no effect';
        $message = "A '{$prefix}' script for '{$name}' step {$what}";
        $reason = $signal->reason();
        $message .= ($reason !== '') ? ": {$reason}" : '.';
        $this->io->writeComment($message);

        return [$stepHalted, $propagationStopped];
    }

    /**
     * @param string $name
     * @param string $prefix
     * @return string
     */
    private function findScriptName(string $name, string $prefix): string
    {
        $lowerName = strtolower($name);
        if (!$this->status->isRunningSteps()) {
            return $prefix . $lowerName;
        }

        foreach (array_keys($this->scripts ?? []) as $scriptName) {
            if (!str_starts_with($scriptName, $prefix)) {
                continue;
            }
            $noPrefix = substr($scriptName, strlen($prefix));
            $canonicalStepName = SelectedStepsFactory::findStepNameByAlias($noPrefix, [$lowerName]);
            if (($canonicalStepName ?? '') === '') {
                continue;
            }
            if ($scriptName !== ($prefix . $canonicalStepName)) {
                $this->io->writeComment(
                    "Script name '{$scriptName}' is deprecated, please use '{$prefix}{$name}'."
                );
            }

            return $scriptName;
        }

        return $prefix . $lowerName;
    }

    /**
     * @param callable $script
     * @param string $label
     * @param Step $step
     * @param int $result
     * @return ScriptHaltSignal|null
     */
    private function runStepScript(
        callable $script,
        string $label,
        Step $step,
        int $result
    ): ?ScriptHaltSignal {

        try {
            $return = $script($result, $step, $this->locator, $this->composer);
            if ($return instanceof ScriptHaltSignal) {
                return $return;
            }

            return null;
        } catch (\Throwable $error) {
            $this->io->writeErrorBlock("Error running {$label}:", $error->getMessage());

            return null;
        }
    }

    /**
     * @param string $message
     * @param bool $error
     * @return void
     */
    private function printMessages(string $message, bool $error = false): void
    {
        $error ? $this->io->writeErrorBlock($message) : $this->io->writeSuccess($message);
    }

    /**
     * @return int
     */
    private function finalMessage(): int
    {
        if ($this->isPartialMode) {
            return $this->status->isErrored() ? self::ERROR : self::SUCCESS;
        }

        usleep(250000);

        if (!$this->status->isErrored()) {
            $this->io->writeSuccessBlock($this->success());

            return self::SUCCESS;
        }

        $this->io->writeErrorBlock($this->error());
        if ($this->status->isCompleted()) {
            $this->io->write('<info>WP Starter finished with non-blocking errors.</info>', true);
        }

        return self::ERROR;
    }
}
