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
use WeCodeMore\WpStarter\Util\Filesystem;
use WeCodeMore\WpStarter\Util\Locator;
use WeCodeMore\WpStarter\Util\OverwriteHelper;
use WeCodeMore\WpStarter\Util\Paths;

/**
 * Step that moves wp-content contents from WP package folder to project wp-content folder.
 *
 * WP Starter assumes that WordPress is installed via Composer, and that very likely includes
 * default themes and plugins that are shipped with WordPress.
 * Because WP Starter also use a different wp-content folder, placed outside WordPress folder,
 * the default themes and plugins are not recognized by WordPress.
 * This step, that can be enabled via configuration, moves the default plugins and themes from the
 * WP wp-content folder to the project wp-content folder, so that WordPress can recognize them.
 * As alternative it is possible to register the themes' folder inside WordPress folder as
 * additional theme root, or install themes separately via Composer, that thanks to installer paths
 * will place them where WordPress can find them.
 */
final class MoveContentStep implements OptionalStep, ConditionalStep
{
    public const NAME = 'movecontent';

    private readonly Filesystem $filesystem;
    private readonly Paths $paths;
    private readonly OverwriteHelper $overwriteHelper;

    private string $error = '';
    private string $reason = '';

    /**
     * @param Locator $locator
     */
    public function __construct(Locator $locator)
    {
        $this->filesystem = $locator->filesystem();
        $this->paths = $locator->paths();
        $this->overwriteHelper = $locator->overwriteHelper();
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
        if (!$config->get(Config::REGISTER_THEME_FOLDER)->is(false)) {
            $this->reason = sprintf(
                'not compatible with a non-false "%s" configuration',
                Config::REGISTER_THEME_FOLDER
            );

            return false;
        }

        if ($config->get(Config::MOVE_CONTENT)->is(false)) {
            $this->reason = sprintf(
                'disabled via "%s" configuration',
                Config::MOVE_CONTENT
            );

            return false;
        }

        if ($paths->wpContent() === '') {
            $this->reason = 'could not determine WordPress content folder';

            return false;
        }

        $this->reason = '';

        return true;
    }

    /**
     * @param Config $config
     * @param Io $io
     * @return bool
     */
    public function askConfirm(Config $config, Io $io): bool
    {
        if (!$config->get(Config::MOVE_CONTENT)->is(OptionalStep::ASK)) {
            return true;
        }

        $question = sprintf(
            'Do you want to move default plugins and themes from WordPress package wp-content dir '
            . 'to content folder: "%s"',
            $this->paths->wpContent()
        );

        return $io->askConfirm([$question], true);
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return int
     */
    public function run(Config $config, Paths $paths): int
    {
        $this->error = '';

        $from = $paths->wp('wp-content');
        $to = $paths->wpContent();

        if (($from === $to) || !is_dir($from)) {
            return self::NONE;
        }

        if (!$this->filesystem->createDir($to)) {
            $this->error = "The folder {$to} does not exist and was not possible to create it.";

            return self::ERROR;
        }

        $moved = (bool) $config->get(Config::PREVENT_OVERWRITE)->unwrapOrFallback(false)
            ? $this->moveDirContents($from, $to)
            : $this->filesystem->moveDir($from, $to);

        if (!$moved) {
            $this->error = "Failed moving the contents of {$from} to {$to}.";

            return self::ERROR;
        }

        return self::SUCCESS;
    }

    /**
     * @return string
     */
    public function error(): string
    {
        return trim($this->error);
    }

    /**
     * @return string
     */
    public function skipped(): string
    {
        return 'moving wp-content contents skipped.';
    }

    /**
     * @return string
     */
    public function success(): string
    {
        return '<comment>wp-content</comment> folder contents moved successfully.';
    }

    /**
     * @return string
     */
    public function conditionsNotMet(): string
    {
        return $this->reason;
    }

    /**
     * @param string $from
     * @param string $to
     * @return bool
     */
    private function moveDirContents(string $from, string $to): bool
    {
        $from = rtrim($this->filesystem->normalizePath($from), '/');
        $to = rtrim($this->filesystem->normalizePath($to), '/');

        // Collect first: moving files while iterating their folder is unreliable.
        $sources = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (($file instanceof \SplFileInfo) && $file->isFile()) {
                $sources[] = $this->filesystem->normalizePath($file->getPathname());
            }
        }

        $failed = 0;
        foreach ($sources as $source) {
            $target = $to . substr($source, strlen($from));
            if (!$this->overwriteHelper->shouldOverwrite($target)) {
                continue;
            }
            if (!$this->filesystem->moveFile($source, $target)) {
                $failed++;
            }
        }

        if ($failed > 0) {
            return false;
        }

        $this->filesystem->removeRealDir($from);

        return true;
    }
}
