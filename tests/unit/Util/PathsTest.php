<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Util;

use Composer\Config as ComposerConfig;
use Composer\Util\Filesystem as ComposerFilesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Util\Paths;

#[CoversClass(Paths::class)]
class PathsTest extends TestCase
{
    #[Test]
    public function resolvesAllPathsFromRootAndExtra(): void
    {
        $paths = $this->factoryPaths();
        $root = static::fixturesPath('paths-root');

        static::assertSame($root, $paths->root());
        static::assertSame("{$root}/vendor", $paths->vendor());
        static::assertSame("{$root}/vendor/bin", $paths->bin());
        static::assertSame("{$root}/public/wp", $paths->wp());
        static::assertSame("{$root}/public", $paths->wpParent());
        static::assertSame("{$root}/public/wp-content", $paths->wpContent());
        static::assertSame(static::packagePath(), $paths->wpStarter());
    }

    #[Test]
    public function usesWordPressDefaultsWhenExtraIsEmpty(): void
    {
        $root = $this->createTempDir();
        $paths = $this->factoryPaths($root, []);

        static::assertSame("{$root}/wordpress", $paths->wp());
        static::assertSame($root, $paths->wpParent());
        static::assertSame("{$root}/wp-content", $paths->wpContent());
    }

    #[Test]
    public function wpParentIsRootWhenWordPressIsInRoot(): void
    {
        $root = $this->createTempDir();
        $paths = $this->factoryPaths($root, ['wordpress-install-dir' => '.']);

        static::assertSame($root, $paths->wp());
        static::assertSame($root, $paths->wpParent());
    }

    #[Test]
    public function vendorAndBinComeFromComposerConfig(): void
    {
        $root = $this->createTempDir();
        $config = new ComposerConfig(false, $root);
        $config->merge(['config' => ['vendor-dir' => 'libs']]);

        $paths = Paths::withRoot($root, $config, [], new ComposerFilesystem());

        static::assertSame("{$root}/libs", $paths->vendor());
        static::assertSame("{$root}/libs/bin", $paths->bin());
    }

    #[Test]
    public function rootDefaultsToCurrentWorkingDirectory(): void
    {
        $root = $this->createTempDir();
        $cwd = (string) getcwd();
        chdir($root);
        try {
            $paths = new Paths(new ComposerConfig(false, $root), [], new ComposerFilesystem());
            $resolvedRoot = $paths->root();
        } finally {
            chdir($cwd);
        }

        static::assertSame($root, $resolvedRoot);
    }

    #[Test]
    #[DataProvider('provideToPaths')]
    public function appendsGivenPathToBase(string $to, string $expected): void
    {
        $root = static::fixturesPath('paths-root');

        static::assertSame("{$root}/public/wp{$expected}", $this->factoryPaths()->wp($to));
    }

    #[Test]
    public function allNamedMethodsMatchAbsolute(): void
    {
        $paths = $this->factoryPaths();

        static::assertSame($paths->absolute(Paths::ROOT, 'x'), $paths->root('x'));
        static::assertSame($paths->absolute(Paths::VENDOR, 'x'), $paths->vendor('x'));
        static::assertSame($paths->absolute(Paths::BIN, 'x'), $paths->bin('x'));
        static::assertSame($paths->absolute(Paths::WP, 'x'), $paths->wp('x'));
        static::assertSame($paths->absolute(Paths::WP_PARENT, 'x'), $paths->wpParent('x'));
        static::assertSame($paths->absolute(Paths::WP_CONTENT, 'x'), $paths->wpContent('x'));
        static::assertSame($paths->absolute(Paths::WP_STARTER, 'x'), $paths->wpStarter('x'));
    }

    #[Test]
    #[DataProvider('provideRelativePaths')]
    public function relativeToRootReturnsPathRelativeToRoot(
        string $name,
        string $to,
        string $expected
    ): void {

        static::assertSame($expected, $this->factoryPaths()->relativeToRoot($name, $to));
    }

    #[Test]
    public function absoluteFailsForUnknownName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->factoryPaths()->absolute('unknown');
    }

    #[Test]
    public function relativeToRootFailsForUnknownName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->factoryPaths()->relativeToRoot('unknown');
    }

    #[Test]
    public function withRootFailsForMissingRoot(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->factoryPaths($this->createTempDir() . '/missing');
    }

    #[Test]
    #[DataProvider('provideUnsupportedLayouts')]
    public function failsForUnsupportedLayouts(array $extra, string $messageRegex): void
    {
        $root = $this->createTempDir() . '/project';
        mkdir($root);

        $this->expectExceptionMessageMatches($messageRegex);
        /** @var array<string, string> $extra */
        $this->factoryPaths($root, $extra);
    }

    #[Test]
    #[DataProvider('provideIsPathIn')]
    public function isPathInRequiresWholePathSegments(string $path, string $parent, bool $in): void
    {
        static::assertSame($in, Paths::isPathIn($path, $parent));
    }

    #[Test]
    public function templateFallsBackToPackageTemplates(): void
    {
        $paths = $this->factoryPaths();

        $expected = static::packagePath() . '/templates/foo.php';

        static::assertSame($expected, $paths->template('foo.php'));
    }

    #[Test]
    public function templateLooksInCustomDirsInOrder(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, ['one/a.php' => 'a1', 'two/a.php' => 'a2', 'two/b.php' => 'b2']);

        $paths = $this->factoryPaths();
        static::assertTrue($paths->useCustomTemplatesDir("{$dir}/one"));
        static::assertTrue($paths->useCustomTemplatesDir("{$dir}/two/"));

        static::assertSame("{$dir}/one/a.php", $paths->template('a.php'));
        static::assertSame("{$dir}/two/b.php", $paths->template('b.php'));
        static::assertSame(static::packagePath() . '/templates/c.php', $paths->template('c.php'));
    }

    #[Test]
    public function useCustomTemplatesDirIgnoresMissingDir(): void
    {
        $dir = $this->createTempDir();
        $paths = $this->factoryPaths();

        static::assertFalse($paths->useCustomTemplatesDir("{$dir}/missing"));
        static::assertSame(static::packagePath() . '/templates/a.php', $paths->template('a.php'));
    }

    #[Test]
    public function readsPaths(): void
    {
        $paths = $this->factoryPaths();

        static::assertTrue($paths->has(Paths::WP_CONTENT));
        static::assertFalse($paths->has('unknown'));
        static::assertSame($paths->wpContent(), $paths->get(Paths::WP_CONTENT));
    }

    #[Test]
    public function getFailsForUnknownName(): void
    {
        $paths = $this->factoryPaths();

        $this->expectException(\OutOfRangeException::class);

        $paths->get('unknown');
    }

    #[Test]
    public function setAddsNewPaths(): void
    {
        $paths = $this->factoryPaths();
        $paths->set('custom', '/some/path');

        static::assertSame('/some/path', $paths->get('custom'));
        static::assertSame('/some/path/x', $paths->absolute('custom', 'x'));
    }

    #[Test]
    public function setFailsForExistingName(): void
    {
        $paths = $this->factoryPaths();

        $this->expectException(\BadMethodCallException::class);

        $paths->set(Paths::ROOT, '/some/path');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideToPaths(): iterable
    {
        yield 'empty' => ['', ''];
        yield 'relative file' => ['foo.php', '/foo.php'];
        yield 'leading slash' => ['/foo.php', '/foo.php'];
        yield 'trailing slash kept' => ['foo/', '/foo/'];
        yield 'only slash' => ['/', '/'];
        yield 'backslashes' => ['foo\\bar.php', '/foo/bar.php'];
        yield 'dot segments' => ['./foo/../bar.php', '/bar.php'];
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideRelativePaths(): iterable
    {
        yield 'wp parent' => [Paths::WP_PARENT, '', 'public'];
        yield 'wp' => [Paths::WP, '', 'public/wp'];
        yield 'content with file' => [Paths::WP_CONTENT, '/a.jpg', 'public/wp-content/a.jpg'];
        yield 'vendor' => [Paths::VENDOR, 'autoload.php', 'vendor/autoload.php'];
        yield 'root' => [Paths::ROOT, 'foo\\bar', 'foo/bar'];
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function provideUnsupportedLayouts(): iterable
    {
        yield 'wp outside root' => [
            ['wordpress-install-dir' => '../wp'],
            '/install dir.+outside root/i',
        ];
        yield 'content outside root' => [
            ['wordpress-install-dir' => 'wp', 'wordpress-content-dir' => '../content'],
            '/content dir.+outside root/i',
        ];
        yield 'content is root' => [
            ['wordpress-install-dir' => 'wp', 'wordpress-content-dir' => '.'],
            '/content dir.+root dir/i',
        ];
        yield 'content not sharing parent with wp' => [
            ['wordpress-install-dir' => 'public/wp', 'wordpress-content-dir' => 'content'],
            '/content.+parent/i',
        ];
        yield 'wp in sibling dir sharing root prefix' => [
            ['wordpress-install-dir' => '../project-wp'],
            '/install dir.+outside root/i',
        ];
        yield 'content in sibling dir sharing root prefix' => [
            ['wordpress-install-dir' => 'wp', 'wordpress-content-dir' => '../project-content'],
            '/content dir.+outside root/i',
        ];
        yield 'content in dir sharing wp parent prefix' => [
            ['wordpress-install-dir' => 'public/wp', 'wordpress-content-dir' => 'public-content'],
            '/content.+parent/i',
        ];
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function provideIsPathIn(): iterable
    {
        yield 'same' => ['/a/public', '/a/public', true];
        yield 'same, trailing slash' => ['/a/public/', '/a/public', true];
        yield 'child' => ['/a/public/wp', '/a/public', true];
        yield 'child of parent with trailing slash' => ['/a/public/wp', '/a/public/', true];
        yield 'windows child' => ['C:/a/public/wp', 'C:/a/public', true];
        yield 'sibling with same prefix' => ['/a/public-content', '/a/public', false];
        yield 'parent' => ['/a', '/a/public', false];
    }
}
