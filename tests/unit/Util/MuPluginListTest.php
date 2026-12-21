<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Util;

use Composer\Package\Package;
use Composer\Package\PackageInterface;
use Composer\Util\Filesystem as ComposerFilesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Util\MuPluginList;
use WeCodeMore\WpStarter\Util\PackageFinder;

#[CoversClass(MuPluginList::class)]
class MuPluginListTest extends TestCase
{
    private const MU_DIR = 'public/wp-content/mu-plugins';
    private const HEADER = "<?php\n/**\n * Plugin Name: Test\n */\n";
    private const NO_HEADER = "<?php\n/**\n * Just a file.\n */\n";

    #[Test]
    public function singleFileInPackageIsLoadedWithoutHeader(): void
    {
        $root = $this->createTempDir();
        $this->createFiles($root, [self::MU_DIR . '/single/loader.php' => self::NO_HEADER]);

        $dir = $root . '/' . self::MU_DIR . '/single';
        $list = $this->factoryList($root, ['acme/single' => $dir]);

        static::assertSame(
            ['acme/single' => $root . '/' . self::MU_DIR . '/single/loader.php'],
            $list->pluginsList($this->factoryConfig([], $this->factoryPaths($root)))
        );
    }

    #[Test]
    public function multipleFilesInPackageRequireHeaderAndGetSuffixedKeys(): void
    {
        $root = $this->createTempDir();
        $dir = $root . '/vendor/acme/multi';
        $this->createFiles($dir, [
            'a.php' => self::HEADER,
            'b.php' => self::HEADER,
            'helpers.php' => self::NO_HEADER,
            'readme.txt' => 'Plugin Name: Not PHP',
        ]);

        $list = $this->factoryList($root, ['acme/multi' => $dir]);

        static::assertSame(
            [
                'acme/multi_a' => "{$dir}/a.php",
                'acme/multi_b' => "{$dir}/b.php",
            ],
            $list->pluginsList($this->factoryConfig([], $this->factoryPaths($root)))
        );
    }

    #[Test]
    public function singlePluginFileAmongOtherFilesUsesPackageName(): void
    {
        $root = $this->createTempDir();
        $dir = $root . '/vendor/acme/one';
        $this->createFiles($dir, ['plugin.php' => self::HEADER, 'helpers.php' => self::NO_HEADER]);

        $list = $this->factoryList($root, ['acme/one' => $dir]);

        static::assertSame(
            ['acme/one' => "{$dir}/plugin.php"],
            $list->pluginsList($this->factoryConfig([], $this->factoryPaths($root)))
        );
    }

    #[Test]
    public function relativePackagePathIsResolvedFromRoot(): void
    {
        $root = $this->createTempDir();
        $this->createFiles($root, ['vendor/acme/rel/plugin.php' => self::NO_HEADER]);

        $list = $this->factoryList($root, ['acme/rel' => 'vendor/acme/rel']);

        static::assertSame(
            ['acme/rel' => "{$root}/vendor/acme/rel/plugin.php"],
            $list->pluginsList($this->factoryConfig([], $this->factoryPaths($root)))
        );
    }

    #[Test]
    public function packagesWithoutUsablePathAreSkipped(): void
    {
        $root = $this->createTempDir();
        $this->createFiles($root, [
            'vendor/acme/no-php/readme.txt' => 'Hi',
            'vendor/acme/subdir-only/src/plugin.php' => self::HEADER,
        ]);

        $list = $this->factoryList($root, [
            'acme/no-path' => '',
            'acme/missing' => "{$root}/vendor/acme/missing",
            'acme/no-php' => "{$root}/vendor/acme/no-php",
            'acme/subdir-only' => "{$root}/vendor/acme/subdir-only",
        ]);

        $config = $this->factoryConfig([], $this->factoryPaths($root));

        static::assertSame([], $list->pluginsList($config));
    }

    #[Test]
    public function muPluginsSubdirsNotFromPackagesRequireHeader(): void
    {
        $root = $this->createTempDir();
        $muDir = $root . '/' . self::MU_DIR;
        $this->createFiles($muDir, [
            'root-file.php' => self::HEADER,
            'loose/loose.php' => self::NO_HEADER,
            'wporg/wporg.php' => self::HEADER,
            'wporg/nested/nested.php' => self::HEADER,
            'twice/a.php' => self::HEADER,
            'twice/b.php' => self::HEADER,
            'twice/c.php' => self::NO_HEADER,
        ]);

        $list = $this->factoryList($root, []);

        static::assertSame(
            [
                'twice_a' => "{$muDir}/twice/a.php",
                'twice_b' => "{$muDir}/twice/b.php",
                'wporg' => "{$muDir}/wporg/wporg.php",
            ],
            $list->pluginsList($this->factoryConfig([], $this->factoryPaths($root)))
        );
    }

    #[Test]
    public function packageDirsInsideMuPluginsAreNotScannedTwice(): void
    {
        $root = $this->createTempDir();
        $muDir = $root . '/' . self::MU_DIR;
        $this->createFiles($muDir, [
            'pkg/a.php' => self::HEADER,
            'pkg/b.php' => self::HEADER,
        ]);

        $list = $this->factoryList($root, ['acme/pkg' => "{$muDir}/pkg"]);

        static::assertSame(
            [
                'acme/pkg_a' => "{$muDir}/pkg/a.php",
                'acme/pkg_b' => "{$muDir}/pkg/b.php",
            ],
            $list->pluginsList($this->factoryConfig([], $this->factoryPaths($root)))
        );
    }

    #[Test]
    public function dropinsInMuPluginsSubdirsAreExcluded(): void
    {
        $root = $this->createTempDir();
        $muDir = $root . '/' . self::MU_DIR;
        $this->createFiles($muDir, [
            'cache/object-cache.php' => self::HEADER,
            'cache/cache-plugin.php' => self::HEADER,
        ]);

        $paths = $this->factoryPaths($root);
        $config = $this->factoryConfig(
            [Config::DROPINS => ["{$muDir}/cache/object-cache.php"]],
            $paths
        );

        $list = $this->factoryList($root, []);

        static::assertSame(
            ['cache' => "{$muDir}/cache/cache-plugin.php"],
            $list->pluginsList($config)
        );
    }

    #[Test]
    public function listIsSortedByPath(): void
    {
        $root = $this->createTempDir();
        $muDir = $root . '/' . self::MU_DIR;
        $this->createFiles($root, [
            'vendor/zeta/plugin/plugin.php' => self::NO_HEADER,
            'vendor/alpha/plugin/plugin.php' => self::NO_HEADER,
            self::MU_DIR . '/middle/plugin.php' => self::HEADER,
        ]);

        $list = $this->factoryList($root, [
            'zeta/plugin' => "{$root}/vendor/zeta/plugin",
            'alpha/plugin' => "{$root}/vendor/alpha/plugin",
        ]);

        static::assertSame(
            [
                'middle' => "{$muDir}/middle/plugin.php",
                'alpha/plugin' => "{$root}/vendor/alpha/plugin/plugin.php",
                'zeta/plugin' => "{$root}/vendor/zeta/plugin/plugin.php",
            ],
            $list->pluginsList($this->factoryConfig([], $this->factoryPaths($root)))
        );
    }

    #[Test]
    #[DataProvider('provideHeaders')]
    public function pluginHeaderIsDetected(string $content, bool $isPlugin): void
    {
        $root = $this->createTempDir();
        $muDir = $root . '/' . self::MU_DIR;
        $this->createFiles($muDir, ['plugin/plugin.php' => $content]);

        $list = $this->factoryList($root, []);
        $expected = $isPlugin ? ['plugin' => "{$muDir}/plugin/plugin.php"] : [];

        static::assertSame(
            $expected,
            $list->pluginsList($this->factoryConfig([], $this->factoryPaths($root)))
        );
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideHeaders(): iterable
    {
        yield 'docblock' => ["<?php\n/**\n * Plugin Name: X\n */", true];
        yield 'line comment' => ["<?php\n// Plugin Name: X\n", true];
        yield 'hash comment' => ["<?php\n# Plugin Name: X\n", true];
        yield 'case insensitive' => ["<?php\n/*\nplugin name: X\n*/", true];
        yield 'CR line endings' => ["<?php\r/*\r * Plugin Name: X\r */", true];
        yield 'no header' => ["<?php\n/*\n * Name: X\n */", false];
        yield 'header in code' => ["<?php\n\$x = 'Plugin Name: X';\n", false];
        yield 'empty file' => ['', false];
    }

    /**
     * @param array<string, string> $packagePaths Package name to install path
     */
    private function factoryList(string $root, array $packagePaths): MuPluginList
    {
        $packages = [];
        foreach (array_keys($packagePaths) as $name) {
            $package = new Package($name, '1.0.0.0', '1.0.0');
            $package->setType('wordpress-muplugin');
            $packages[] = $package;
        }

        $finder = \Mockery::mock(PackageFinder::class);
        $finder->allows('findByType')->with('wordpress-muplugin')->andReturn($packages);
        $finder->allows('findPathOf')->andReturnUsing(
            static fn (PackageInterface $package): string => $packagePaths[$package->getName()]
        );

        return new MuPluginList($finder, $this->factoryPaths($root), new ComposerFilesystem());
    }
}
