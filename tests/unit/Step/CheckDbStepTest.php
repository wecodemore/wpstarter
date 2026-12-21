<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Step;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Env\WordPressEnvBridge;
use WeCodeMore\WpStarter\Step\CheckDbStep;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Util\DbChecker;
use WeCodeMore\WpStarter\Util\Paths;

#[CoversClass(CheckDbStep::class)]
class CheckDbStepTest extends TestCase
{
    #[Test]
    #[DataProvider('provideSettings')]
    public function enabledSectionBasedOnConfig(mixed $setting, string|bool $mode): void
    {
        $hasChecked = random_int(1, 100) > 50;
        $expectedHasCheckedTimes = ($mode === false) ? 0 : 1;
        $expectedAllowed = ($mode !== false) && !$hasChecked;

        $dbChecker = \Mockery::mock(DbChecker::class);
        $dbChecker
            ->expects('hasChecked')
            ->times($expectedHasCheckedTimes)
            ->andReturn($hasChecked);

        [$step, $config, $paths] = $this->factoryStep([Config::DB_CHECK => $setting], $dbChecker);

        static::assertSame($expectedAllowed, $step->allowed($config, $paths));
        $condition = $step->conditionsNotMet();

        if ($mode === false) {
            static::assertMatchesRegularExpression('/disabled.+?config/i', $condition);
        } elseif ($expectedAllowed) {
            static::assertSame('', $condition);
        } elseif ($hasChecked) {
            static::assertMatchesRegularExpression('/already/i', $condition);
        }
    }

    /**
     * @return iterable<string, array{mixed, "mysqli"|"health"|"auto"|bool}>
     */
    public static function provideSettings(): iterable
    {
        yield 'true' => ['true', DbChecker::CHECK_AUTO];
        yield '1' => ['1', DbChecker::CHECK_AUTO];
        yield 'false' => ['false', false, false];
        yield '0' => ['0', false];
        yield 'no' => ['no', false];
        yield 'health' => ['health', DbChecker::CHECK_MYSQLCHECK];
        yield 'HEALTH' => ['HEALTH', DbChecker::CHECK_MYSQLCHECK];
        yield 'mysqli' => ['mysqli', DbChecker::CHECK_MYSQLI];
        yield 'mySQLi' => ['mySQLi', DbChecker::CHECK_MYSQLI];
        yield 'invalid config string' => ['lorem ipsum', false];
        yield 'invalid config number' => [32, false];
        yield 'invalid config array' => [[], false];
    }

    /**
     * @return array{CheckDbStep, Config, Paths}
     */
    private function factoryStep(array $settings, DbChecker|null $dbChecker = null): array
    {
        $dbChecker ??= \Mockery::mock(DbChecker::class);

        $paths = $this->factoryPaths();
        /** @var array{"db-check": mixed} $settings */
        $config = $this->factoryConfig($settings, $paths);

        $env = \Mockery::mock(WordPressEnvBridge::class);
        $env->allows('readMany')
            ->with('DB_NAME', 'DB_USER')
            ->andReturn(['DB_NAME' => 'wp', 'DB_USER' => 'wp']);

        $step = new CheckDbStep($this->factoryLocator($paths, $config, $dbChecker, $env));

        return [$step, $config, $paths];
    }
}
