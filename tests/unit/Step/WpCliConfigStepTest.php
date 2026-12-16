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
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Step\WpCliConfigStep;
use WeCodeMore\WpStarter\Tests\TestCase;

#[CoversClass(WpCliConfigStep::class)]
class WpCliConfigStepTest extends TestCase
{
    #[Test]
    public function runWritesWpCliYmlWithWpPathAndRootWpConfigByDefault(): void
    {
        $dir = $this->createTempDir();
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig([], $paths);
        $step = new WpCliConfigStep($this->factoryLocator($paths, $config));

        $result = $step->run($config, $paths);

        static::assertSame(Step::SUCCESS, $result);
        static::assertSame("{$dir}/wp-cli.yml", $step->targetPath($paths));
        $yml = (string) file_get_contents("{$dir}/wp-cli.yml");
        static::assertMatchesRegularExpression('~^path:\s*public/wp\s*$~m', $yml);
        static::assertStringContainsString("WP_CONFIG_PATH={$dir}/wp-config.php", $yml);
    }

    #[Test]
    public function runUsesConfiguredWpConfigPath(): void
    {
        $dir = $this->createTempDir();
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig([Config::WP_CONFIG_PATH => "{$dir}/public"], $paths);
        $step = new WpCliConfigStep($this->factoryLocator($paths, $config));

        $result = $step->run($config, $paths);

        static::assertSame(Step::SUCCESS, $result);
        $yml = (string) file_get_contents("{$dir}/wp-cli.yml");
        static::assertStringContainsString("WP_CONFIG_PATH={$dir}/public/wp-config.php", $yml);
    }

    #[Test]
    public function runFailsWhenTargetIsNotWritable(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, ['wp-cli.yml/file' => '']);
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig([], $paths);
        $step = new WpCliConfigStep($this->factoryLocator($paths, $config));

        static::assertSame(Step::ERROR, $step->run($config, $paths));
    }
}
