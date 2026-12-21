<?php

namespace WpStarterEndToEnd\CustomSteps;

use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Util\Paths;

final class SectionEditorStep extends MarkerStep
{
    /**
     * @return string
     */
    public function name(): string
    {
        return 'e2e-section-editor';
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return int
     */
    public function run(Config $config, Paths $paths): int
    {
        $editor = $this->locator->wpConfigSectionEditor();

        $editor->append('BEFORE_BOOTSTRAP', "define('E2E_SECTION_APPENDED', true);");
        $editor->prepend('keys', "define('AUTH_KEY', 'e2e-auth-key-from-section-editor');");

        return parent::run($config, $paths);
    }
}
