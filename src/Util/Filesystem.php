<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Util;

use Composer\Util\Filesystem as ComposerFilesystem;
use Composer\Util\Platform;

/**
 * Wrapper for Composer Filesystem with custom functionalities.
 *
 * @method string normalizePath(string $path)
 * @method string findShortestPath(string $from, string $to, bool $bothDirs = false)
 * @method bool isAbsolutePath(string $path)
 */
readonly class Filesystem
{
    public const OP_AUTO = 'auto';
    public const OP_COPY = 'copy';
    public const OP_SYMLINK = 'symlink';
    public const OP_NONE = 'none';
    public const OPERATIONS = [self::OP_AUTO, self::OP_COPY, self::OP_SYMLINK, self::OP_NONE];

    /**
     * @param ComposerFilesystem $filesystem
     */
    public function __construct(
        private ComposerFilesystem $filesystem
    ) {
    }

    /**
     * @param string $name
     * @param array<mixed> $arguments
     * @return mixed
     */
    public function __call(string $name, array $arguments = []): mixed
    {
        if (!method_exists($this->filesystem, $name)) {
            throw new \Error(sprintf('Call to undefined method %s::%s()', __CLASS__, $name));
        }

        return $this->filesystem->{$name}(...$arguments); // @phpstan-ignore method.dynamicName
    }

    /**
     * Save some textual content to a file in given path.
     *
     * @param string $content
     * @param string $targetPath
     * @return bool
     */
    public function writeContent(string $content, string $targetPath): bool
    {
        try {
            $parent = dirname($this->filesystem->normalizePath($targetPath));

            if (!$this->createDir($parent)) {
                return false;
            }

            $exists = file_exists($targetPath);
            if ($exists && !is_file($targetPath)) {
                return false;
            }

            $currentContent = $exists ? file_get_contents($targetPath) : null;
            if ($currentContent === $content) {
                return true;
            }

            return file_put_contents($targetPath, $content) !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Move a single file from a source to a destination.
     *
     * @param string $sourcePath
     * @param string $targetPath
     * @return bool
     */
    public function moveFile(string $sourcePath, string $targetPath): bool
    {
        return $this->copyOrMoveFile($sourcePath, $targetPath, false);
    }

    /**
     * Copy a single file from a source to a destination.
     *
     * @param string $sourcePath
     * @param string $targetPath
     * @return bool
     */
    public function copyFile(string $sourcePath, string $targetPath): bool
    {
        return $this->copyOrMoveFile($sourcePath, $targetPath, true);
    }

    /**
     * Recursively move all files from a directory to another.
     *
     * @param string $sourcePath
     * @param string $targetPath
     * @return bool
     */
    public function moveDir(string $sourcePath, string $targetPath): bool
    {
        return $this->copyOrMoveDir($sourcePath, $targetPath, false);
    }

    /**
     * Recursively copy all files from a directory to another.
     *
     * @param string $sourcePath
     * @param string $targetPath
     * @return bool
     */
    public function copyDir(string $sourcePath, string $targetPath): bool
    {
        return $this->copyOrMoveDir($sourcePath, $targetPath, true);
    }

    /**
     * Symlink implementation which uses junction on dirs on Windows.
     *
     * @param string $targetPath
     * @param string $linkPath
     * @return bool
     */
    public function symlink(string $targetPath, string $linkPath): bool
    {
        try {
            if (!file_exists($targetPath)) {
                return false;
            }

            if (file_exists($linkPath) || $this->isLink($linkPath)) {
                $this->removeLink($linkPath);
            }

            $isWindows = Platform::isWindows();
            $directories = is_dir($targetPath);

            if ($isWindows && $directories) {
                $this->filesystem->junction($targetPath, $linkPath);

                return $this->filesystem->isJunction($linkPath);
            }

            $absolute = $this->filesystem->isAbsolutePath($targetPath)
                && $this->filesystem->isAbsolutePath($linkPath);

            // Attempt relative symlink, but not on Windows
            if ($absolute && !$isWindows) {
                return $this->filesystem->relativeSymlink($targetPath, $linkPath);
            }

            return @symlink($targetPath, $linkPath);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param string $sourcePath
     * @param string $targetPath
     * @return bool
     */
    public function symlinkOrCopy(string $sourcePath, string $targetPath): bool
    {
        if ($this->symlink($sourcePath, $targetPath)) {
            return true;
        }

        $realpath = realpath($sourcePath);
        if ($realpath === false) {
            return false;
        }

        return is_dir($realpath)
            ? $this->copyDir($realpath, $targetPath)
            : $this->copyFile($realpath, $targetPath);
    }

    /**
     * @param string $source
     * @param string $target
     * @param string $operation
     * @return bool
     */
    public function symlinkOrCopyOperation(string $source, string $target, string $operation): bool
    {
        if (!in_array($operation, self::OPERATIONS, true) || ($operation === self::OP_NONE)) {
            return false;
        }

        try {
            return match ($operation) {
                self::OP_SYMLINK => $this->symlink($source, $target),
                self::OP_COPY => is_file($source)
                    ? $this->copyFile($source, $target)
                    : $this->copyDir($source, $target),
                default => $this->symlinkOrCopy($source, $target),
            };
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Create a directory recursively, derived from wp_makedir_p.
     *
     * @param string $targetPath
     * @return bool
     */
    public function createDir(string $targetPath): bool
    {
        try {
            $targetPath = $this->filesystem->normalizePath($targetPath);

            if (file_exists($targetPath)) {
                return @is_dir($targetPath);
            }

            $parentDir = dirname($targetPath);
            while (($parentDir !== '.') && !is_dir($parentDir)) {
                $parentDir = dirname($parentDir);
            }

            $stat = @stat($parentDir);
            $permissions = is_array($stat) ? ($stat['mode'] & 0007777) : 0755;

            if (!@mkdir($targetPath, $permissions, true) && !is_dir($targetPath)) {
                return false;
            }

            if ($permissions !== ($permissions & ~umask())) {
                $nameParts = explode('/', substr($targetPath, strlen($parentDir) + 1) ?: '');
                for ($i = 1, $count = count($nameParts); $i <= $count; $i++) {
                    $dirname = $parentDir . '/' . implode('/', array_slice($nameParts, 0, $i));
                    @chmod($dirname, $permissions);
                }
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Remove a directory only if "real".
     *
     * @param string $directory
     * @return bool
     */
    public function removeRealDir(string $directory): bool
    {
        try {
            if ($this->isLink($directory)) {
                return false;
            }

            if (is_dir($directory)) {
                return $this->filesystem->removeDirectory($directory);
            }

            return !file_exists($directory);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param string $path
     * @return bool
     */
    public function isLink(string $path): bool
    {
        return $this->filesystem->isSymlinkedDirectory($path)
            || $this->filesystem->isJunction($path)
            || is_link($path);
    }

    /**
     * @param string $path
     * @return bool
     */
    public function unlinkOrRemove(string $path): bool
    {
        try {
            if ($this->isLink($path)) {
                return $this->removeLink($path);
            }

            return !file_exists($path) || $this->filesystem->remove($path);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Composer's `unlink()` can't remove Windows junctions, which `symlink()` creates for dirs.
     *
     * @param string $path
     * @return bool
     */
    private function removeLink(string $path): bool
    {
        return $this->filesystem->isJunction($path)
            ? $this->filesystem->removeJunction($path)
            : $this->filesystem->unlink($path);
    }

    /**
     * @param string $sourcePath
     * @param string $targetPath
     * @param bool $copy
     * @return bool
     */
    private function copyOrMoveFile(string $sourcePath, string $targetPath, bool $copy): bool
    {
        try {
            $sourcePath = realpath($sourcePath);
            if (($sourcePath === false) || !is_file($sourcePath)) {
                return false;
            }

            $targetPath = $this->filesystem->normalizePath($targetPath);
            if (!$this->createDir(dirname($targetPath))) {
                return false;
            }

            $this->unlinkOrRemove($targetPath);

            $copy
                ? copy($sourcePath, $targetPath)
                : $this->filesystem->rename($sourcePath, $targetPath);

            return file_exists($targetPath);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param string $sourcePath
     * @param string $targetPath
     * @param bool $copy
     * @return bool
     */
    private function copyOrMoveDir(string $sourcePath, string $targetPath, bool $copy): bool
    {
        try {
            $sourcePath = realpath($sourcePath);
            if (($sourcePath === false) || !is_dir($sourcePath)) {
                return false;
            }

            $targetPath = $this->filesystem->normalizePath($targetPath);
            $exists = file_exists($targetPath);
            if ($exists && !is_dir($targetPath)) {
                return false;
            }

            if (!$exists && !$this->createDir($targetPath)) {
                return false;
            }

            $copy
                ? $this->filesystem->copy($sourcePath, $targetPath)
                : $this->filesystem->copyThenRemove($sourcePath, $targetPath);

            if (!is_dir($targetPath)) {
                return false;
            }

            return $copy || !file_exists($sourcePath);
        } catch (\Throwable) {
            return false;
        }
    }
}
