<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Config;

use WeCodeMore\WpStarter\Util\DbChecker;
use WeCodeMore\WpStarter\Util\Filesystem;

/**
 * Data storage for configuration.
 *
 * A single place that can be used to access validated configuration read from JSON configuration,
 * but also to pass arbitrary data across steps.
 */
final class Config
{
    public const AUTOLOAD = 'autoload';
    public const CACHE_ENV = 'cache-env';
    public const CHECK_VCS_IGNORE = 'check-vcs-ignore';
    public const COMMAND_STEPS = 'command-steps';
    public const COMPOSER_UPDATED_PACKAGES = 'composer-updated-packages';
    public const CONTENT_DEV_DIR = 'content-dev-dir';
    public const CONTENT_DEV_OPERATION = 'content-dev-op';
    public const CREATE_VCS_IGNORE_FILE = 'create-vcs-ignore-file';
    public const CUSTOM_STEPS = 'custom-steps';
    public const DB_CHECK = 'db-check';
    public const DROPINS = 'dropins';
    public const DROPINS_OPERATION = 'dropins-op';
    public const EARLY_HOOKS_FILE = 'early-hook-file';
    public const ENV_BOOTSTRAP_DIR = 'env-bootstrap-dir';
    public const ENV_DIR = 'env-dir';
    public const ENV_EXAMPLE = 'env-example';
    public const ENV_FILE = 'env-file';
    public const IS_COMPOSER_INSTALL = 'is-composer-install';
    public const IS_COMPOSER_UPDATE = 'is-composer-update';
    public const IS_WPSTARTER_COMMAND = 'is-wpstarter-command';
    public const IS_WPSTARTER_SELECTED_COMMAND = 'is-wpstarter-selected-command';
    public const MOVE_CONTENT = 'move-content';
    public const PREVENT_OVERWRITE = 'prevent-overwrite';
    public const REGISTER_THEME_FOLDER = 'register-theme-folder';
    public const REQUIRE_WP = 'require-wp';
    public const SCRIPTS = 'scripts';
    public const SKIP_STEPS = 'skip-steps';
    public const TEMPLATES_DIR = 'templates-dir';
    public const WP_CONFIG_PATH = 'wp-config-php-path';
    public const WP_VERSION = 'wp-version';

    public const DEFAULTS = [
        self::AUTOLOAD => 'wpstarter-autoload.php',
        self::CACHE_ENV => true,
        self::CHECK_VCS_IGNORE => true,
        self::COMMAND_STEPS => null,
        self::COMPOSER_UPDATED_PACKAGES => [],
        self::CONTENT_DEV_DIR => 'content-dev',
        self::CONTENT_DEV_OPERATION => Filesystem::OP_AUTO,
        self::CREATE_VCS_IGNORE_FILE => true,
        self::CUSTOM_STEPS => null,
        self::DB_CHECK => DbChecker::CHECK_AUTO,
        self::DROPINS => null,
        self::DROPINS_OPERATION => Filesystem::OP_AUTO,
        self::EARLY_HOOKS_FILE => '',
        self::ENV_BOOTSTRAP_DIR => null,
        self::ENV_DIR => null,
        self::ENV_EXAMPLE => true,
        self::ENV_FILE => '.env',
        self::IS_COMPOSER_INSTALL => null,
        self::IS_WPSTARTER_COMMAND => null,
        self::IS_COMPOSER_UPDATE => null,
        self::IS_WPSTARTER_SELECTED_COMMAND => null,
        self::MOVE_CONTENT => false,
        self::PREVENT_OVERWRITE => null,
        self::REGISTER_THEME_FOLDER => false,
        self::REQUIRE_WP => true,
        self::SCRIPTS => [],
        self::SKIP_STEPS => null,
        self::TEMPLATES_DIR => null,
        self::WP_VERSION => null,
    ];

    public const VALIDATION_MAP = [
        self::AUTOLOAD => 'validatePath',
        self::CACHE_ENV => 'validateBool',
        self::CHECK_VCS_IGNORE => 'validateBoolOrAsk',
        self::COMMAND_STEPS => 'validateSteps',
        self::COMPOSER_UPDATED_PACKAGES => 'validateArray',
        self::CONTENT_DEV_DIR => 'validatePath',
        self::CONTENT_DEV_OPERATION => 'validateContentDevOperation',
        self::CREATE_VCS_IGNORE_FILE => 'validateBoolOrAsk',
        self::CUSTOM_STEPS => 'validateSteps',
        self::DB_CHECK => 'validateDbCheck',
        self::DROPINS => 'validateDropins',
        self::DROPINS_OPERATION => 'validateDropinsOperation',
        self::EARLY_HOOKS_FILE => 'validatePath',
        self::ENV_BOOTSTRAP_DIR => 'validateDirName',
        self::ENV_DIR => 'validateDirName',
        self::ENV_EXAMPLE => 'validateBoolOrAskOrUrlOrPath',
        self::ENV_FILE => 'validateFileName',
        self::IS_COMPOSER_INSTALL => 'validateBool',
        self::IS_COMPOSER_UPDATE => 'validateBool',
        self::IS_WPSTARTER_COMMAND => 'validateBool',
        self::IS_WPSTARTER_SELECTED_COMMAND => 'validateBool',
        self::MOVE_CONTENT => 'validateBoolOrAsk',
        self::PREVENT_OVERWRITE => 'validateOverwrite',
        self::REGISTER_THEME_FOLDER => 'validateBoolOrAsk',
        self::REQUIRE_WP => 'validateBool',
        self::TEMPLATES_DIR => 'validatePath',
        self::SCRIPTS => 'validateScripts',
        self::SKIP_STEPS => 'validateArray',
        self::WP_VERSION => 'validateWpVersion',
    ];

    /** @var array<string, Result> */
    private array $configs;

    /** @var array<mixed> */
    private array $raw;

    /** @var array<string, callable(mixed):Result> */
    private array $validationMap = [];

    /**
     * @param array<mixed> $configs
     * @param Validator $validator
     */
    public function __construct(array $configs, Validator $validator)
    {
        $this->configs = [];
        $this->raw = array_merge(self::DEFAULTS, $configs);

        foreach (self::VALIDATION_MAP as $key => $method) {
            /** @var callable(mixed):Result $callback */
            $callback = [$validator, $method];
            $this->validationMap[$key] = $callback;
        }
    }

    /**
     * @param string $name
     * @param callable $callback
     * @return Config
     */
    public function appendValidator(string $name, callable $callback): Config
    {
        if (array_key_exists($name, self::VALIDATION_MAP)) {
            throw new \InvalidArgumentException(
                "It is not possible to overwrite default validation callback for {$name}."
            );
        }

        $this->validationMap[$name] = static function (mixed $value) use ($callback): Result {
            try {
                $validated = Result::ok($callback($value));
            } catch (\Throwable $error) {
                $validated = Result::error($error);
            }

            return $validated;
        };

        return $this;
    }

    /**
     * @param mixed $offset
     * @return bool
     */
    public function has(mixed $offset): bool
    {
        if (!is_string($offset)) {
            return false;
        }

        return array_key_exists($offset, $this->raw) || array_key_exists($offset, $this->configs);
    }

    /**
     * @param string $key
     * @return Result
     */
    public function get(string $key): Result
    {
        if (!$this->has($key)) {
            return Result::none();
        }

        if (array_key_exists($key, $this->configs)) {
            return $this->configs[$key];
        }

        $this->configs[$key] = $this->validateValue($key, $this->raw[$key]);
        unset($this->raw[$key]);

        return $this->configs[$key];
    }

    /**
     * The reason for this to exist is that because steps have access to Config, allowing additional
     * arbitrary values to it means steps can "communicate".
     *
     * @param string $key
     * @param mixed $value
     * @return void
     */
    public function set(string $key, mixed $value): void
    {
        $isNew = !$this->has($key);
        $currentValue = $isNew ? null : $this->get($key)->unwrapOrFallback();
        $isEmpty = $currentValue === null;
        $isWritable = !$isEmpty
            && array_key_exists($key, self::DEFAULTS)
            && self::DEFAULTS[$key] === $currentValue;

        if (!$isNew && !$isEmpty && !$isWritable) {
            throw new \BadMethodCallException(
                sprintf(
                    '%s setting cannot be set, it already set with a non-default value.',
                    $key
                )
            );
        }

        $this->configs[$key] = $this->validateValue($key, $value);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [];
        foreach (array_keys($this->validationMap) as $key) {
            $default = array_key_exists($key, self::DEFAULTS) ? self::DEFAULTS[$key] : null;
            $data[$key] = $this->get($key)->unwrapOrFallback($default);
        }

        return $data;
    }

    /**
     * @param string $name
     * @param mixed $value
     * @return Result
     */
    private function validateValue(string $name, mixed $value): Result
    {
        /** @var null|callable(mixed):Result $callback */
        $callback = $this->validationMap[$name] ?? null;

        return is_callable($callback) ? $callback($value) : Result::ok($value);
    }
}
