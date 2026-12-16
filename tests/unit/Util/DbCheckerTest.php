<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Util;

use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\ExecutableFinder;
use WeCodeMore\WpStarter\Env\WordPressEnvBridge;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\DbChecker;
use WeCodeMore\WpStarter\Util\SystemProcess;

#[CoversClass(DbChecker::class)]
class DbCheckerTest extends TestCase
{
    #[Test]
    #[DataProvider('provideCheckVars')]
    public function checkUsesCheckVarsAlreadyInEnv(bool $exists, bool $installed): void
    {
        $values = [DbChecker::WPDB_EXISTS => $exists, DbChecker::WP_INSTALLED => $installed];
        $env = \Mockery::mock(WordPressEnvBridge::class);
        $env->allows('has')->andReturnTrue();
        $env->allows('read')->andReturnUsing(static fn (string $name): bool => $values[$name]);
        $env->shouldNotReceive('readMany', 'write');

        $checker = $this->factoryChecker($env);
        $checker->check();

        static::assertSame($exists, $checker->dbExists());
        static::assertSame($installed, $checker->isInstalled());
    }

    #[Test]
    #[DataProvider('provideIncompleteEnv')]
    public function incompleteEnvMarksEverythingAsMissing(array $values): void
    {
        $env = \Mockery::mock(WordPressEnvBridge::class);
        $env->allows('has')->andReturnFalse();
        /** @var array<string, string> $values */
        $env->expects('readMany')->once()->andReturn($values + [
            'DB_HOST' => 'localhost',
            'DB_PASSWORD' => 'secret',
            'DB_TABLE_PREFIX' => 'wp_',
        ]);
        $env->expects('write')->with(DbChecker::WPDB_ENV_VALID, '');
        $env->expects('write')->with(DbChecker::WPDB_EXISTS, '');
        $env->expects('write')->with(DbChecker::WP_INSTALLED, '');

        $checker = $this->factoryChecker($env);

        static::assertFalse($checker->dbExists());
        static::assertFalse($checker->isInstalled());
    }

    #[Test]
    public function mysqlcheckFailsWithoutDb(): void
    {
        $env = \Mockery::mock(WordPressEnvBridge::class);
        $env->allows('has')->andReturnFalse();
        $env->allows('readMany')->andReturn(['DB_USER' => '', 'DB_NAME' => '']);
        $env->allows('write');
        $finder = \Mockery::mock(ExecutableFinder::class);
        $finder->shouldNotReceive('find');
        $process = \Mockery::mock(SystemProcess::class);
        $process->shouldNotReceive('executeSilently');

        static::assertFalse($this->factoryChecker($env, $process, $finder)->mysqlcheck());
    }

    #[Test]
    public function mysqlcheckFailsWhenBinaryIsNotFound(): void
    {
        $io = new TestIo();
        $finder = \Mockery::mock(ExecutableFinder::class);
        $finder->expects('find')->with('mysqlcheck')->andReturnNull();
        $process = \Mockery::mock(SystemProcess::class);
        $process->shouldNotReceive('executeSilently');

        $checker = $this->factoryExistingDbChecker(['DB_NAME' => 'wp'], $process, $finder, $io);

        static::assertFalse($checker->mysqlcheck());
        static::assertTrue($io->hasErrorThatMatches('/mysqlcheck/i'));
    }

    #[Test]
    public function mysqlcheckReportsFailedCheck(): void
    {
        $io = new TestIo();
        $process = \Mockery::mock(SystemProcess::class);
        $process->expects('executeSilently')->andReturnFalse();

        $checker = $this->factoryExistingDbChecker(['DB_NAME' => 'wp'], $process, null, $io);

        static::assertFalse($checker->mysqlcheck());
        static::assertTrue($io->hasErrorThatMatches('/fail/i'));
    }

    #[Test]
    #[DataProvider('provideHosts')]
    public function mysqlcheckPassesValuesAsPlaceholders(string $host, array $expected): void
    {
        $command = '';
        $args = [];
        $process = \Mockery::mock(SystemProcess::class);
        $process->expects('executeSilently')->andReturnUsing(
            static function (string $cmd, ?string $cwd, array $env) use (&$command, &$args): bool {
                $command = $cmd;
                $args = $env;
                return true;
            }
        );

        $values = [
            'DB_HOST' => $host,
            'DB_NAME' => 'wp_db',
            'DB_USER' => 'wp_user',
            'DB_PASSWORD' => "s3cr\$t \"q'",
        ];

        static::assertTrue($this->factoryExistingDbChecker($values, $process)->mysqlcheck());

        /** @var array<string, string> $expected */
        $expected += ['user' => 'wp_user', 'password' => "s3cr\$t \"q'"];
        foreach (['host', 'port', 'socket', 'user', 'password'] as $option) {
            /** @var array<string, string> $args */
            static::assertSame(
                $expected[$option] ?? null,
                $this->optionValue($command, $args, $option)
            );
        }
        static::assertContains('wp_db', $args);
        static::assertStringNotContainsString('s3cr', $command);
        static::assertStringNotContainsString('wp_db', $command);
    }

    #[Test]
    public function mysqlcheckOmitsEmptyPassword(): void
    {
        $command = '';
        $args = [];
        $process = \Mockery::mock(SystemProcess::class);
        $process->expects('executeSilently')->andReturnUsing(
            static function (string $cmd, ?string $cwd, array $env) use (&$command, &$args): bool {
                $command = $cmd;
                $args = $env;
                return true;
            }
        );

        $values = ['DB_NAME' => 'wp', 'DB_USER' => 'root'];
        $checker = $this->factoryExistingDbChecker($values, $process);

        static::assertTrue($checker->mysqlcheck());
        /** @var array<string, string> $args */
        static::assertSame('root', $this->optionValue($command, $args, 'user'));
        static::assertNull($this->optionValue($command, $args, 'password'));
    }

    /**
     * @return iterable<string, array{bool, bool}>
     */
    public static function provideCheckVars(): iterable
    {
        yield 'installed' => [true, true];
        yield 'db exists, not installed' => [true, false];
        yield 'no db' => [false, false];
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function provideIncompleteEnv(): iterable
    {
        yield 'no user' => [['DB_USER' => '', 'DB_NAME' => 'wp']];
        yield 'no name' => [['DB_USER' => 'root', 'DB_NAME' => '']];
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function provideHosts(): iterable
    {
        yield 'empty' => ['', ['host' => 'localhost']];
        yield 'host' => ['db.example.com', ['host' => 'db.example.com']];
        yield 'host and port' => [
            'db.example.com:3307',
            ['host' => 'db.example.com', 'port' => '3307'],
        ];
        yield 'port only' => [':3307', ['host' => 'localhost', 'port' => '3307']];
        yield 'socket' => [
            'localhost:/var/run/mysqld/mysqld.sock',
            ['host' => 'localhost', 'socket' => '/var/run/mysqld/mysqld.sock'],
        ];
        yield 'socket only' => [
            ':/tmp/mysql.sock',
            ['host' => 'localhost', 'socket' => '/tmp/mysql.sock'],
        ];
        yield 'IPv6' => ['[::1]', ['host' => '::1']];
        yield 'IPv6 and port' => [
            '[2001:db8::1]:3307',
            ['host' => '2001:db8::1', 'port' => '3307'],
        ];
    }

    /**
     * @param WordPressEnvBridge $env
     * @param SystemProcess|null $process
     * @param ExecutableFinder|null $finder
     * @param TestIo|null $io
     * @return DbChecker
     */
    private function factoryChecker(
        WordPressEnvBridge $env,
        ?SystemProcess $process = null,
        ?ExecutableFinder $finder = null,
        ?TestIo $io = null
    ): DbChecker {

        return new DbChecker(
            $env,
            $this->factoryIo($io),
            $process ?? \Mockery::mock(SystemProcess::class),
            $finder ?? \Mockery::mock(ExecutableFinder::class)
        );
    }

    /**
     * @param array<string, string|bool> $values
     */
    private function factoryExistingDbChecker(
        array $values,
        SystemProcess $process,
        ?ExecutableFinder $finder = null,
        ?TestIo $io = null
    ): DbChecker {

        // Knowing the DB exists requires a real DB connection: the check result comes from env.
        $values[DbChecker::WPDB_EXISTS] = true;
        $env = \Mockery::mock(WordPressEnvBridge::class);
        $env->allows('has')->andReturnUsing(
            static fn (string $name): bool => isset($values[$name])
        );
        $env->allows('read')->andReturnUsing(
            static fn (string $name): string|bool|null => $values[$name] ?? null
        );

        if ($finder === null) {
            /** @var ExecutableFinder&MockInterface $finder */
            $finder = \Mockery::mock(ExecutableFinder::class);
            $finder->allows('find')->with('mysqlcheck')->andReturn('/usr/bin/mysqlcheck');
        }

        return $this->factoryChecker($env, $process, $finder, $io);
    }

    /**
     * @param array<string, string> $args
     */
    private function optionValue(string $command, array $args, string $option): ?string
    {
        if (preg_match('/--' . $option . '="\$\{:(\w+)}"/', $command, $matches) !== 1) {
            return null;
        }

        return $args[$matches[1]] ?? null;
    }
}
