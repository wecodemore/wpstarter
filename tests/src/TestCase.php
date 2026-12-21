<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests;

use Composer\Composer;
use Composer\Config as ComposerConfig;
use Composer\IO\IOInterface;
use Composer\Package\RootPackage;
use Composer\Util\Filesystem as ComposerFilesystem;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Symfony\Component\Process\ExecutableFinder;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Config\Validator;
use WeCodeMore\WpStarter\Env\WordPressEnvBridge;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Util;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    use MockeryPHPUnitIntegration;

    private const LOCATOR_KEYS = [
        Config::class,
        Util\Paths::class,
        Io::class,
        IOInterface::class,
        Composer::class,
        ComposerFilesystem::class,
        ComposerConfig::class,
        Util\Filesystem::class,
        Util\UrlDownloader::class,
        Util\FileContentBuilder::class,
        Util\OverwriteHelper::class,
        Util\Salter::class,
        Util\PackageFinder::class,
        Util\WpConfigSectionEditor::class,
        Util\MuPluginList::class,
        WordPressEnvBridge::class,
        Util\SystemProcess::class,
        ExecutableFinder::class,
        Util\DbChecker::class,
    ];

    /** @var list<string> */
    private array $tempDirs = [];

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        $filesystem = new ComposerFilesystem();
        foreach ($this->tempDirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            try {
                $filesystem->removeDirectoryPhp($dir);
            } catch (\Throwable) {
                $filesystem->removeDirectory($dir);
            }
        }
        $this->tempDirs = [];

        parent::tearDown();
    }

    /**
     * @param string $to
     * @return string
     */
    final protected static function fixturesPath(string $to = ''): string
    {
        $path = str_replace('\\', '/', dirname(__DIR__) . '/fixtures');

        return ($to === '') ? $path : "{$path}/" . ltrim($to, '/');
    }

    /**
     * @return string
     */
    final protected static function packagePath(): string
    {
        return str_replace('\\', '/', dirname(__DIR__, 2));
    }

    /**
     * @return string
     */
    final protected function createTempDir(): string
    {
        $base = rtrim(str_replace('\\', '/', (string) realpath(sys_get_temp_dir())), '/');
        $dir = $base . '/wpstarter-tests-' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $this->tempDirs[] = $dir;

        return $dir;
    }

    /**
     * @param array<string, string> $files
     */
    final protected function createFiles(string $dir, array $files): void
    {
        foreach ($files as $path => $content) {
            $fullPath = "{$dir}/" . ltrim($path, '/');
            is_dir(dirname($fullPath)) or mkdir(dirname($fullPath), 0777, true);
            file_put_contents($fullPath, $content);
        }
    }

    /**
     * @param string|null $root
     * @return ComposerConfig
     */
    final protected function factoryComposerConfig(?string $root = null): ComposerConfig
    {
        return new ComposerConfig(false, $root ?? static::fixturesPath('paths-root'));
    }

    /**
     * @param array<string, mixed>|null $extra
     */
    final protected function factoryPaths(?string $root = null, ?array $extra = null): Util\Paths
    {
        $root ??= static::fixturesPath('paths-root');
        $extra ??= [
            'wordpress-install-dir' => 'public/wp',
            'wordpress-content-dir' => 'public/wp-content',
        ];

        return Util\Paths::withRoot(
            $root,
            $this->factoryComposerConfig($root),
            $extra,
            new ComposerFilesystem()
        );
    }

    /**
     * @param array<string, mixed> $settings
     */
    final protected function factoryConfig(array $settings = [], ?Util\Paths $paths = null): Config
    {
        $validator = new Validator($paths ?? $this->factoryPaths(), new ComposerFilesystem());

        return new Config($settings, $validator);
    }

    /**
     * @param TestIo|null $composerIo
     * @return Io
     */
    final protected function factoryIo(?TestIo $composerIo = null): Io
    {
        return new Io($composerIo ?? new TestIo());
    }

    /**
     * @param array<string, mixed> $extra
     */
    final protected function factoryComposer(array $extra = [], ?string $root = null): Composer
    {
        $package = new RootPackage('wecodemore/test-project', '1.0.0.0', '1.0.0');
        $package->setExtra($extra);

        $composer = new Composer();
        $composer->setPackage($package);
        $composer->setConfig($this->factoryComposerConfig($root));

        return $composer;
    }

    /**
     * @param object ...$objects
     * @return Util\Locator
     */
    final protected function factoryLocator(object ...$objects): Util\Locator
    {
        $services = [];
        foreach ($objects as $object) {
            $services[$this->locatorKeyFor($object)] = $object;
        }

        $io = $services[IOInterface::class] ?? null;
        if (!($io instanceof IOInterface)) {
            $io = new TestIo();
            $services[IOInterface::class] = $io;
        }

        $paths = $services[Util\Paths::class] ?? null;
        if (!($paths instanceof Util\Paths)) {
            $paths = $this->factoryPaths();
            $services[Util\Paths::class] = $paths;
        }

        $services[Io::class] ??= new Io($io);
        $services[Config::class] ??= $this->factoryConfig([], $paths);
        $services[Composer::class] ??= $this->factoryComposer();
        $services[ComposerFilesystem::class] ??= new ComposerFilesystem();

        $locator = (new \ReflectionClass(Util\Locator::class))->newInstanceWithoutConstructor();

        return Util\Locator::override($locator, $services);
    }

    /**
     * @template T of object
     *
     * @param T $object
     * @return class-string<T>
     */
    private function locatorKeyFor(object $object): string
    {
        foreach (self::LOCATOR_KEYS as $class) {
            if (is_a($object, $class)) {
                /** @var class-string<T> */
                return $class;
            }
        }

        throw new \InvalidArgumentException(
            sprintf('Locator does not support objects of type %s.', $object::class)
        );
    }
}
