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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Step\OptionalStep;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\OverwriteHelper;

#[CoversClass(OverwriteHelper::class)]
class OverwriteHelperTest extends TestCase
{
    private string $root = '';

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->root = $this->createTempDir();
        $this->createFiles($this->root, [
            'index.php' => '<?php',
            'public/wp-config.php' => '<?php',
            'public/wp-content/mu-plugins/a.php' => '<?php',
            'public/.htaccess' => '#',
        ]);
    }

    #[Test]
    #[DataProvider('provideAllSettings')]
    public function missingFileIsAlwaysOverwritten(mixed $setting): void
    {
        $helper = $this->factoryHelper($setting);

        static::assertTrue($helper->shouldOverwrite("{$this->root}/missing.php"));
    }

    #[Test]
    #[DataProvider('provideAllSettings')]
    public function directoryIsNeverOverwritten(mixed $setting): void
    {
        $helper = $this->factoryHelper($setting);

        static::assertFalse($helper->shouldOverwrite("{$this->root}/public"));
    }

    #[Test]
    #[DataProvider('provideBoolSettings')]
    public function boolSettingDecidesForExistingFile(mixed $setting, bool $expected): void
    {
        $helper = $this->factoryHelper($setting);

        static::assertSame($expected, $helper->shouldOverwrite("{$this->root}/index.php"));
    }

    #[Test]
    #[DataProvider('provideAnswers')]
    public function askSettingAsksUser(string $answer, bool $expected): void
    {
        $io = new TestIo(interactive: true, answers: [$answer]);
        $helper = $this->factoryHelper(OptionalStep::ASK, $io);

        static::assertSame($expected, $helper->shouldOverwrite("{$this->root}/index.php"));
        static::assertCount(1, $io->questions());
        static::assertMatchesRegularExpression('/index\.php/', $io->questions()[0]);
    }

    #[Test]
    #[DataProvider('providePatterns')]
    public function patternsProtectMatchingFiles(array $patterns, string $file, bool $expected): void
    {
        /** @var list<string> $patterns */
        $helper = $this->factoryHelper($patterns);

        static::assertSame($expected, $helper->shouldOverwrite("{$this->root}/{$file}"));
    }

    #[Test]
    public function patternsProtectFilesOutsideRoot(): void
    {
        $outside = $this->createTempDir();
        $this->createFiles($outside, ['index.php' => '<?php']);

        $helper = $this->factoryHelper(['*']);

        static::assertFalse($helper->shouldOverwrite("{$outside}/index.php"));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideAllSettings(): iterable
    {
        yield 'none' => [null];
        yield 'true' => [true];
        yield 'false' => [false];
        yield 'ask' => [OptionalStep::ASK];
        yield 'patterns' => [['*']];
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function provideBoolSettings(): iterable
    {
        yield 'not set' => [null, true];
        yield 'false' => [false, true];
        yield 'true' => [true, false];
        yield 'string true' => ['yes', false];
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideAnswers(): iterable
    {
        yield 'yes' => ['y', true];
        yield 'no' => ['n', false];
    }

    /**
     * @return iterable<string, array{list<string>, string, bool}>
     */
    public static function providePatterns(): iterable
    {
        yield 'exact path' => [['public/wp-config.php'], 'public/wp-config.php', false];
        yield 'wildcard in dir' => [['public/*.php'], 'public/wp-config.php', false];
        yield 'wildcard dir' => [['*/wp-config.php'], 'public/wp-config.php', false];
        yield 'star matches slashes' => [['public/*'], 'public/wp-content/mu-plugins/a.php', false];
        yield 'leading dot slash' => [['./public/*.php'], 'public/wp-config.php', false];
        yield 'dot file' => [['public/.htaccess'], 'public/.htaccess', false];
        yield 'any of many' => [['foo/*', 'index.php'], 'index.php', false];
        yield 'not matching extension' => [['public/*.txt'], 'public/wp-config.php', true];
        yield 'basename only' => [['wp-config.php'], 'public/wp-config.php', true];
        yield 'root file vs nested pattern' => [['*/*.php'], 'index.php', true];
    }

    /**
     * @param mixed $setting
     * @param TestIo|null $io
     * @return OverwriteHelper
     */
    private function factoryHelper(mixed $setting, ?TestIo $io = null): OverwriteHelper
    {
        $paths = $this->factoryPaths($this->root);
        $config = $this->factoryConfig([Config::PREVENT_OVERWRITE => $setting], $paths);

        return new OverwriteHelper(
            $config,
            new Io($io ?? new TestIo()),
            $this->root,
            new ComposerFilesystem()
        );
    }
}
