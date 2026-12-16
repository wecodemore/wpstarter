<?php

namespace WpStarterEndToEnd\CustomSteps;

use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Step\FileCreationStep;
use WeCodeMore\WpStarter\Util\Paths;

final class IndexStep extends MarkerStep implements FileCreationStep
{
    /**
     * @return string
     */
    public function name(): string
    {
        return 'index';
    }

    /**
     * @param Paths $paths
     * @return string
     */
    public function targetPath(Paths $paths): string
    {
        return $paths->wpParent('index.php');
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return int
     */
    public function run(Config $config, Paths $paths): int
    {
        $wpDir = basename(rtrim($paths->wp(), '/'));
        $content = <<<PHP
        <?php
        // Built by the e2e custom index step
        require __DIR__ . '/{$wpDir}/index.php';
        PHP;
        if (!$this->locator->filesystem()->writeContent($content, $this->targetPath($paths))) {
            return self::ERROR;
        }

        return parent::run($config, $paths);
    }
}
