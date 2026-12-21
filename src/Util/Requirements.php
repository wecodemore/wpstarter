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
use Composer\IO\IOInterface;
use Composer\Package\PackageInterface;
use Composer\Util\Filesystem;
use WeCodeMore\WpStarter\ComposerPlugin;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Config\Validator;
use WeCodeMore\WpStarter\Io\Formatter;
use WeCodeMore\WpStarter\Io\Io;

/**
 * Sort of factory and service locator for objects that are required for WP Starter bootstrapping.
 */
final readonly class Requirements
{
    public const CONFIG_FILE = 'wpstarter.json';

    private Paths $paths;
    private Config $config;
    private Io $io;

    /**
     * @param Composer $composer
     * @param IOInterface $io
     * @param Filesystem $filesystem
     * @return Requirements
     */
    public static function forGenericCommand(
        Composer $composer,
        IOInterface $io,
        Filesystem $filesystem
    ): Requirements {

        return new self($composer, $io, $filesystem, RunMode::GenericCommand);
    }

    /**
     * @param Composer $composer
     * @param IOInterface $io
     * @param Filesystem $filesystem
     * @return Requirements
     */
    public static function forSelectedStepsCommand(
        Composer $composer,
        IOInterface $io,
        Filesystem $filesystem
    ): Requirements {

        return new self($composer, $io, $filesystem, RunMode::SelectedStepsCommand);
    }

    /**
     * @param Composer $composer
     * @param IOInterface $io
     * @param Filesystem $filesystem
     * @param PackageInterface ...$updatedPackages
     * @return Requirements
     */
    public static function forComposerInstall(
        Composer $composer,
        IOInterface $io,
        Filesystem $filesystem,
        PackageInterface ...$updatedPackages
    ): Requirements {

        return new self($composer, $io, $filesystem, RunMode::ComposerInstall, ...$updatedPackages);
    }

    /**
     * @param Composer $composer
     * @param IOInterface $io
     * @param Filesystem $filesystem
     * @param PackageInterface ...$updatedPackages
     * @return Requirements
     */
    public static function forComposerUpdate(
        Composer $composer,
        IOInterface $io,
        Filesystem $filesystem,
        PackageInterface ...$updatedPackages
    ): Requirements {

        return new self($composer, $io, $filesystem, RunMode::ComposerUpdate, ...$updatedPackages);
    }

    /**
     * @param Composer $composer
     * @param IOInterface $io
     * @param Filesystem $filesystem
     * @param RunMode $mode
     * @param PackageInterface ...$updatedPackages
     */
    private function __construct(
        Composer $composer,
        IOInterface $io,
        private Filesystem $filesystem,
        RunMode $mode,
        PackageInterface ...$updatedPackages
    ) {

        $extra = $composer->getPackage()->getExtra();

        $this->io = new Io($io, new Formatter());
        $this->paths = new Paths($composer->getConfig(), $extra, $filesystem);
        $root = $this->paths->root();

        $config = $this->extractConfig($root, $extra);
        $config[Config::IS_WPSTARTER_COMMAND] = $mode->isCommand();
        $config[Config::IS_WPSTARTER_SELECTED_COMMAND] = $mode->isSelectedStepsCommand();
        $config[Config::IS_COMPOSER_UPDATE] = $mode->isComposerUpdate();
        $config[Config::IS_COMPOSER_INSTALL] = $mode->isComposerInstall();
        $config[Config::COMPOSER_UPDATED_PACKAGES] = $mode->isComposer() ? $updatedPackages : [];
        $config = $this->determineWpConfigPath($config);
        $this->config = new Config($config, new Validator($this->paths, $filesystem));

        $this->setupCustomTemplatesDir();
    }

    /**
     * @return Config
     */
    public function config(): Config
    {
        return $this->config;
    }

    /**
     * @return void
     */
    private function setupCustomTemplatesDir(): void
    {
        try {
            /** @var string|null $templatesDir */
            $templatesDir = $this->config->get(Config::TEMPLATES_DIR)->unwrap();
        } catch (\Throwable $throwable) {
            $this->io->writeError(
                sprintf(
                    "Invalid '%s' setting, default templates will be used. %s",
                    Config::TEMPLATES_DIR,
                    $throwable->getMessage()
                )
            );

            return;
        }

        if (
            ($templatesDir !== null)
            && ($templatesDir !== '')
            && !$this->paths->useCustomTemplatesDir($templatesDir)
        ) {
            $this->io->writeError(
                sprintf(
                    "Templates dir '%s' not found, default templates will be used.",
                    $templatesDir
                )
            );
        }
    }

    /**
     * @return Io
     */
    public function io(): Io
    {
        return $this->io;
    }

    /**
     * @return Paths
     */
    public function paths(): Paths
    {
        return $this->paths;
    }

    /**
     * @return Filesystem
     */
    public function filesystem(): Filesystem
    {
        return $this->filesystem;
    }

    /**
     * @param string $rootPath
     * @param array<mixed> $extra
     * @return array<mixed>
     *
     * phpcs:disable SlevomatCodingStandard.Complexity.Cognitive
     */
    private function extractConfig(string $rootPath, array $extra): array
    {
        // phpcs:enable SlevomatCodingStandard.Complexity.Cognitive
        $file = self::CONFIG_FILE;
        $overrideFile = null;

        $configs = array_key_exists(ComposerPlugin::EXTRA_KEY, $extra)
            ? $extra[ComposerPlugin::EXTRA_KEY]
            : [];

        if (is_string($configs)) {
            $file = ltrim($configs, '/\\');
            $overrideFile = "{$rootPath}/" . self::CONFIG_FILE;
            $configs = [];
        } elseif (!is_array($configs)) {
            $configs = [];
        }

        // Extract config from a separate JSON files
        $fileConfigs = null;
        $overrideConfigs = null;

        if (is_file("{$rootPath}/{$file}") && is_readable("{$rootPath}/{$file}")) {
            $content = @file_get_contents("{$rootPath}/{$file}");
            $fileConfigs = (is_string($content) && ($content !== ''))
                ? @json_decode($content, true)
                : null;
        }

        if (($overrideFile !== null) && is_file($overrideFile) && is_readable($overrideFile)) {
            $overrideContent = @file_get_contents($overrideFile);
            $overrideConfigs = (is_string($overrideContent) && ($overrideContent !== ''))
                ? @json_decode($overrideContent, true)
                : null;
        }

        if ($fileConfigs !== null) {
            $configs = array_merge($configs, (array) $fileConfigs);
        }
        if ($overrideConfigs !== null) {
            $configs = array_merge($configs, (array) $overrideConfigs);
        }

        return $configs;
    }

    /**
     * @param array<mixed> $config
     * @return array<mixed>
     */
    private function determineWpConfigPath(array $config): array
    {
        $root = $this->paths->root();
        $wpParent = $this->paths->wpParent();
        if ($root === $wpParent) {
            $config[Config::WP_CONFIG_PATH] = $root;

            return $config;
        }

        $wpConfigPath = $this->paths->wpParent('wp-config.php');
        if (!file_exists($wpConfigPath)) {
            $config[Config::WP_CONFIG_PATH] = $root;

            return $config;
        }

        $content = file_get_contents($wpConfigPath);
        if (($content === false) || !str_contains($content, 'WordPressEnvBridge')) {
            $config[Config::WP_CONFIG_PATH] = $root;

            return $config;
        }

        $config[Config::WP_CONFIG_PATH] = $wpParent;

        return $config;
    }
}
