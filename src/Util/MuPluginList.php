<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Util;

use Composer\Package\PackageInterface;
use Composer\Util\Filesystem as ComposerFilesystem;
use Symfony\Component\Finder\Finder;
use WeCodeMore\WpStarter\Config\Config;

/**
 * Helper that uses Composer objects to get a list of installed packages and filter them to obtain
 * the list of installed MU plugins and their installation paths.
 */
class MuPluginList
{
    /** @var list<string>|null */
    private ?array $dropins = null;

    /**
     * @param PackageFinder $packageFinder
     * @param Paths $paths
     * @param ComposerFilesystem $filesystem
     */
    public function __construct(
        private readonly PackageFinder $packageFinder,
        private readonly Paths $paths,
        private readonly ComposerFilesystem $filesystem
    ) {
    }

    /**
     * @param Config $config
     * @return array<non-falsy-string, non-falsy-string>
     */
    public function pluginsList(Config $config): array
    {
        $list = [];

        // First, we search for packages with "wordpress-muplugin" type.
        // We store each path we have looked into in an array we'll use below.
        // PHP files found in "wordpress-muplugin" packages' root will need the use "Plugin name"
        // header to have them loaded, unless a single file is found in path.
        $packagesPaths = [];
        $packages = $this->packageFinder->findByType('wordpress-muplugin');
        foreach ($packages as $package) {
            $paths = $this->pathsForPluginPackage($package);
            if ($paths === []) {
                continue;
            }

            $name = $package->getName();
            $multi = count($paths) > 1;
            foreach ($paths as $path) {
                $packagesPaths[] = dirname($path);
                /** @var non-falsy-string $key */
                $key = $multi ? "{$name}_" . pathinfo($path, PATHINFO_FILENAME) : $name;
                $list[$key] = $path;
            }
        }

        // Now we check any subdirectory of MU plugins folder, which we haven't looked into yet
        // (that's why we store the array above), to see if there's any MU plugin to load in there.
        // This is necessary because MU plugins in the wp.org repository don't have the
        // "wordpress-muplugin" type, because wp.org doesn't allow it.
        // We can move them to the MU plugin folder via installers path, but we then need to have
        // them loaded.
        // Because we have no indication files are actually plugins, we require the plugin header to
        // be there even if a single PHP file is in a path.
        $list += $this->findInSubfolders($packagesPaths, $config);

        // WordPress loads MU plugins sorted by path, and so do we.
        asort($list, SORT_STRING);

        return $list;
    }

    /**
     * @param list<non-empty-string> $packagesPaths
     * @param Config $config
     * @return array<non-falsy-string, non-falsy-string>
     */
    private function findInSubfolders(array $packagesPaths, Config $config): array
    {
        $muPluginsDir = $this->paths->wpContent('/mu-plugins/');
        if (!is_dir($muPluginsDir)) {
            return [];
        }

        $muPluginsSubDirs = Finder::create()
            ->in($muPluginsDir)
            ->depth(0)
            ->directories()
            ->ignoreUnreadableDirs()
            ->ignoreVCS(true)
            ->sortByName();

        $list = [];
        foreach ($muPluginsSubDirs as $muSubDir) {
            $muDirPath = $this->filesystem->normalizePath($muSubDir->getPathname());
            if (in_array($muDirPath, $packagesPaths, true)) {
                continue;
            }
            $morePaths = $this->mupluginsPathsInDir($muDirPath, true, $config);
            $name = basename($muDirPath);
            $multi = count($morePaths) > 1;
            foreach ($morePaths as $path) {
                /** @var non-falsy-string $key */
                $key = $multi ? "{$name}_" . pathinfo($path, PATHINFO_FILENAME) : $name;
                $list[$key] = $path;
            }
        }

        return $list;
    }

    /**
     * @param PackageInterface $package
     * @return list<non-falsy-string>
     */
    private function pathsForPluginPackage(PackageInterface $package): array
    {
        $path = $this->packageFinder->findPathOf($package);
        if ($path === '') {
            return [];
        }

        $root = $this->paths->root('/');
        if (!str_starts_with($path, $root)) {
            $path = $this->paths->root($path);
        }

        if (!file_exists($path)) {
            return [];
        }

        return $this->mupluginsPathsInDir($path, false);
    }

    /**
     * @param string $path
     * @param bool $requireHeader
     * @param Config|null $config
     * @return list<non-falsy-string>
     */
    private function mupluginsPathsInDir(
        string $path,
        bool $requireHeader,
        ?Config $config = null
    ): array {

        $files = Finder::create()->in($path)
            ->name('*.php')
            ->depth(0)
            ->ignoreUnreadableDirs()
            ->ignoreVCS(true)
            ->ignoreDotFiles(true)
            ->files()
            ->sortByName();

        $count = $files->count();
        if ($count === 0) {
            return [];
        }

        // If a folder contains a single file, and we know the folder is for a MU plugin, then
        // we can assume that file is the file to load without checking plugin header.
        // A header is required when we don't know for sure the path belongs to a MU plugin package.
        $single = ($count === 1) && !$requireHeader;

        $paths = [];
        foreach ($files as $file) {
            if (!$file->isReadable()) {
                continue;
            }
            /** @var non-falsy-string $filePath */
            $filePath = $this->filesystem->normalizePath($file->getRealPath());
            if (($config !== null) && $this->isDropinPath($filePath, $config)) {
                continue;
            }
            if ($single || $this->isPluginFile($filePath)) {
                $paths[] = $filePath;
            }
        }

        return $paths;
    }

    /**
     * @param string $file
     * @return bool
     */
    private function isPluginFile(string $file): bool
    {
        $data = false;
        $handle = null;
        try {
            $handle = @fopen($file, 'r');
            if (is_resource($handle)) {
                $data = @fread($handle, 8192);
            }
        } catch (\Throwable) {
            return false;
        } finally {
            is_resource($handle) and @fclose($handle);
        }

        if ($data === false) {
            return false;
        }

        $data = str_replace("\r", "\n", $data);

        return preg_match('/^[ \t\/*#@]*Plugin Name:(.*)$/mi', $data) === 1;
    }

    /**
     * @param string $path
     * @param Config $config
     * @return bool
     */
    private function isDropinPath(string $path, Config $config): bool
    {
        $realpath = realpath($path);
        $realpath = ($realpath !== false) ? $this->filesystem->normalizePath($realpath) : '';

        return in_array($realpath, $this->dropinsList($config), true);
    }

    /**
     * @param Config $config
     * @return list<string>
     */
    private function dropinsList(Config $config): array
    {
        if ($this->dropins !== null) {
            return $this->dropins;
        }

        $this->dropins = [];
        /** @var array<string, string> $dropins */
        $dropins = $config->get(Config::DROPINS)->unwrapOrFallback([]);
        foreach ($dropins as $dropin) {
            if (filter_var($dropin, FILTER_VALIDATE_URL) !== false) {
                continue;
            }
            $dropinPath = realpath($dropin);
            if ($dropinPath !== false) {
                $this->dropins[] = $this->filesystem->normalizePath($dropinPath);
            }
        }

        return $this->dropins;
    }
}
