<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Step;

use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Util\FileContentBuilder;
use WeCodeMore\WpStarter\Util\Filesystem;
use WeCodeMore\WpStarter\Util\Locator;
use WeCodeMore\WpStarter\Util\Paths;
use WeCodeMore\WpStarter\Util\Salter;

/**
 * Step that generates and saves wp-config.php in the "wp-config-php-path" folder.
 *
 * This could be seen as the "main" WP Starter step, because it allows WordPress to work by creating
 * a wp-config.php file that includes all the necessary configuration.
 * The folder is the project root, and in that case, when root is not WP parent folder, a loader
 * wp-config.php that requires the root one is also written in WP parent folder.
 * In "compatibility mode" (a WP Starter wp-config.php already in WP parent folder that is not root)
 * the folder is WP parent folder and no loader is needed.
 */
final readonly class WpConfigStep implements FileCreationStep, BlockingStep
{
    public const NAME = 'wpconfig';

    private Io $io;
    private FileContentBuilder $builder;
    private Filesystem $filesystem;
    private Salter $salter;
    private Config $config;

    /**
     * @param Locator $locator
     */
    public function __construct(Locator $locator)
    {
        $this->io = $locator->io();
        $this->builder = $locator->fileContentBuilder();
        $this->filesystem = $locator->filesystem();
        $this->salter = $locator->salter();
        $this->config = $locator->config();
    }

    /**
     * @return string
     */
    public function name(): string
    {
        return self::NAME;
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return bool
     */
    public function allowed(Config $config, Paths $paths): bool
    {
        return true;
    }

    /**
     * @param Paths $paths
     * @return string
     */
    public function targetPath(Paths $paths): string
    {
        /** @var string $dir */
        $dir = $this->config->get(Config::WP_CONFIG_PATH)->unwrap();

        return "{$dir}/wp-config.php";
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return int
     */
    public function run(Config $config, Paths $paths): int
    {
        /** @var string $from */
        $from = $this->config->get(Config::WP_CONFIG_PATH)->unwrap();
        $wpParent = $paths->wpParent();
        $autoload = $paths->vendor('autoload.php');
        $cacheEnv = (bool) $config->get(Config::CACHE_ENV)->unwrapOrFallback(true);

        /** @var string $earlyHookFile */
        $earlyHookFile = $config->get(Config::EARLY_HOOKS_FILE)->unwrapOrFallback('');
        if ($earlyHookFile !== '') {
            $earlyHookFile = $this->relPath("{$from}/index.php", $earlyHookFile, false);
        }

        /** @var string $envBootstrapDir */
        $envBootstrapDir = $config->get(Config::ENV_BOOTSTRAP_DIR)->unwrapOrFallback('');
        if ($envBootstrapDir !== '') {
            $envBootstrapDir = $this->relPath($from, $paths->root($envBootstrapDir));
        }

        // When "env-dir" is not set, `.env` is in project root.
        /** @var string $envDirName */
        $envDirName = $config->get(Config::ENV_DIR)->unwrapOrFallback('');
        $envDir = $paths->root($envDirName);
        $this->filesystem->createDir($envDir);
        $envRelDir = $this->relPath($from, $envDir);
        $rootRelDir = $this->relPath($from, $paths->root());

        /** @var bool|"ask" $register */
        $register = $config->get(Config::REGISTER_THEME_FOLDER)->unwrapOrFallback(false);
        if ($register === OptionalStep::ASK) {
            $register = $this->askForRegister();
        }

        $contentRelDir = $this->relPath($from, $paths->wpContent());
        $contentRelUrlPath = $this->relPath($wpParent, $paths->wpContent());
        $wpRelDir = $this->relPath($from, $paths->wp());
        $wpRelUrlDir = $this->relPath($wpParent, $paths->wp());

        $target = $this->targetPath($paths);
        $wpConfigPath = $paths->wpParent('wp-config.php');
        // When root is WP parent, wp-config.php is written there and needs no loader, but that is
        // not compat mode: compat mode is wp-config.php in a WP parent that is not root.
        $compatMode = ($wpConfigPath === $target) && ($paths->root() !== $wpParent);

        $vars = [
            'AUTOLOAD_PATH' => $this->relPath("{$from}/index.php", $autoload, false),
            'CACHE_ENV' => $cacheEnv ? '1' : '',
            'EARLY_HOOKS_FILE' => $earlyHookFile,
            'ENV_BOOTSTRAP_DIR' => $envBootstrapDir ?: $envRelDir,
            'ENV_FILE_NAME' => $config->get(Config::ENV_FILE)->unwrapOrFallback('.env'),
            'WPSTARTER_PATH' => $compatMode ? $envRelDir : $rootRelDir,
            'ENV_REL_PATH' => $envRelDir,
            'REGISTER_THEME_DIR' => $register ? 'true' : 'false',
            'WP_CONTENT_PATH' => $contentRelDir,
            'WP_CONTENT_URL_RELATIVE' => $this->stripDot($contentRelUrlPath),
            'WP_INSTALL_PATH' => $wpRelDir,
            'WP_SITEURL_RELATIVE' => $this->stripDot($wpRelUrlDir),
        ];

        return $this->writeFile($paths, $target, $wpConfigPath, $vars);
    }

    /**
     * @return string
     */
    public function error(): string
    {
        return 'Creation of wp-config.php failed.';
    }

    /**
     * @return string
     */
    public function success(): string
    {
        return '<comment>wp-config.php</comment> saved successfully.';
    }

    /**
     * @param Paths $paths
     * @param string $target
     * @param string $wpConfigPath
     * @param array<string, mixed> $vars
     * @return int
     */
    private function writeFile(Paths $paths, string $target, string $wpConfigPath, array $vars): int
    {
        $allVars = array_merge($vars, $this->salter->keys());

        $built = $this->builder->build($paths, 'wp-config.php', $allVars);

        if (!$this->filesystem->writeContent($built, $target)) {
            return self::ERROR;
        }

        if ($wpConfigPath !== $target) {
            return $this->buildLoader($target, $wpConfigPath, $paths);
        }

        return self::SUCCESS;
    }

    /**
     * @return bool
     */
    private function askForRegister(): bool
    {
        $lines = [
            'Do you want to register WordPress package wp-content folder '
            . 'as additional theme folder for your project?',
        ];

        return $this->io->askConfirm($lines, true);
    }

    /**
     * @param string $from
     * @param string $to
     * @param bool $bothDirs
     * @return string
     */
    private function relPath(string $from, string $to, bool $bothDirs = true): string
    {
        $path = $this->filesystem->normalizePath(
            $this->filesystem->findShortestPath($from, $to, $bothDirs)
        );

        return rtrim("/{$path}", '/');
    }

    /**
     * @param string $path
     * @return string
     */
    private function stripDot(string $path): string
    {
        $path = ltrim($path, '/');
        if (str_starts_with($path, './')) {
            $path = (substr($path, 2) ?: '');
        }
        if (str_starts_with($path, '../')) {
            $path = dirname($path);
        }

        return $path;
    }

    /**
     * @param string $wpConfigPath
     * @param string $wpConfigLoaderPath
     * @param Paths $paths
     * @return int
     */
    private function buildLoader(
        string $wpConfigPath,
        string $wpConfigLoaderPath,
        Paths $paths
    ): int {

        $built = $this->builder->build(
            $paths,
            'wp-config-loader.php',
            ['WP_CONFIG_PATH' => $this->relPath($wpConfigLoaderPath, $wpConfigPath, false)]
        );

        return $this->filesystem->writeContent($built, $wpConfigLoaderPath)
            ? Step::SUCCESS
            : Step::ERROR;
    }
}
