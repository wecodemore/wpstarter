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
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Step\CheckPathStep;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\Paths;

#[CoversClass(CheckPathStep::class)]
class CheckPathStepTest extends TestCase
{
    #[Test]
    public function runSucceedsWhenAllPathsExist(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, [
            'vendor/autoload.php' => '<?php',
            'public/wp/wp-settings.php' => '<?php',
        ]);
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig([], $paths);

        $result = $this->factoryStep($paths, $config)->run($config, $paths);

        static::assertSame(Step::SUCCESS, $result);
        static::assertDirectoryExists("{$dir}/public/wp-content/themes");
        static::assertDirectoryExists("{$dir}/public/wp-content/plugins");
    }

    #[Test]
    public function runDoesNotCreateThemesAndPluginsDirsWhenMovingContent(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, [
            'vendor/autoload.php' => '<?php',
            'public/wp/wp-settings.php' => '<?php',
        ]);
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig([Config::MOVE_CONTENT => true], $paths);

        $result = $this->factoryStep($paths, $config)->run($config, $paths);

        static::assertSame(Step::SUCCESS, $result);
        static::assertDirectoryExists("{$dir}/public/wp-content");
        static::assertDirectoryDoesNotExist("{$dir}/public/wp-content/themes");
        static::assertDirectoryDoesNotExist("{$dir}/public/wp-content/plugins");
    }

    #[Test]
    public function runFailsReportingMissingAutoloadAndWordPress(): void
    {
        $dir = $this->createTempDir();
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig([], $paths);
        $step = $this->factoryStep($paths, $config);

        $result = $step->run($config, $paths);

        static::assertSame(Step::ERROR, $result);
        static::assertMatchesRegularExpression('~autoload.+?not found~i', $step->error());
        static::assertMatchesRegularExpression('~wp-settings\.php.+?not found~i', $step->error());
        static::assertStringNotContainsString('wp-content', $step->error());
    }

    #[Test]
    public function postProcessWarnsWhenEnvDirIsInsideWebroot(): void
    {
        $dir = $this->createTempDir();
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig([Config::ENV_DIR => 'public/env'], $paths);
        $io = new TestIo();
        $step = $this->factoryStep($paths, $config);

        $step->run($config, $paths);
        $step->postProcess(new Io($io));

        static::assertMatchesRegularExpression('~\.env.+?webroot~i', $io->allOutput());
    }

    /**
     * @param array<string, string> $settings
     */
    #[Test]
    #[DataProvider('provideEnvDirOutsideWebroot')]
    public function postProcessWritesNothingWhenEnvDirIsOutsideWebroot(array $settings): void
    {
        $dir = $this->createTempDir();
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig($settings, $paths);
        $io = new TestIo();
        $step = $this->factoryStep($paths, $config);

        $step->run($config, $paths);
        $step->postProcess(new Io($io));

        static::assertSame('', $io->allOutput());
    }

    #[Test]
    public function postProcessWarnsWhenThemesDirCanNotBeCreated(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, ['public/wp-content/themes' => 'not a dir']);
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig([], $paths);
        $io = new TestIo();
        $step = $this->factoryStep($paths, $config);

        $step->run($config, $paths);
        $step->postProcess(new Io($io));

        static::assertTrue($io->hasErrorThatMatches('~theme folder.+?not exist~i'));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function provideEnvDirOutsideWebroot(): iterable
    {
        yield 'root' => [[]];
        // Webroot is "public": a sibling sharing its name as prefix is not inside it.
        yield 'sibling of webroot' => [[Config::ENV_DIR => 'public-env']];
    }

    /**
     * @param Paths $paths
     * @param Config $config
     * @return CheckPathStep
     */
    private function factoryStep(Paths $paths, Config $config): CheckPathStep
    {
        return new CheckPathStep($this->factoryLocator($paths, $config));
    }
}
