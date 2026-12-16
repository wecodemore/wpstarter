<?php

namespace WpStarterEndToEnd\CustomSteps;

use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Step\FileCreationStep;
use WeCodeMore\WpStarter\Util\Paths;

/**
 * The example step from the "Custom Steps Development" docs chapter.
 */
final class HtaccessStep extends MarkerStep implements FileCreationStep
{
    /**
     * @return string
     */
    public function name(): string
    {
        return 'e2e-htaccess';
    }

    /**
     * @param Paths $paths
     * @return string
     */
    public function targetPath(Paths $paths): string
    {
        return $paths->wpParent('.htaccess');
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return int
     */
    public function run(Config $config, Paths $paths): int
    {
        $from = $paths->wpParent('/');
        $to = $paths->wp('/');
        $relative = ($from === $to)
            ? ''
            : $this->locator->composerFilesystem()->findShortestPath($from, $to, true);

        $rules = [
            '<IfModule mod_rewrite.c>',
            'RewriteEngine On',
            'RewriteBase /',
            'RewriteRule ^index\.php$ - [L]',
            'RewriteCond %{REQUEST_FILENAME} -f [OR]',
            'RewriteCond %{REQUEST_FILENAME} -d',
            'RewriteRule ^ - [L]',
        ];
        if ($relative !== '') {
            $rules[] = "RewriteRule ^(wp-(content|admin|includes).*) {$relative}/\$1 [L]";
            $rules[] = "RewriteRule ^(.*\\.php)\$ {$relative}/\$1 [L]";
        }
        $rules[] = 'RewriteRule . index.php [L]';
        $rules[] = '</IfModule>';

        $content = implode("\n", $rules) . "\n";
        $target = $this->targetPath($paths);
        if (!$this->locator->filesystem()->writeContent($content, $target)) {
            return self::ERROR;
        }

        return parent::run($config, $paths);
    }
}
