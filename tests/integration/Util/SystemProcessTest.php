<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Integration\Util;

use Composer\IO\IOInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\SystemProcess;

#[CoversClass(SystemProcess::class)]
class SystemProcessTest extends TestCase
{
    private const OUTPUT_SCRIPT = <<<'PHP'
        <?php
        echo "out-line\n";
        fwrite(STDERR, "err-line\n");
        exit((int) ($argv[1] ?? 0));
        PHP;

    #[Test]
    public function executeWritesProcessOutputToIo(): void
    {
        $io = new TestIo();

        $ok = $this->factoryProcess($io)->execute($this->phpCommand(self::OUTPUT_SCRIPT));

        static::assertTrue($ok);
        static::assertTrue($io->hasOutputThatMatches('/out-line/'));
        static::assertTrue($io->hasErrorThatMatches('/err-line/'));
    }

    #[Test]
    public function executeReturnsFalseAndWritesErrorsOnFailure(): void
    {
        $io = new TestIo();

        $ok = $this->factoryProcess($io)->execute($this->phpCommand(self::OUTPUT_SCRIPT, '3'));

        static::assertFalse($ok);
        static::assertNotSame([], $io->errors());
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function provideVerbosity(): iterable
    {
        yield 'normal process, normal IO' => [IOInterface::NORMAL, IOInterface::NORMAL, true];
        yield 'verbose process, normal IO' => [IOInterface::VERBOSE, IOInterface::NORMAL, false];
        yield 'verbose process, verbose IO' => [IOInterface::VERBOSE, IOInterface::VERBOSE, true];
        yield 'quiet process, verbose IO' => [IOInterface::QUIET, IOInterface::VERBOSE, false];
    }

    #[Test]
    #[DataProvider('provideVerbosity')]
    public function executeOutputDependsOnVerbosity(
        int $processVerbosity,
        int $ioVerbosity,
        bool $hasOutput
    ): void {

        /** @var 1|2|4|8|16 $ioVerbosity */
        $io = new TestIo($ioVerbosity);
        $process = $this->factoryProcess($io);

        $ok = $process->execute($this->phpCommand(self::OUTPUT_SCRIPT), null, $processVerbosity);

        static::assertTrue($ok);
        static::assertSame($hasOutput, $io->hasOutputThatMatches('/out-line/'));
        static::assertSame($hasOutput, $io->hasErrorThatMatches('/err-line/'));
    }

    #[Test]
    public function executeCapturingReturnsOutputAndStatus(): void
    {
        $io = new TestIo();
        $process = $this->factoryProcess($io);

        [$out, $err, $ok, $error] = $process->executeCapturing($this->phpCommand(self::OUTPUT_SCRIPT));

        static::assertSame('out-line', trim($out));
        static::assertSame('err-line', trim($err));
        static::assertTrue($ok);
        static::assertNull($error);
        static::assertSame([], $io->outputs());
        static::assertSame([], $io->errors());
    }

    #[Test]
    public function executeCapturingReturnsExceptionOnFailure(): void
    {
        $command = $this->phpCommand(self::OUTPUT_SCRIPT, '2');

        [$out, $err, $ok, $error] = $this->factoryProcess()->executeCapturing($command);

        static::assertSame('out-line', trim($out));
        static::assertSame('err-line', trim($err));
        static::assertFalse($ok);
        static::assertInstanceOf(\Throwable::class, $error);
    }

    #[Test]
    public function executeSilentlyWritesNothing(): void
    {
        $io = new TestIo(IOInterface::DEBUG);
        $process = $this->factoryProcess($io);

        static::assertTrue($process->executeSilently($this->phpCommand(self::OUTPUT_SCRIPT)));
        static::assertFalse($process->executeSilently($this->phpCommand(self::OUTPUT_SCRIPT, '1')));
        static::assertSame('', $io->allOutput());
    }

    #[Test]
    public function processRunsInRootByDefaultOrInGivenDir(): void
    {
        $root = $this->createTempDir();
        $other = $this->createTempDir();
        $process = $this->factoryProcess(null, $root);
        $command = $this->phpCommand('<?php echo getcwd();');

        [$defaultCwd] = $process->executeCapturing($command);
        [$givenCwd] = $process->executeCapturing($command, $other);

        static::assertSame($this->realpath($root), $this->realpath($defaultCwd));
        static::assertSame($this->realpath($other), $this->realpath($givenCwd));
    }

    #[Test]
    public function withEnvironmentPassesVariablesToProcess(): void
    {
        $process = $this->factoryProcess()->withEnvironment(['WPS_TEST_FOO' => 'I ran with env!']);

        $command = $this->phpCommand("<?php echo getenv('WPS_TEST_FOO');");

        [$out] = $process->executeCapturing($command);

        static::assertSame('I ran with env!', $out);
    }

    #[Test]
    public function executeSilentlyMergesEnvironmentAndResolvesPlaceholders(): void
    {
        $target = $this->createTempDir() . '/out.txt';
        $script = <<<'PHP'
            <?php
            file_put_contents($argv[1], getenv('WPS_TEST_FOO') . '|' . $argv[2]);
            PHP;
        $command = $this->phpCommand($script, $target) . ' "${:WPS_TEST_ARG}"';
        $process = $this->factoryProcess()->withEnvironment(['WPS_TEST_FOO' => 'foo']);

        $ok = $process->executeSilently($command, null, ['WPS_TEST_ARG' => "it's a value & more"]);

        static::assertTrue($ok);
        static::assertSame("foo|it's a value & more", file_get_contents($target));
    }

    /**
     * @param TestIo|null $io
     * @param string|null $root
     * @return SystemProcess
     */
    private function factoryProcess(?TestIo $io = null, ?string $root = null): SystemProcess
    {
        $paths = $this->factoryPaths($root ?? $this->createTempDir());

        return new SystemProcess($paths, $this->factoryIo($io));
    }

    /**
     * @param string $code
     * @param string ...$args
     * @return string
     */
    private function phpCommand(string $code, string ...$args): string
    {
        $script = $this->createTempDir() . '/script.php';
        file_put_contents($script, $code);

        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script);
        foreach ($args as $arg) {
            $command .= ' ' . escapeshellarg($arg);
        }

        return $command;
    }

    /**
     * @param string $path
     * @return string
     */
    private function realpath(string $path): string
    {
        return str_replace('\\', '/', (string) realpath(trim($path)));
    }
}
