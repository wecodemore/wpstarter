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
use WeCodeMore\WpStarter\Step\FlushEnvCacheStep;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Tests\TestCase;

#[CoversClass(FlushEnvCacheStep::class)]
class FlushEnvCacheStepTest extends TestCase
{
    #[Test]
    #[DataProvider('provideEnvDirs')]
    public function runDeletesCacheFileInEnvDir(array $settings, string $cacheFile): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, [$cacheFile => '<?php return [];']);
        $paths = $this->factoryPaths($dir);
        /** @var array<string, string> $settings */
        $config = $this->factoryConfig($settings, $paths);
        $step = new FlushEnvCacheStep($this->factoryLocator($paths, $config));

        static::assertTrue($step->allowed($config, $paths));
        static::assertSame(Step::SUCCESS, $step->run($config, $paths));
        static::assertFileDoesNotExist("{$dir}/{$cacheFile}");
    }

    #[Test]
    public function notAllowedWhenCacheFileDoesNotExist(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, ['.env.cached.php' => '<?php return [];']);
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig([Config::ENV_DIR => 'env'], $paths);
        $step = new FlushEnvCacheStep($this->factoryLocator($paths, $config));

        static::assertFalse($step->allowed($config, $paths));
        static::assertFileExists("{$dir}/.env.cached.php");
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function provideEnvDirs(): iterable
    {
        yield 'no env-dir' => [[], '.env.cached.php'];
        yield 'env-dir' => [[Config::ENV_DIR => 'env'], 'env/.env.cached.php'];
    }
}
