<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Util;

use Composer\Util\Filesystem as ComposerFilesystem;
use Composer\Util\Platform;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Util\Filesystem;

#[CoversClass(Filesystem::class)]
class FilesystemTest extends TestCase
{
    private string $dir = '';
    private Filesystem $sut;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = $this->createTempDir();
        $this->sut = new Filesystem(new ComposerFilesystem());
    }

    #[Test]
    public function delegatesUnknownMethodsToComposerFilesystem(): void
    {
        static::assertSame('a/c', $this->sut->normalizePath('a\\b\\..\\c'));
    }

    #[Test]
    public function failsForMethodsComposerFilesystemDoesNotHave(): void
    {
        $this->expectException(\Error::class);

        $this->sut->__call('notAMethod');
    }

    #[Test]
    public function writeContentCreatesFileAndParentDirs(): void
    {
        $target = "{$this->dir}/a/b/file.txt";

        static::assertTrue($this->sut->writeContent('content', $target));
        static::assertSame('content', file_get_contents($target));
    }

    #[Test]
    public function writeContentOverwritesExistingFile(): void
    {
        $this->createFiles($this->dir, ['file.txt' => 'old']);

        static::assertTrue($this->sut->writeContent('new', "{$this->dir}/file.txt"));
        static::assertSame('new', file_get_contents("{$this->dir}/file.txt"));
    }

    #[Test]
    public function writeContentSucceedsWhenContentIsUnchanged(): void
    {
        $this->createFiles($this->dir, ['file.txt' => 'same']);

        static::assertTrue($this->sut->writeContent('same', "{$this->dir}/file.txt"));
        static::assertSame('same', file_get_contents("{$this->dir}/file.txt"));
    }

    #[Test]
    public function writeContentDoesNotTouchFileWhenContentIsUnchanged(): void
    {
        $this->createFiles($this->dir, ['file.txt' => 'content']);
        $file = "{$this->dir}/file.txt";
        $time = time() - 100;
        touch($file, $time);

        static::assertTrue($this->sut->writeContent('content', $file));
        clearstatcache();
        static::assertSame($time, filemtime($file));
    }

    #[Test]
    public function writeContentFailsWhenTargetIsDir(): void
    {
        mkdir("{$this->dir}/target");

        static::assertFalse($this->sut->writeContent('content', "{$this->dir}/target"));
    }

    #[Test]
    public function writeContentFailsWhenParentIsFile(): void
    {
        $this->createFiles($this->dir, ['file.txt' => 'x']);

        static::assertFalse($this->sut->writeContent('content', "{$this->dir}/file.txt/a.txt"));
    }

    #[Test]
    public function createDirCreatesNestedDirs(): void
    {
        static::assertTrue($this->sut->createDir("{$this->dir}/a/b/c"));
        static::assertDirectoryExists("{$this->dir}/a/b/c");
    }

    #[Test]
    public function createDirSucceedsForExistingDir(): void
    {
        static::assertTrue($this->sut->createDir($this->dir));
    }

    #[Test]
    public function createDirFailsForExistingFile(): void
    {
        $this->createFiles($this->dir, ['file.txt' => 'x']);

        static::assertFalse($this->sut->createDir("{$this->dir}/file.txt"));
    }

    #[Test]
    public function createDirFailsInsideFile(): void
    {
        $this->createFiles($this->dir, ['file.txt' => 'x']);

        static::assertFalse($this->sut->createDir("{$this->dir}/file.txt/sub"));
    }

    #[Test]
    public function createDirGivesParentPermissionsToAllNewDirs(): void
    {
        $this->skipOnWindows();
        $parent = "{$this->dir}/parent";
        mkdir($parent);
        chmod($parent, 0777);

        $this->withUmask(0022, fn (): bool => $this->sut->createDir("{$parent}/a/b"));

        static::assertSame(0777, $this->permissions("{$parent}/a"));
        static::assertSame(0777, $this->permissions("{$parent}/a/b"));
    }

    #[Test]
    public function createDirDoesNotChangePermissionsOfExistingDir(): void
    {
        $this->skipOnWindows();
        $parent = "{$this->dir}/parent";
        mkdir("{$parent}/existing", 0777, true);
        chmod($parent, 0777);
        chmod("{$parent}/existing", 0700);

        $this->withUmask(0022, fn (): bool => $this->sut->createDir("{$parent}/existing"));

        static::assertSame(0700, $this->permissions("{$parent}/existing"));
    }

    #[Test]
    public function copyDirGivesParentPermissionsToNewDir(): void
    {
        $this->skipOnWindows();
        $this->createFiles($this->dir, ['source/a.txt' => 'a']);
        $parent = "{$this->dir}/parent";
        mkdir($parent);
        chmod($parent, 0777);

        $this->withUmask(
            0022,
            fn (): bool => $this->sut->copyDir("{$this->dir}/source", "{$parent}/target")
        );

        static::assertSame(0777, $this->permissions("{$parent}/target"));
        static::assertSame('a', file_get_contents("{$parent}/target/a.txt"));
    }

    #[Test]
    public function copyFileReplacesLinkWithoutChangingLinkedFile(): void
    {
        $this->skipIfFileLinksUnsupported();
        $this->createFiles($this->dir, ['source.txt' => 'new', 'linked.txt' => 'linked']);
        symlink("{$this->dir}/linked.txt", "{$this->dir}/t.txt");

        static::assertTrue($this->sut->copyFile("{$this->dir}/source.txt", "{$this->dir}/t.txt"));
        static::assertSame('new', file_get_contents("{$this->dir}/t.txt"));
        static::assertSame('linked', file_get_contents("{$this->dir}/linked.txt"));
    }

    #[Test]
    public function copyFileCopiesToNewDir(): void
    {
        $this->createFiles($this->dir, ['source.txt' => 'content']);

        $copied = $this->sut->copyFile("{$this->dir}/source.txt", "{$this->dir}/a/b/target.txt");

        static::assertTrue($copied);
        static::assertSame('content', file_get_contents("{$this->dir}/a/b/target.txt"));
        static::assertFileExists("{$this->dir}/source.txt");
    }

    #[Test]
    public function copyFileReplacesExistingTarget(): void
    {
        $this->createFiles($this->dir, ['source.txt' => 'new', 't.txt' => 'old']);

        static::assertTrue($this->sut->copyFile("{$this->dir}/source.txt", "{$this->dir}/t.txt"));
        static::assertSame('new', file_get_contents("{$this->dir}/t.txt"));
    }

    #[Test]
    #[DataProvider('provideInvalidFileSources')]
    public function copyAndMoveFileFailForInvalidSource(string $source): void
    {
        mkdir("{$this->dir}/source-dir");

        static::assertFalse($this->sut->copyFile("{$this->dir}/{$source}", "{$this->dir}/t"));
        static::assertFalse($this->sut->moveFile("{$this->dir}/{$source}", "{$this->dir}/t"));
        static::assertFileDoesNotExist("{$this->dir}/t");
    }

    #[Test]
    public function moveFileMovesFile(): void
    {
        $this->createFiles($this->dir, ['source.txt' => 'content']);

        $moved = $this->sut->moveFile("{$this->dir}/source.txt", "{$this->dir}/a/target.txt");

        static::assertTrue($moved);
        static::assertSame('content', file_get_contents("{$this->dir}/a/target.txt"));
        static::assertFileDoesNotExist("{$this->dir}/source.txt");
    }

    #[Test]
    public function copyDirCopiesRecursively(): void
    {
        $this->createFiles($this->dir, ['source/a.txt' => 'a', 'source/sub/b.txt' => 'b']);

        static::assertTrue($this->sut->copyDir("{$this->dir}/source", "{$this->dir}/x/target"));
        static::assertSame('a', file_get_contents("{$this->dir}/x/target/a.txt"));
        static::assertSame('b', file_get_contents("{$this->dir}/x/target/sub/b.txt"));
        static::assertFileExists("{$this->dir}/source/sub/b.txt");
    }

    #[Test]
    public function copyDirMergesIntoExistingDir(): void
    {
        $this->createFiles($this->dir, [
            'source/a.txt' => 'new',
            'target/a.txt' => 'old',
            'target/b.txt' => 'b',
        ]);

        static::assertTrue($this->sut->copyDir("{$this->dir}/source", "{$this->dir}/target"));
        static::assertSame('new', file_get_contents("{$this->dir}/target/a.txt"));
        static::assertSame('b', file_get_contents("{$this->dir}/target/b.txt"));
    }

    #[Test]
    public function moveDirMovesRecursively(): void
    {
        $this->createFiles($this->dir, ['source/a.txt' => 'a', 'source/sub/b.txt' => 'b']);

        static::assertTrue($this->sut->moveDir("{$this->dir}/source", "{$this->dir}/target"));
        static::assertSame('a', file_get_contents("{$this->dir}/target/a.txt"));
        static::assertSame('b', file_get_contents("{$this->dir}/target/sub/b.txt"));
        static::assertDirectoryDoesNotExist("{$this->dir}/source");
    }

    #[Test]
    public function copyAndMoveDirFailWhenTargetIsFile(): void
    {
        $this->createFiles($this->dir, ['source/a.txt' => 'a', 'target' => 'file']);

        static::assertFalse($this->sut->copyDir("{$this->dir}/source", "{$this->dir}/target"));
        static::assertFalse($this->sut->moveDir("{$this->dir}/source", "{$this->dir}/target"));
        static::assertFileExists("{$this->dir}/source/a.txt");
    }

    #[Test]
    #[DataProvider('provideInvalidDirSources')]
    public function copyAndMoveDirFailForInvalidSource(string $source): void
    {
        $this->createFiles($this->dir, ['file.txt' => 'x']);

        static::assertFalse($this->sut->copyDir("{$this->dir}/{$source}", "{$this->dir}/t"));
        static::assertFalse($this->sut->moveDir("{$this->dir}/{$source}", "{$this->dir}/t"));
    }

    #[Test]
    public function regularFilesAndDirsAreNotLinks(): void
    {
        $this->createFiles($this->dir, ['file.txt' => 'x']);

        static::assertFalse($this->sut->isLink("{$this->dir}/file.txt"));
        static::assertFalse($this->sut->isLink($this->dir));
        static::assertFalse($this->sut->isLink("{$this->dir}/missing"));
    }

    #[Test]
    public function symlinkFailsForMissingTarget(): void
    {
        static::assertFalse($this->sut->symlink("{$this->dir}/missing", "{$this->dir}/link"));
        static::assertFileDoesNotExist("{$this->dir}/link");
    }

    #[Test]
    public function symlinkLinksDirectories(): void
    {
        $this->skipIfDirLinksUnsupported();
        $this->createFiles($this->dir, ['target/a.txt' => 'a']);

        static::assertTrue($this->sut->symlink("{$this->dir}/target", "{$this->dir}/link"));
        static::assertTrue($this->sut->isLink("{$this->dir}/link"));
        static::assertSame('a', file_get_contents("{$this->dir}/link/a.txt"));
    }

    #[Test]
    public function symlinkLinksFiles(): void
    {
        $this->skipIfFileLinksUnsupported();
        $this->createFiles($this->dir, ['target.txt' => 'content']);

        static::assertTrue($this->sut->symlink("{$this->dir}/target.txt", "{$this->dir}/link.txt"));
        static::assertTrue($this->sut->isLink("{$this->dir}/link.txt"));
        static::assertSame('content', file_get_contents("{$this->dir}/link.txt"));
    }

    #[Test]
    public function symlinkCreatesRelativeLinksForAbsolutePaths(): void
    {
        $this->skipOnWindows();
        $this->createFiles($this->dir, ['target/a.txt' => 'a', 'links/.gitkeep' => '']);

        static::assertTrue($this->sut->symlink("{$this->dir}/target", "{$this->dir}/links/dir"));
        static::assertSame('../target', rtrim((string) readlink("{$this->dir}/links/dir"), '/'));
    }

    #[Test]
    public function symlinkSupportsRelativeLinkPath(): void
    {
        $this->skipOnWindows();
        $this->createFiles($this->dir, ['target/a.txt' => 'a']);

        $cwd = (string) getcwd();
        chdir($this->dir);
        try {
            static::assertTrue($this->sut->symlink("{$this->dir}/target", 'link'));
        } finally {
            chdir($cwd);
        }

        static::assertSame("{$this->dir}/target", readlink("{$this->dir}/link"));
    }

    #[Test]
    public function symlinkReplacesExistingFile(): void
    {
        $this->skipIfDirLinksUnsupported();
        $this->createFiles($this->dir, ['target/a.txt' => 'a', 'link' => 'regular file']);

        static::assertTrue($this->sut->symlink("{$this->dir}/target", "{$this->dir}/link"));
        static::assertSame('a', file_get_contents("{$this->dir}/link/a.txt"));
    }

    #[Test]
    public function symlinkReplacesBrokenLink(): void
    {
        $this->skipIfFileLinksUnsupported();
        $this->createFiles($this->dir, ['target.txt' => 'content']);
        $this->createBrokenLink("{$this->dir}/link.txt");

        static::assertTrue($this->sut->symlink("{$this->dir}/target.txt", "{$this->dir}/link.txt"));
        static::assertSame('content', file_get_contents("{$this->dir}/link.txt"));
    }

    #[Test]
    public function symlinkOrCopyPrefersLinks(): void
    {
        $this->skipIfFileLinksUnsupported();
        $this->createFiles($this->dir, ['source.txt' => 'file']);

        static::assertTrue($this->sut->symlinkOrCopy("{$this->dir}/source.txt", "{$this->dir}/t"));
        static::assertTrue($this->sut->isLink("{$this->dir}/t"));
    }

    #[Test]
    public function onlyAutoOperationCopiesWhenLinkingFails(): void
    {
        // A link can't replace a folder, but a copy can.
        $this->createFiles($this->dir, ['source.txt' => 'file', 'target/a.txt' => 'a']);
        $source = "{$this->dir}/source.txt";
        $target = "{$this->dir}/target";

        static::assertFalse(
            $this->sut->symlinkOrCopyOperation($source, $target, Filesystem::OP_SYMLINK)
        );
        static::assertFileExists("{$target}/a.txt");
        static::assertTrue(
            $this->sut->symlinkOrCopyOperation($source, $target, Filesystem::OP_AUTO)
        );
        static::assertSame('file', file_get_contents($target));
    }

    #[Test]
    public function symlinkOrCopyMakesSourceContentAvailableAtTarget(): void
    {
        $dir = $this->dir;
        $this->createFiles($dir, ['source.txt' => 'file', 'source-dir/a.txt' => 'dir']);

        static::assertTrue($this->sut->symlinkOrCopy("{$dir}/source.txt", "{$dir}/t.txt"));
        static::assertTrue($this->sut->symlinkOrCopy("{$dir}/source-dir", "{$dir}/t-dir"));
        static::assertSame('file', file_get_contents("{$this->dir}/t.txt"));
        static::assertSame('dir', file_get_contents("{$this->dir}/t-dir/a.txt"));
    }

    #[Test]
    public function symlinkOrCopyFailsForMissingSource(): void
    {
        static::assertFalse($this->sut->symlinkOrCopy("{$this->dir}/missing", "{$this->dir}/t"));
    }

    #[Test]
    #[DataProvider('provideNoOperations')]
    public function symlinkOrCopyDoesNothingForNoneOrUnknownOperation(string $operation): void
    {
        $this->createFiles($this->dir, ['source.txt' => 'x']);

        $done = $this->sut->symlinkOrCopyOperation(
            "{$this->dir}/source.txt",
            "{$this->dir}/target.txt",
            $operation
        );

        static::assertFalse($done);
        static::assertFileDoesNotExist("{$this->dir}/target.txt");
    }

    #[Test]
    public function symlinkOrCopyOperationCopiesFilesAndDirs(): void
    {
        $this->createFiles($this->dir, ['source.txt' => 'file', 'source-dir/a.txt' => 'dir']);

        $fileCopied = $this->sut->symlinkOrCopyOperation(
            "{$this->dir}/source.txt",
            "{$this->dir}/t.txt",
            Filesystem::OP_COPY
        );
        $dirCopied = $this->sut->symlinkOrCopyOperation(
            "{$this->dir}/source-dir",
            "{$this->dir}/t-dir",
            Filesystem::OP_COPY
        );

        static::assertTrue($fileCopied);
        static::assertTrue($dirCopied);
        static::assertFalse($this->sut->isLink("{$this->dir}/t.txt"));
        static::assertFalse($this->sut->isLink("{$this->dir}/t-dir"));
        static::assertSame('file', file_get_contents("{$this->dir}/t.txt"));
        static::assertSame('dir', file_get_contents("{$this->dir}/t-dir/a.txt"));
    }

    #[Test]
    public function symlinkOrCopyOperationLinksDirs(): void
    {
        $this->skipIfDirLinksUnsupported();
        $this->createFiles($this->dir, ['source/a.txt' => 'a']);

        $done = $this->sut->symlinkOrCopyOperation(
            "{$this->dir}/source",
            "{$this->dir}/link",
            Filesystem::OP_SYMLINK
        );

        static::assertTrue($done);
        static::assertTrue($this->sut->isLink("{$this->dir}/link"));
    }

    #[Test]
    public function removeRealDirRemovesDirs(): void
    {
        $this->createFiles($this->dir, ['target/sub/a.txt' => 'a']);

        static::assertTrue($this->sut->removeRealDir("{$this->dir}/target"));
        static::assertDirectoryDoesNotExist("{$this->dir}/target");
    }

    #[Test]
    public function removeRealDirSucceedsForMissingDir(): void
    {
        static::assertTrue($this->sut->removeRealDir("{$this->dir}/missing"));
    }

    #[Test]
    public function removeRealDirFailsForFile(): void
    {
        $this->createFiles($this->dir, ['file.txt' => 'x']);

        static::assertFalse($this->sut->removeRealDir("{$this->dir}/file.txt"));
        static::assertFileExists("{$this->dir}/file.txt");
    }

    #[Test]
    public function removeRealDirDoesNotRemoveLinks(): void
    {
        $this->skipIfDirLinksUnsupported();
        $this->createFiles($this->dir, ['target/a.txt' => 'a']);
        $this->sut->symlink("{$this->dir}/target", "{$this->dir}/link");

        static::assertFalse($this->sut->removeRealDir("{$this->dir}/link"));
        static::assertFileExists("{$this->dir}/link/a.txt");
    }

    #[Test]
    public function unlinkOrRemoveRemovesFilesAndDirs(): void
    {
        $this->createFiles($this->dir, ['file.txt' => 'x', 'target/sub/a.txt' => 'a']);

        static::assertTrue($this->sut->unlinkOrRemove("{$this->dir}/file.txt"));
        static::assertTrue($this->sut->unlinkOrRemove("{$this->dir}/target"));
        static::assertTrue($this->sut->unlinkOrRemove("{$this->dir}/missing"));
        static::assertFileDoesNotExist("{$this->dir}/file.txt");
        static::assertDirectoryDoesNotExist("{$this->dir}/target");
    }

    #[Test]
    public function symlinkReplacesExistingDirLink(): void
    {
        $this->skipIfDirLinksUnsupported();
        $this->createFiles($this->dir, ['one/a.txt' => 'one', 'two/a.txt' => 'two']);
        $this->sut->symlink("{$this->dir}/one", "{$this->dir}/link");

        static::assertTrue($this->sut->symlink("{$this->dir}/two", "{$this->dir}/link"));
        static::assertSame('two', file_get_contents("{$this->dir}/link/a.txt"));
        static::assertFileExists("{$this->dir}/one/a.txt");
    }

    #[Test]
    public function unlinkOrRemoveRemovesDirLinksOnly(): void
    {
        $this->skipIfDirLinksUnsupported();
        $this->createFiles($this->dir, ['target/a.txt' => 'a']);
        $this->sut->symlink("{$this->dir}/target", "{$this->dir}/link");

        static::assertTrue($this->sut->unlinkOrRemove("{$this->dir}/link"));
        static::assertFalse($this->sut->isLink("{$this->dir}/link"));
        static::assertFileDoesNotExist("{$this->dir}/link");
        static::assertFileExists("{$this->dir}/target/a.txt");
    }

    #[Test]
    public function unlinkOrRemoveRemovesBrokenLinks(): void
    {
        $this->skipIfFileLinksUnsupported();
        $link = "{$this->dir}/link.txt";
        $this->createBrokenLink($link);

        static::assertTrue($this->sut->unlinkOrRemove($link));
        static::assertFalse(is_link($link));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidFileSources(): iterable
    {
        yield 'missing' => ['missing.txt'];
        yield 'directory' => ['source-dir'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidDirSources(): iterable
    {
        yield 'missing' => ['missing'];
        yield 'file' => ['file.txt'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideNoOperations(): iterable
    {
        yield 'none' => [Filesystem::OP_NONE];
        yield 'unknown' => ['move'];
    }

    /**
     * @param string $link
     * @return void
     */
    private function createBrokenLink(string $link): void
    {
        $target = "{$this->dir}/removed.txt";
        file_put_contents($target, 'x');
        symlink($target, $link);
        unlink($target);
        clearstatcache();
    }

    /**
     * @param int $umask
     * @param callable(): bool $callback
     * @return void
     */
    private function withUmask(int $umask, callable $callback): void
    {
        $current = umask($umask);
        try {
            static::assertTrue($callback());
        } finally {
            umask($current);
        }
    }

    /**
     * @param string $path
     * @return int
     */
    private function permissions(string $path): int
    {
        clearstatcache();

        return ((int) fileperms($path)) & 0777;
    }

    /**
     * @return void
     */
    private function skipOnWindows(): void
    {
        if (Platform::isWindows()) {
            static::markTestSkipped('Not applicable on Windows.');
        }
    }

    /**
     * @return void
     */
    private function skipIfDirLinksUnsupported(): void
    {
        // On Windows, directories are linked via junctions, which need no privileges.
        if (!Platform::isWindows() && !$this->canCreateSymlink(true)) {
            static::markTestSkipped('Directory symlinks are not supported on this platform.');
        }
    }

    /**
     * @return void
     */
    private function skipIfFileLinksUnsupported(): void
    {
        if (!$this->canCreateSymlink(false)) {
            static::markTestSkipped('File symlinks are not supported on this platform.');
        }
    }

    /**
     * @param bool $forDir
     * @return bool
     */
    private function canCreateSymlink(bool $forDir): bool
    {
        $probeDir = $this->createTempDir();
        $target = "{$probeDir}/target";
        $forDir ? mkdir($target) : file_put_contents($target, 'x');

        return @symlink($target, "{$probeDir}/link") && is_link("{$probeDir}/link");
    }
}
