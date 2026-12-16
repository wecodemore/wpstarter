<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Util;

use Composer\Installer\InstallationManager;
use Composer\Package\BasePackage;
use Composer\Package\PackageInterface;
use Composer\Repository\RepositoryInterface;
use Composer\Util\Filesystem as ComposerFilesystem;

class PackageFinder
{
    /** @var list<BasePackage>|null */
    private array|null $packages = null;

    /**
     * @param RepositoryInterface $packageRepo
     * @param InstallationManager $installationManager
     * @param ComposerFilesystem $filesystem
     */
    public function __construct(
        private readonly RepositoryInterface $packageRepo,
        private readonly InstallationManager $installationManager,
        private readonly ComposerFilesystem $filesystem
    ) {
    }

    /**
     * @param string $type
     * @return list<PackageInterface>
     */
    public function findByType(string $type): array
    {
        if ($type === '') {
            return [];
        }

        $list = [];
        $packages = $this->all();

        foreach ($packages as $package) {
            if ($package->getType() === $type) {
                $list[] = $package;
            }
        }

        return $list;
    }

    /**
     * @param PackageInterface $package
     * @return string
     */
    public function findPathOf(PackageInterface $package): string
    {
        $path = $this->installationManager->getInstallPath($package);

        return is_string($path) ? $this->filesystem->normalizePath($path) : '';
    }

    /**
     * @param string $vendor
     * @return list<PackageInterface>
     */
    public function findByVendor(string $vendor): array
    {
        if ($vendor === '') {
            return [];
        }

        $list = [];
        $packages = $this->all();

        $vendor = rtrim($vendor, '/') . '/';

        foreach ($packages as $package) {
            if (
                stripos($package->getPrettyName(), $vendor) === 0
                || stripos($package->getName(), $vendor) === 0
            ) {
                $list[] = $package;
            }
        }

        return $list;
    }

    /**
     * @param string $name
     * @return PackageInterface|null
     */
    public function findByName(string $name): ?PackageInterface
    {
        if ($name === '') {
            return null;
        }

        $packages = $this->all();

        foreach ($packages as $package) {
            $packageName = $package->getName();
            $packagePrettyName = $package->getPrettyName();
            if (
                ($packageName === $name)
                || ($packagePrettyName === $name)
                || fnmatch($name, $packageName, FNM_PATHNAME | FNM_PERIOD | FNM_CASEFOLD)
                || fnmatch($name, $packagePrettyName, FNM_PATHNAME | FNM_PERIOD | FNM_CASEFOLD)
            ) {
                return $package;
            }
        }

        return null;
    }

    /**
     * @param string $name
     * @return list<PackageInterface>
     */
    public function search(string $name): array
    {
        if ($name === '') {
            return [];
        }

        $packages = $this->all();
        if (($name === '*') || ($name === '*/*')) {
            return $packages;
        }

        $found = [];

        $name = strtolower($name);
        foreach ($packages as $package) {
            $packageName = strtolower($package->getName());
            $packagePrettyName = strtolower($package->getPrettyName());
            if (
                ($packageName === $name)
                || ($packagePrettyName === $name)
                || fnmatch($name, $packageName, FNM_PATHNAME | FNM_PERIOD)
                || fnmatch($name, $packagePrettyName, FNM_PATHNAME | FNM_PERIOD)
            ) {
                $found[] = $package;
            }
        }

        return $found;
    }

    /**
     * @return list<BasePackage>
     */
    private function all(): array
    {
        if (!is_array($this->packages)) {
            $this->packages = array_values($this->packageRepo->getPackages());
        }

        return $this->packages;
    }
}
