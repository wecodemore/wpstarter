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
use WeCodeMore\WpStarter\Step\MuLoaderStep;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Util\MuPluginList;

#[CoversClass(MuLoaderStep::class)]
class MuLoaderStepTest extends TestCase
{
    #[Test]
    public function notAllowedWhenThereAreNoMuPlugins(): void
    {
        $paths = $this->factoryPaths($this->createTempDir());
        $config = $this->factoryConfig([], $paths);
        $list = \Mockery::mock(MuPluginList::class);
        $list->expects('pluginsList')->with($config)->andReturn([]);
        $step = new MuLoaderStep($this->factoryLocator($paths, $config, $list));

        static::assertFalse($step->allowed($config, $paths));
    }

    #[Test]
    public function runWritesLoaderListingMuPluginsRelativeToMuPluginsDir(): void
    {
        $dir = $this->createTempDir();
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig([], $paths);
        $muDir = "{$dir}/public/wp-content/mu-plugins";
        $list = \Mockery::mock(MuPluginList::class);
        $list->expects('pluginsList')->andReturn([
            'acme/foo' => "{$muDir}/foo/foo.php",
            'bar' => "{$muDir}/bar/bar-plugin.php",
        ]);
        $step = new MuLoaderStep($this->factoryLocator($paths, $config, $list));

        static::assertTrue($step->allowed($config, $paths));
        $result = $step->run($config, $paths);

        $target = "{$muDir}/wpstarter-mu-loader.php";
        static::assertSame(Step::SUCCESS, $result);
        static::assertSame($target, $step->targetPath($paths));
        static::assertFileExists($target);
        static::assertStringContainsString(
            "explode(',', 'foo/foo.php, bar/bar-plugin.php')",
            (string) file_get_contents($target)
        );
    }

    #[Test]
    public function runFailsWhenTargetIsNotWritable(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, ['public/wp-content/mu-plugins' => 'not a dir']);
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig([], $paths);
        $list = \Mockery::mock(MuPluginList::class);
        $list->expects('pluginsList')->andReturn(['foo' => "{$dir}/foo/foo.php"]);
        $step = new MuLoaderStep($this->factoryLocator($paths, $config, $list));

        $step->allowed($config, $paths);

        static::assertSame(Step::ERROR, $step->run($config, $paths));
    }
}
