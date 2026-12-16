<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Util;

use Composer\IO\IOInterface;
use Symfony\Component\Process\Process;
use WeCodeMore\WpStarter\Io\Io;

class SystemProcess
{
    /** @var array<2|4, callable(string,string):void> */
    private array $printers = [];

    /** @var array<string, string> */
    private array $environment = [];

    /**
     * @param Paths $paths
     * @param Io $io
     */
    public function __construct(
        private readonly Paths $paths,
        private readonly Io $io
    ) {
    }

    /**
     * @param array<string, string> $environment
     * @return SystemProcess
     */
    public function withEnvironment(array $environment): SystemProcess
    {
        $this->environment = $environment;

        return $this;
    }

    /**
     * @param string $command
     * @param string|null $cwd
     * @param int $verbosity
     * @return bool
     */
    public function execute(
        string $command,
        ?string $cwd = null,
        int $verbosity = IOInterface::NORMAL
    ): bool {

        if ($verbosity <= IOInterface::QUIET) {
            return $this->executeSilently($command, $cwd);
        }

        try {
            if (!is_string($cwd)) {
                $cwd = $this->paths->root();
            }
            $process = $this->factoryProcess($command, $cwd);
            $process->mustRun($this->factoryPrinter($verbosity));

            return $process->isSuccessful();
        } catch (\Throwable $exception) {
            $lines = array_map('rtrim', explode("\n", $exception->getMessage()));
            array_walk($lines, $this->io->writeError(...));

            return false;
        }
    }

    /**
     * @param string $command
     * @param string|null $cwd
     * @return array{string, string, bool, \Throwable|null}
     */
    public function executeCapturing(string $command, ?string $cwd = null): array
    {
        $out = '';
        $err = '';
        $printer = static function (string $type, string $buffer) use (&$out, &$err): void {
            ($type === Process::ERR) ? ($err .= $buffer) : ($out .= $buffer);
        };

        try {
            if (!is_string($cwd)) {
                $cwd = $this->paths->root();
            }
            $process = $this->factoryProcess($command, $cwd);
            $process->mustRun($printer);
            return [$out, $err, $process->isSuccessful(), null];
        } catch (\Throwable $exception) {
            return [$out, $err, false, $exception];
        }
    }

    /**
     * @param string $command
     * @param string|null $cwd
     * @param array<string, string> $environment Merged with the instance environment, for this
     *        call only. Can be used for Symfony Process `"${:NAME}"` placeholders in the command.
     * @return bool
     */
    public function executeSilently(
        string $command,
        ?string $cwd = null,
        array $environment = []
    ): bool {

        try {
            if (!is_string($cwd)) {
                $cwd = $this->paths->root();
            }
            $process = $this->factoryProcess($command, $cwd, $environment);
            $process->disableOutput()->mustRun();

            return $process->isSuccessful();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param string $command
     * @param string|null $cwd
     * @param array<string, string> $environment
     * @return Process
     */
    private function factoryProcess(
        string $command,
        ?string $cwd = null,
        array $environment = []
    ): Process {

        $environment = array_merge($this->environment, $environment);

        return Process::fromShellCommandline($command, $cwd, $environment ?: null);
    }

    /**
     * @param int $verbosity
     * @return callable(string,string):void
     */
    private function factoryPrinter(int $verbosity = IOInterface::NORMAL): callable
    {
        $verbose = $verbosity >= IOInterface::VERBOSE;
        $key = $verbose ? IOInterface::VERBOSE : IOInterface::NORMAL;
        if (!isset($this->printers[$key])) {
            $this->printers[$key] = function (string $type, string $buffer) use ($verbose): void {
                foreach (explode("\n", $buffer) as $line) {
                    $line = rtrim($line);
                    if ($line === '') {
                        continue;
                    }

                    $isError = $type === Process::ERR;
                    match (true) {
                        ($isError && $verbose) => $this->io->writeErrorIfVerbose($line),
                        $isError => $this->io->writeError($line),
                        $verbose => $this->io->writeIfVerbose($line),
                        default => $this->io->write($line),
                    };
                }
            };
        }

        return $this->printers[$key];
    }
}
