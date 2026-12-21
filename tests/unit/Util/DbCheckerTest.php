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
use WeCodeMore\WpStarter\Config\Config;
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
        $env = $this->factoryEnv($values);
        $env->shouldNotReceive('write');

        $checker = $this->factoryChecker($env);
        $checker->check();

        static::assertSame($exists, $checker->dbExists());
        static::assertSame($installed, $checker->isInstalled());
    }

    #[Test]
    #[DataProvider('provideIncompleteEnv')]
    public function incompleteEnvMarksEverythingAsMissing(array $values): void
    {
        /** @var array<string, string> $values */
        $env = $this->factoryEnv($values);
        $env->expects('write')->with(DbChecker::WPDB_ENV_VALID, '');
        $env->expects('write')->with(DbChecker::WPDB_EXISTS, '');
        $env->expects('write')->with(DbChecker::WP_INSTALLED, '');

        $checker = $this->factoryChecker($env);
        $checker->check();
        static::assertFalse($checker->dbExists());
        static::assertFalse($checker->isInstalled());
    }

    #[Test]
    public function mysqlcheckFailsWhenBinaryIsNotFound(): void
    {
        $finder = \Mockery::mock(ExecutableFinder::class);
        $finder->expects('find')->with('mysqlcheck')->andReturnNull();
        $process = \Mockery::mock(SystemProcess::class);
        $process->shouldNotReceive('executeSilently');

        $env = $this->factoryEnv(['DB_NAME' => 'wp', 'DB_USER' => 'wp']);
        $env->allows('write');

        $checker = $this->factoryChecker(
            $env,
            $process,
            $finder,
            new TestIo(),
            DbChecker::CHECK_MYSQLCHECK
        );

        static::assertFalse($checker->check());
        static::assertMatchesRegularExpression('/mysqlcheck.+?not.+?found/i', $checker->error());
    }

    #[Test]
    public function mysqlcheckReportsFailedCheck(): void
    {
        $io = new TestIo();
        $process = \Mockery::mock(SystemProcess::class);
        $process->expects('executeSilently')->andReturnFalse();

        $checker = $this->factoryChecker(
            ['DB_NAME' => 'wp', 'DB_USER' => 'wp'],
            $process,
            null,
            $io,
            DbChecker::CHECK_MYSQLCHECK
        );

        static::assertFalse($checker->check());
        static::assertMatchesRegularExpression('/mysqlcheck.+?failed/i', $checker->error());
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
        $env = $this->factoryEnv($values);
        $env->allows('write');

        static::assertTrue($this->factoryChecker($env, $process)->check());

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

        $env = $this->factoryEnv(['DB_NAME' => 'wp', 'DB_USER' => 'root']);
        $env->allows('write');

        $checker = $this->factoryChecker(
            $env,
            $process,
            null,
            setting: DbChecker::CHECK_MYSQLCHECK
        );

        static::assertTrue($checker->check());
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
     * @param array<string, mixed> $env
     * @param SystemProcess|null $process
     * @param ExecutableFinder|null $finder
     * @param TestIo|null $io
     * @param string|bool $setting
     * @return DbChecker
     */
    private function factoryChecker(
        array|WordPressEnvBridge $env = [],
        ?SystemProcess $process = null,
        ?ExecutableFinder $finder = null,
        ?TestIo $io = null,
        string|bool $setting = true
    ): DbChecker {

        if (is_array($env)) {
            $env = $this->factoryEnv($env);
        }

        if ($finder === null) {
            $finder = \Mockery::mock(ExecutableFinder::class);
            $finder->allows('find')->with('mysqlcheck')->andReturn('mysqlcheck');
        }

        return new DbChecker(
            $env,
            $this->factoryIo($io),
            $this->factoryConfig([Config::DB_CHECK => $setting]),
            $process ?? \Mockery::mock(SystemProcess::class),
            $finder
        );
    }

    /**
     * @param array $values
     * @return WordPressEnvBridge&MockInterface
     */
    private function factoryEnv(array $values = []): WordPressEnvBridge
    {
        $env = \Mockery::mock(WordPressEnvBridge::class);
        $env->allows('has')->andReturnUsing(
            static function (string $key) use (&$values): bool {
                return array_key_exists($key, $values);
            }
        );
        $env->allows('read')->andReturnUsing(
            static function (string $key) use (&$values): mixed {
                return $values[$key] ?? null;
            }
        );
        $env->allows('readMany')->andReturnUsing(
            /** @return array<string, mixed> */
            static function (string ...$names) use (&$values): array {
                $many = [];
                foreach ($names as $name) {
                    $many[$name] = $values[$name] ?? null;
                }
                return $many;
            }
        );

        return $env;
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
