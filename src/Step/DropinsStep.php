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
use WeCodeMore\WpStarter\Io\Question;
use WeCodeMore\WpStarter\Util\Filesystem;
use WeCodeMore\WpStarter\Util\Locator;
use WeCodeMore\WpStarter\Util\OverwriteHelper;
use WeCodeMore\WpStarter\Util\PackageFinder;
use WeCodeMore\WpStarter\Util\Paths;
use WeCodeMore\WpStarter\Util\UrlDownloader;

/**
 * Step to process dropins.
 *
 * Even if dropins are supported by Composer installers, often the only way to place them *directly*
 * in WP content folder (where WordPress recognize them), is to put them there before Composer is
 * even ran, so basically make them part of the project, which makes hard to reuse them.
 * WP Starter, via this step, allows taking dropins from an arbitrary source (local paths or URLs)
 * and put in WP content folder. Moreover, if dropins are placed in subfolders of wp-content by
 * Composer (thanks to Composer installers) then this step moves them up to content folder.
 */
final class DropinsStep implements ConditionalStep
{
    public const NAME = 'dropins';

    public const DROPINS = [
        'advanced-cache.php',
        'db.php',
        'db-error.php',
        'install.php',
        'maintenance.php',
        'object-cache.php',
        'sunrise.php',
        'blog-deleted.php',
        'blog-inactive.php',
        'blog-suspended.php',
    ];

    private readonly Io $io;
    private readonly PackageFinder $packageFinder;
    private readonly UrlDownloader $urlDownloader;
    private readonly Filesystem $filesystem;
    private readonly OverwriteHelper $overwriteHelper;
    private string $error = '';
    private string $success = '';
    private string $reason = '';

    /**
     * @param Locator $locator
     */
    public function __construct(Locator $locator)
    {
        $this->io = $locator->io();
        $this->packageFinder = $locator->packageFinder();
        $this->urlDownloader = $locator->urlDownloader();
        $this->filesystem = $locator->filesystem();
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
        if ($paths->wpContent() === '') {
            $this->reason = 'WordPress content path not determined';

            return false;
        }

        $byConfig = $config->get(Config::DROPINS)->unwrapOrFallback([]);
        $byPackage = $this->packageFinder->findByType('wordpress-dropin');

        if (($byConfig === []) && ($byPackage === [])) {
            $this->reason = 'no dropins found';

            return false;
        }

        $this->reason = '';

        return true;
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return int
     */
    public function run(Config $config, Paths $paths): int
    {
        $this->error = '';
        $this->success = '';

        $operation = $this->determineOperation($config);
        if ($operation === Filesystem::OP_NONE) {
            return Step::NONE;
        }

        $fromPackages = $this->publishDropinsFromPackages($paths, $operation);
        $custom = $this->publishCustomDropins($config, $paths, $operation);

        $result = 0;

        if ((($fromPackages | $custom) & Step::SUCCESS) === Step::SUCCESS) {
            $result |= Step::SUCCESS;
        }

        if ((($fromPackages | $custom) & Step::ERROR) === Step::ERROR) {
            $result |= Step::ERROR;
        }

        return $result ?: Step::NONE;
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
    public function success(): string
    {
        return trim($this->success);
    }

    /**
     * @param Paths $paths
     * @param string $operation
     * @return int
     */
    private function publishDropinsFromPackages(Paths $paths, string $operation): int
    {
        $installed = $this->packageFinder->findByType('wordpress-dropin');
        if ($installed === []) {
            return Step::NONE;
        }

        $all = 0;
        $done = 0;
        foreach ($installed as $package) {
            $dir = $this->packageFinder->findPathOf($package);
            if (!is_dir($dir)) {
                continue;
            }
            $all++;
            if ($this->publishDropinsFromInstalledPath($dir, $paths, $operation)) {
                $done++;
            }
        }

        if ($all === $done) {
            return Step::SUCCESS;
        }

        if (($all > 0) && ($done === 0)) {
            return Step::ERROR;
        }

        return Step::SUCCESS | Step::ERROR;
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @param string $operation
     * @return int
     */
    private function publishCustomDropins(Config $config, Paths $paths, string $operation): int
    {
        /** @var array<string, string> $customDropins */
        $customDropins = $config->get(Config::DROPINS)->unwrapOrFallback([]);
        if ($customDropins === []) {
            return Step::NONE;
        }

        // Count results here: `$this->error` is shared with dropins from packages.
        $done = 0;
        $failed = 0;
        foreach ($customDropins as $basename => $url) {
            $result = $this->runDropinStep($basename, $url, $config, $paths, $operation);
            if ($result === Step::SUCCESS) {
                $done++;
            }
            if ($result === Step::ERROR) {
                $failed++;
            }
        }

        if ($failed === 0) {
            return Step::SUCCESS;
        }

        if ($done === 0) {
            return Step::ERROR;
        }

        return Step::SUCCESS | Step::ERROR;
    }

    /**
     * @param string $srcDir
     * @param Paths $paths
     * @param string $operation
     * @return bool
     */
    private function publishDropinsFromInstalledPath(
        string $srcDir,
        Paths $paths,
        string $operation
    ): bool {

        $all = 0;
        $done = 0;
        $target = $paths->wpContent();
        foreach (self::DROPINS as $file) {
            if (!is_file("{$srcDir}/{$file}")) {
                continue;
            }

            if (
                file_exists("{$target}/{$file}")
                && !$this->overwriteHelper->shouldOverwrite("{$target}/{$file}")
            ) {
                continue;
            }

            $all++;
            $sourcePath = "{$srcDir}/{$file}";
            $targetPath = "{$target}/{$file}";
            $this->filesystem->unlinkOrRemove($targetPath);
            if (!$this->filesystem->symlinkOrCopyOperation($sourcePath, $targetPath, $operation)) {
                $this->error .= "Error copying {$file} dropin to {$target}\n";
                continue;
            }

            $done++;
        }

        return $all === $done;
    }

    /**
     * @param string $basename
     * @param string $url
     * @param Config $config
     * @param Paths $paths
     * @param string $operation
     * @return int
     */
    private function runDropinStep(
        string $basename,
        string $url,
        Config $config,
        Paths $paths,
        string $operation
    ): int {

        $step = new DropinStep(
            $basename,
            $url,
            $operation,
            $this->io,
            $this->urlDownloader,
            $this->overwriteHelper,
            $this->filesystem
        );

        // A dropin not allowed has an invalid source: that is an error.
        $result = $step->allowed($config, $paths) ? $step->run($config, $paths) : Step::ERROR;
        match ($result) {
            Step::SUCCESS => $this->success .= $step->success() . "\n",
            Step::ERROR => $this->error .= $step->error() . "\n",
            default => null,
        };

        return $result;
    }

    /**
     * @param Config $config
     * @return string
     */
    private function determineOperation(Config $config): string
    {
        /** @var string $operation */
        $operation = $config
            ->get(Config::DROPINS_OPERATION)
            ->unwrapOrFallback(Filesystem::OP_AUTO);
        if ($operation === OptionalStep::ASK) {
            return $this->askOperation();
        }

        return $operation;
    }

    /**
     * @return string
     */
    private function askOperation(): string
    {
        $question = new Question(
            [
                'Which operation do you want to perform for dropins '
                . 'to make them available in WP content dir?',
            ],
            ['a' => '[A]uto', 's' => '[S]ymlink', 'c' => '[C]opy', 'n' => '[N]othing'],
            'a'
        );

        return match ($this->io->ask($question)) {
            'a' => Filesystem::OP_AUTO,
            's' => Filesystem::OP_SYMLINK,
            'c' => Filesystem::OP_COPY,
            default => Filesystem::OP_NONE,
        };
    }

    /**
     * @return string
     */
    public function conditionsNotMet(): string
    {
        return $this->reason;
    }
}
