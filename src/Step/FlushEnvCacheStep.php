<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Step;

use Composer\Util\Filesystem;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Env\WordPressEnvBridge;
use WeCodeMore\WpStarter\Util\Locator;
use WeCodeMore\WpStarter\Util\Paths;

/**
 * Clean environment cache file.
 */
final readonly class FlushEnvCacheStep implements ConditionalStep
{
    public const NAME = 'flushenvcache';

    private Filesystem $filesystem;

    /**
     * @param Locator $locator
     */
    public function __construct(Locator $locator)
    {
        $this->filesystem = $locator->composerFilesystem();
    }

    /**
     * @return string
     */
    public function name(): string
    {
        return self::NAME;
    }

    /**
     * @param  \WeCodeMore\WpStarter\Config\Config $config
     * @param  Paths $paths
     * @return bool
     */
    public function allowed(Config $config, Paths $paths): bool
    {
        return file_exists($this->envCacheFile($config, $paths));
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return int
     */
    public function run(Config $config, Paths $paths): int
    {
        $envCacheFile = $this->envCacheFile($config, $paths);

        return $this->filesystem->remove($envCacheFile) ? self::SUCCESS : self::ERROR;
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return string
     */
    private function envCacheFile(Config $config, Paths $paths): string
    {
        // Relative to root, like in WpConfigStep. When "env-dir" is not set, env is in root.
        /** @var string $envDirName */
        $envDirName = $config->get(Config::ENV_DIR)->unwrapOrFallback('');
        return $paths->root($envDirName . WordPressEnvBridge::CACHE_DUMP_FILE);
    }

    /**
     * @return string
     */
    public function error(): string
    {
        return 'Failed to clean environment cache.';
    }

    /**
     * @return string
     */
    public function success(): string
    {
        return '<comment>Environment cache</comment> cleaned successfully.';
    }

    /**
     * @return string
     */
    public function conditionsNotMet(): string
    {
        return 'environment cache file not found';
    }
}
