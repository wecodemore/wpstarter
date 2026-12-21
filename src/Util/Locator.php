<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Util;

use Composer\Composer;
use Composer\Config as ComposerConfig;
use Composer\Factory;
use Composer\IO\IOInterface as ComposerIo;
use Composer\Util\Filesystem as ComposerFilesystem;
use Symfony\Component\Process\ExecutableFinder;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Env\WordPressEnvBridge;
use WeCodeMore\WpStarter\Io\Io;

/**
 * Service locator for WP Starter objects that is passed to Steps for their convenience.
 */
final class Locator
{
    /** @var array<class-string, object> */
    private array $objects;

    /**
     * @param Locator $locator
     * @param array<class-string, object> $overrides
     * @return Locator
     */
    public static function override(Locator $locator, array $overrides = []): Locator
    {
        foreach ($overrides as $class => $object) {
            if (!is_a($object, $class)) {
                throw new \Exception("Invalid override for '{$class}'.");
            }
            $locator->objects[$class] = $object;
        }

        return $locator;
    }

    /**
     * @param Requirements $requirements
     * @param Composer $composer
     * @param ComposerIo $io
     */
    public function __construct(
        Requirements $requirements,
        Composer $composer,
        ComposerIo $io
    ) {

        $this->objects = [
            Config::class => $requirements->config(),
            Paths::class => $requirements->paths(),
            Io::class => $requirements->io(),
            ComposerIo::class => $io,
            Composer::class => $composer,
            ComposerFilesystem::class => $requirements->filesystem(),
        ];
    }

    /**
     * @return Composer
     */
    public function composer(): Composer
    {
        return $this->resolve(null, Composer::class);
    }

    /**
     * @return Config
     */
    public function config(): Config
    {
        return $this->resolve(null, Config::class);
    }

    /**
     * @return Paths
     */
    public function paths(): Paths
    {
        return $this->resolve(null, Paths::class);
    }

    /**
     * @return Io
     */
    public function io(): Io
    {
        return $this->resolve(null, Io::class);
    }

    /**
     * @return ComposerIo
     */
    public function composerIo(): ComposerIo
    {
        return $this->resolve(null, ComposerIo::class);
    }

    /**
     * @return ComposerFilesystem
     */
    public function composerFilesystem(): ComposerFilesystem
    {
        return $this->resolve(null, ComposerFilesystem::class);
    }

    /**
     * @return ComposerConfig
     */
    public function composerConfig(): ComposerConfig
    {
        return $this->resolve(
            fn () => $this->composer()->getConfig(),
            ComposerConfig::class
        );
    }

    /**
     * @return Filesystem
     */
    public function filesystem(): Filesystem
    {
        return $this->resolve(
            fn () => new Filesystem($this->composerFilesystem()),
            Filesystem::class
        );
    }

    /**
     * @return UrlDownloader
     */
    public function urlDownloader(): UrlDownloader
    {
        return $this->resolve(
            fn () => new UrlDownloader(
                Factory::createHttpDownloader($this->composerIo(), $this->composerConfig()),
                $this->composerFilesystem()
            ),
            UrlDownloader::class
        );
    }

    /**
     * @return FileContentBuilder
     */
    public function fileContentBuilder(): FileContentBuilder
    {
        return $this->resolve(static fn () => new FileContentBuilder(), FileContentBuilder::class);
    }

    /**
     * @return OverwriteHelper
     */
    public function overwriteHelper(): OverwriteHelper
    {
        return $this->resolve(
            fn () => new OverwriteHelper(
                $this->config(),
                $this->io(),
                $this->paths()->root(),
                $this->composerFilesystem()
            ),
            OverwriteHelper::class
        );
    }

    /**
     * @return Salter
     */
    public function salter(): Salter
    {
        return $this->resolve(static fn () => new Salter(), Salter::class);
    }

    /**
     * @return PackageFinder
     */
    public function packageFinder(): PackageFinder
    {
        return $this->resolve(
            fn () => new PackageFinder(
                $this->composer()->getRepositoryManager()->getLocalRepository(),
                $this->composer()->getInstallationManager(),
                $this->composerFilesystem()
            ),
            PackageFinder::class
        );
    }

    /**
     * @return WpConfigSectionEditor
     */
    public function wpConfigSectionEditor(): WpConfigSectionEditor
    {
        return $this->resolve(
            fn () => new WpConfigSectionEditor(
                $this->paths(),
                $this->composerFilesystem(),
                $this->config()
            ),
            WpConfigSectionEditor::class
        );
    }

    /**
     * @return MuPluginList
     */
    public function muPluginsList(): MuPluginList
    {
        return $this->resolve(
            fn () => new MuPluginList(
                $this->packageFinder(),
                $this->paths(),
                $this->composerFilesystem()
            ),
            MuPluginList::class
        );
    }

    /**
     * @return WordPressEnvBridge
     */
    public function env(): WordPressEnvBridge
    {
        return $this->resolve(
            function (): WordPressEnvBridge {
                /** @var string $file */
                $file = $this->config()->get(Config::ENV_FILE)->unwrapOrFallback('.env');
                /** @var string $dirName */
                $dirName = $this->config()->get(Config::ENV_DIR)->unwrapOrFallback('');
                $dir = $this->paths()->root($dirName);
                $bridge = WordPressEnvBridge::new();
                $bridge->load($file, $dir);
                $environment = $bridge->determineEnvType();
                if ($environment !== 'example') {
                    $bridge->loadAppended("{$file}.{$environment}", $dir);
                }
                return $bridge;
            },
            WordPressEnvBridge::class
        );
    }

    /**
     * @return SystemProcess
     */
    public function systemProcess(): SystemProcess
    {
        return $this->resolve(
            fn () => new SystemProcess($this->paths(), $this->io()),
            SystemProcess::class
        );
    }

    /**
     * @return ExecutableFinder
     */
    public function executableFinder(): ExecutableFinder
    {
        return $this->resolve(static fn () => new ExecutableFinder(), ExecutableFinder::class);
    }

    /**
     * @return DbChecker
     */
    public function dbChecker(): DbChecker
    {
        return $this->resolve(
            fn () => new DbChecker(
                $this->env(),
                $this->io(),
                $this->config(),
                $this->systemProcess(),
                $this->executableFinder()
            ),
            DbChecker::class
        );
    }

    /**
     * @template T of object
     *
     * @param callable():T $factory
     * @param class-string<T> $class
     * @return T
     */
    private function resolve(callable|null $factory, string $class): object
    {
        if (!isset($this->objects[$class]) && ($factory !== null)) {
            $this->objects[$class] = $factory();
        }
        /** @var T */
        return $this->objects[$class];
    }
}
