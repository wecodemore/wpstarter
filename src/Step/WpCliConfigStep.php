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
use WeCodeMore\WpStarter\Util\FileContentBuilder;
use WeCodeMore\WpStarter\Util\Filesystem;
use WeCodeMore\WpStarter\Util\Locator;
use WeCodeMore\WpStarter\Util\Paths;

/**
 * Step that creates wp-cli.yml in project root.
 *
 * The automatically generated wp-cli-yml file will point the correct WordPress path, allowing
 * to run WP CLI commands from project root without having to pass the `--path` argument every time.
 */
final readonly class WpCliConfigStep implements FileCreationStep
{
    public const NAME = 'wpcliconfig';

    private FileContentBuilder $builder;
    private Filesystem $filesystem;

    /**
     * @param Locator $locator
     */
    public function __construct(Locator $locator)
    {
        $this->builder = $locator->fileContentBuilder();
        $this->filesystem = $locator->filesystem();
    }

    /**
     * @return string
     */
    public function name(): string
    {
        return self::NAME;
    }

    /**
     * @param Paths $paths
     * @return string
     */
    public function targetPath(Paths $paths): string
    {
        return $paths->root('/wp-cli.yml');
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
     * @param Config $config
     * @param Paths $paths
     * @return int
     */
    public function run(Config $config, Paths $paths): int
    {
        /** @var string $wpConfigDir */
        $wpConfigDir = $config->get(Config::WP_CONFIG_PATH)->unwrapOrFallback($paths->root());

        $built = $this->builder->build(
            $paths,
            'wp-cli.yml',
            [
                'WP_INSTALL_PATH' => $paths->relativeToRoot(Paths::WP),
                'WP_CONFIG_PATH' => "{$wpConfigDir}/wp-config.php",
            ]
        );

        if (!$this->filesystem->writeContent($built, $this->targetPath($paths))) {
            return self::ERROR;
        }

        return self::SUCCESS;
    }

    /**
     * @return string
     */
    public function error(): string
    {
        return 'Error while creating wp-cli.yml';
    }

    /**
     * @return string
     */
    public function success(): string
    {
        return '<comment>wp-cli.yml</comment> saved successfully.';
    }
}
