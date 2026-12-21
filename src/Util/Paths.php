<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Util;

use Composer\Config;
use Composer\Util\Filesystem;

/**
 * Data storage for all relevant paths in a project.
 *
 * Many paths can be configured, this helper provides a way to do the configuration parsing only
 * once that use helper methods to obtain relative or absolute paths to specific folders.
 */
final class Paths
{
    public const ROOT = 'root';
    public const VENDOR = 'vendor';
    public const BIN = 'bin';
    public const WP = 'wp';
    public const WP_PARENT = 'wp-parent';
    public const WP_CONTENT = 'wp-content';
    public const WP_STARTER = 'wp-starter';
    public const TEMPLATES = 'templates';

    /** @var array<string> */
    private array $customTemplatesDir = [];

    /** @var array<string,string>|null */
    private array|null $paths = null;

    /**
     * @param string $root
     * @param Config $config
     * @param array<mixed> $extra
     * @param Filesystem $filesystem
     * @return Paths
     */
    public static function withRoot(
        string $root,
        Config $config,
        array $extra,
        Filesystem $filesystem
    ): Paths {

        if (!is_dir($root)) {
            throw new \InvalidArgumentException('Cant instantiate Paths object from invalid root.');
        }

        $instance = new static($config, $extra, $filesystem);
        $instance->paths = $instance->parse($root);

        return $instance;
    }

    /**
     * @param string $path
     * @param string $parent
     * @return bool
     */
    public static function isPathIn(string $path, string $parent): bool
    {
        $path = rtrim($path, '/');
        $parent = rtrim($parent, '/');

        return ($path === $parent) || str_starts_with($path, "{$parent}/");
    }

    /**
     * @param Config $config
     * @param array<mixed> $extra
     * @param Filesystem $filesystem
     */
    public function __construct(
        private readonly Config $config,
        private readonly array $extra,
        private readonly Filesystem $filesystem
    ) {
    }

    /**
     * @param string $templatesRootDir
     * @return bool False if the given path is not an existing directory, so it was not added.
     */
    public function useCustomTemplatesDir(string $templatesRootDir): bool
    {
        if (!is_dir($templatesRootDir)) {
            return false;
        }

        $this->customTemplatesDir[] = rtrim($templatesRootDir, '/');

        return true;
    }

    /**
     * @param string $pathName Use one of the class constants
     * @param string $to
     * @return string
     */
    public function absolute(string $pathName, string $to = ''): string
    {
        if (!$this->has($pathName)) {
            throw new \InvalidArgumentException(
                sprintf('%s is not a valid WP Starter path key.', $pathName)
            );
        }

        return $this->to($this->paths[$pathName], $to);
    }

    /**
     * @param string $pathName Use one of the class constants
     * @param string $to
     * @return string
     */
    public function relativeToRoot(string $pathName, string $to = ''): string
    {
        if (!$this->has($pathName)) {
            throw new \InvalidArgumentException(
                sprintf('%s is not a valid WP Starter path key.', $pathName)
            );
        }

        if ($pathName === self::ROOT) {
            return $this->filesystem->normalizePath($to);
        }

        $subdir = $this->filesystem->findShortestPath(
            $this->paths[self::ROOT],
            $this->paths[$pathName]
        );

        $to = $this->to('', $to);
        if ($to !== '') {
            $subdir = rtrim($subdir, '/\\') . $to;
        }

        return $subdir;
    }

    /**
     * @param string $to
     * @return string
     */
    public function root(string $to = ''): string
    {
        return $this->absolute(self::ROOT, $to);
    }

    /**
     * @param string $to
     * @return string
     */
    public function vendor(string $to = ''): string
    {
        return $this->absolute(self::VENDOR, $to);
    }

    /**
     * @param string $to
     * @return string
     */
    public function bin(string $to = ''): string
    {
        return $this->absolute(self::BIN, $to);
    }

    /**
     * @param string $to
     * @return string
     */
    public function wp(string $to = ''): string
    {
        return $this->absolute(self::WP, $to);
    }

    /**
     * @param string $to
     * @return string
     */
    public function wpParent(string $to = ''): string
    {
        return $this->absolute(self::WP_PARENT, $to);
    }

    /**
     * @param string $to
     * @return string
     */
    public function wpContent(string $to = ''): string
    {
        return $this->absolute(self::WP_CONTENT, $to);
    }

    /**
     * @param string $to
     * @return string
     */
    public function wpStarter(string $to = ''): string
    {
        return $this->absolute(self::WP_STARTER, $to);
    }

    /**
     * @param string $filename
     * @return string
     */
    public function template(string $filename): string
    {
        foreach ($this->customTemplatesDir as $dir) {
            if (is_file("{$dir}/{$filename}")) {
                return "{$dir}/{$filename}";
            }
        }

        return $this->wpStarter("templates/{$filename}");
    }

    /**
     * @param string $offset
     * @return bool
     */
    public function has(string $offset): bool
    {
        if (!is_array($this->paths)) {
            $this->paths = $this->parse();
        }

        return array_key_exists($offset, $this->paths);
    }

    /**
     * @param string $key
     * @return string
     */
    public function get(string $key): string
    {
        if (!$this->has($key)) {
            throw new \OutOfRangeException("'{$key}' is not a valid WP Starter path index.");
        }

        return $this->paths[$key];
    }

    /**
     * @param string $offset
     * @param string $value
     * @return void
     */
    public function set(string $offset, string $value): void
    {
        if ($this->has($offset)) {
            throw new \BadMethodCallException(
                sprintf(
                    '%s is append-only: can\'t set %s path because that name is already set.',
                    __CLASS__,
                    $offset
                )
            );
        }

        $this->paths[$offset] = $value;
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function toArray(): array
    {
        if (!is_array($this->paths)) {
            $this->paths = $this->parse();
        }

        $paths = $this->paths;
        $paths[self::TEMPLATES] = [$this->wpStarter('templates')];
        foreach ($this->customTemplatesDir as $dir) {
            $paths[self::TEMPLATES][] = $dir;
        }

        return $paths;
    }

    /**
     * @param string|null $root
     * @return array<string, string>
     */
    private function parse(?string $root = null): array
    {
        /** @var string $vendorDir */
        $vendorDir = $this->config->get('vendor-dir');

        /** @var string $binDir */
        $binDir = $this->config->get('bin-dir');

        $cwd = $this->cwd($root, $vendorDir);

        /** @var string $wpInstallDir */
        $wpInstallDir = $this->extra['wordpress-install-dir'] ?? 'wordpress';

        /** @var string $wpContentDir */
        $wpContentDir = $this->extra['wordpress-content-dir'] ?? 'wp-content';

        $wpFullDir = $this->filesystem->normalizePath("{$cwd}/{$wpInstallDir}");
        $wpContentFullDir = $this->filesystem->normalizePath("{$cwd}/{$wpContentDir}");
        $wpParentDir = ($wpFullDir === $cwd) ? $wpFullDir : dirname($wpFullDir);

        if (!self::isPathIn($wpFullDir, $cwd)) {
            throw new \Exception(
                'Config for WP install dir is pointing a dir outside root, '
                . 'WP Starter does not support that.'
            );
        }

        if (!self::isPathIn($wpContentFullDir, $cwd) || ($cwd === $wpContentFullDir)) {
            $to = ($cwd === $wpContentFullDir) ? 'root dir' : 'a dir outside root';
            throw new \Exception(
                "Config for WP content dir is pointing to {$to}, WP Starter does not support that."
            );
        }

        if (!self::isPathIn($wpContentFullDir, $wpParentDir)) {
            throw new \Exception(
                'WP content folder must share parent folder with WP folder, or be contained in it.'
                . ' Use the "wordpress-content-dir" setting to properly set it'
            );
        }

        return [
            self::ROOT => $this->filesystem->normalizePath($cwd),
            self::VENDOR => $this->filesystem->normalizePath($vendorDir),
            self::BIN => $this->filesystem->normalizePath($binDir),
            self::WP => $wpFullDir,
            self::WP_PARENT => $wpParentDir,
            self::WP_CONTENT => $wpContentFullDir,
            self::WP_STARTER => $this->filesystem->normalizePath(dirname(__DIR__, 2)),
        ];
    }

    /**
     * @param string $base
     * @param string $to
     * @return string
     */
    private function to(string $base, string $to): string
    {
        $path = $base;
        if ($to !== '') {
            $hasTrail = str_ends_with($to, '/') || str_ends_with($to, '\\');
            $to = trim($to, '\\/');
            $path = $this->filesystem->normalizePath("{$base}/{$to}");
            if ($hasTrail) {
                $path .= '/';
            }
        }

        return $path;
    }

    /**
     * @param string|null $root
     * @param string $vendorDir
     * @return string
     */
    private function cwd(?string $root, string $vendorDir): string
    {
        $cwd = $root;
        if (($cwd ?? '') === '') {
            $cwd = getcwd() ?: '';
        }

        if ($cwd === '') {
            // if the directory containing this file is inside vendor, WP Starter is required as a
            // dependency, otherwise is the root. In the first case the CWD can be determined as
            // the dir containing the vendor, in the second case as the root of the package.
            $cwd = str_starts_with($this->filesystem->normalizePath(__DIR__), $vendorDir)
                ? dirname($vendorDir)
                : dirname(__DIR__, 2);
        }

        return $this->filesystem->normalizePath($cwd);
    }
}
