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
use WeCodeMore\WpStarter\Util\UrlDownloader;

/**
 * Steps that stores .env.example in root folder.
 *
 * WP Starter can use a .env file to make a WordPress installation usable.
 * This step place a .env.example files in project root which serves as example to build the actual
 * .env file and includes all the possible configuration values that WordPress uses plus a few
 * that are specific to WP Starter.
 */
final class EnvExampleStep implements FileCreationStep, OptionalStep, ConditionalStep
{
    public const NAME = 'envexample';

    private readonly Config $config;
    private readonly Filesystem $filesystem;
    private readonly UrlDownloader $urlDownloader;
    private readonly FileContentBuilder $builder;
    private readonly Salter $salter;
    private string $error = '';
    private string $reason = '';

    /**
     * @param Locator $locator
     */
    public function __construct(Locator $locator)
    {
        $this->config = $locator->config();
        $this->filesystem = $locator->filesystem();
        $this->urlDownloader = $locator->urlDownloader();
        $this->builder = $locator->fileContentBuilder();
        $this->salter = $locator->salter();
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
        if ($config->get(Config::ENV_EXAMPLE)->is(false)) {
            $this->reason = sprintf('disabled via "%s" configuration', Config::ENV_EXAMPLE);

            return false;
        }

        if (is_file($this->targetPath($paths))) {
            $this->reason = '.env.example file already exists';

            return false;
        }

        /** @var string $envFileName */
        $envFileName = $config->get(Config::ENV_FILE)->unwrapOrFallback('.env');
        /** @var string $envDir */
        $envDir = $config->get(Config::ENV_DIR)->unwrapOrFallback('');
        $envFile = $paths->root("{$envDir}/{$envFileName}");

        if (is_file($envFile)) {
            $this->reason = sprintf('environment file "%s" already exists', $envFile);

            return false;
        }

        $this->reason = '';

        return true;
    }

    /**
     * @param Paths $paths
     * @return string
     */
    public function targetPath(Paths $paths): string
    {
        /** @var string $envDir */
        $envDir = $this->config->get(Config::ENV_DIR)->unwrapOrFallback('');

        return $paths->root("{$envDir}/.env.example");
    }

    /**
     * @param Config $config
     * @param Io $io
     * @return bool
     */
    public function askConfirm(Config $config, Io $io): bool
    {
        if ($config->get(Config::ENV_EXAMPLE)->is(OptionalStep::ASK)) {
            $lines = ['Do you want to save .env.example file to your project folder?'];

            return $io->askConfirm($lines, true);
        }

        return true;
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return int
     */
    public function run(Config $config, Paths $paths): int
    {
        /** @var string|bool $source */
        $source = $this->config->get(Config::ENV_EXAMPLE)->unwrapOrFallback(false);
        if (($source === false) || ($source === '')) {
            return Step::NONE;
        }

        [$content, $isDefault] = $this->retrieveSourceContent($source, $paths);
        if ($content === null) {
            if ($this->error === '') {
                $this->error = 'Error retrieving env-example template contents.';
            }
            return Step::ERROR;
        }

        $toWrite = $isDefault
            ? $this->builder->render($content, $this->salter->keys())
            : $content;

        if (!$this->filesystem->writeContent($toWrite, $this->targetPath($paths))) {
            return self::ERROR;
        }

        return self::SUCCESS;
    }

    /**
     * @param true|string $source
     * @param Paths $paths
     * @return array{string|null, bool}
     */
    private function retrieveSourceContent(true|string $source, Paths $paths): array
    {
        $template = $paths->template('.env.example');

        if (($source === true) || ($source === OptionalStep::ASK)) {
            $contents = file_get_contents($template);
            if (($contents === false)) {
                $this->error = "Could not read source of env-example file from {$template}.";

                return [null, true];
            }
            return [$contents, true];
        }

        if (filter_var($source, FILTER_VALIDATE_URL) !== false) {
            /** @var non-empty-string $source */
            $contents = $this->urlDownloader->fetch($source);
            $error = $this->urlDownloader->error();
            if ($error !== '') {
                $this->error = "Could not fetch source of env-example file from {$source}. ";
                $this->error .= $error;

                return [null, false];
            }
            return [$contents, false];
        }

        $realpath = realpath($source);
        if ($realpath === false) {
            $this->error = "{$source} is not a valid relative path to env-example file.";

            return [null, false];
        }

        $isDefault = realpath($template) === $realpath;
        $contents = file_get_contents($realpath);
        if (($contents === false)) {
            $this->error = "Could not read source of env-example file from {$realpath}.";

            return [null, $isDefault];
        }

        return [$contents, $isDefault];
    }

    /**
     * @return string
     */
    public function error(): string
    {
        return $this->error;
    }

    /**
     * @return string
     */
    public function skipped(): string
    {
        return 'env.example copy skipped.';
    }

    /**
     * @return string
     */
    public function success(): string
    {
        return '<comment>env.example</comment> saved successfully.';
    }

    /**
     * @return string
     */
    public function conditionsNotMet(): string
    {
        return $this->reason;
    }
}
