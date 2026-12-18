<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Step;

use Composer\Util\Filesystem as ComposerFilesystem;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Step\DropinStep;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\Filesystem;
use WeCodeMore\WpStarter\Util\OverwriteHelper;
use WeCodeMore\WpStarter\Util\Paths;
use WeCodeMore\WpStarter\Util\UrlDownloader;

#[CoversClass(DropinStep::class)]
class DropinStepTest extends TestCase
{
    private const URL = 'https://example.com/dropins/db.php';

    private string $root;
    private Paths $paths;
    private Config $config;
    private TestIo $io;
    private UrlDownloader&MockInterface $downloader;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->root = $this->createTempDir();
        $this->createFiles(
            $this->root,
            [
                'public/wp-content/.gitkeep' => '',
                'src/my-db.php' => '<?php // my db',
            ]
        );
        $this->paths = $this->factoryPaths($this->root);
        $this->io = new TestIo();
        $this->downloader = \Mockery::mock(UrlDownloader::class);
    }

    #[Test]
    #[DataProvider('provideNames')]
    public function nameAndTargetPathUseDropinBasename(
        string $name,
        string $expectedName,
        string $expectedFile
    ): void {

        $step = $this->factoryStep($name, self::URL);

        static::assertSame($expectedName, $step->name());
        static::assertSame($this->paths->wpContent($expectedFile), $step->targetPath($this->paths));
    }

    #[Test]
    public function allowedForUrl(): void
    {
        static::assertTrue($this->factoryStep('db.php', self::URL)->allowed(...$this->args()));
    }

    #[Test]
    public function allowedForExistingFile(): void
    {
        $step = $this->factoryStep('db.php', "{$this->root}/src/my-db.php");

        static::assertTrue($step->allowed(...$this->args()));
    }

    #[Test]
    #[DataProvider('provideInvalidSources')]
    public function notAllowedForInvalidSource(string $relativeSource): void
    {
        $step = $this->factoryStep('db.php', "{$this->root}/{$relativeSource}");

        static::assertFalse($step->allowed(...$this->args()));
        static::assertMatchesRegularExpression('/not a valid/i', $step->error());
    }

    #[Test]
    public function runReturnsNoneIfNotAllowedFirst(): void
    {
        $step = $this->factoryStep('db.php', "{$this->root}/src/my-db.php");

        static::assertSame(Step::NONE, $step->run(...$this->args()));
        static::assertFileDoesNotExist($this->paths->wpContent('db.php'));
    }

    #[Test]
    #[DataProvider('provideCopyOperations')]
    public function publishesLocalFile(string $operation): void
    {
        $step = $this->factoryStep('db.php', "{$this->root}/src/my-db.php", $operation);
        $target = $this->paths->wpContent('db.php');

        static::assertTrue($step->allowed(...$this->args()));
        static::assertSame(Step::SUCCESS, $step->run(...$this->args()));
        static::assertSame('<?php // my db', file_get_contents($target));
        static::assertMatchesRegularExpression('/db\.php/', $step->success());
    }

    #[Test]
    public function copyOperationCreatesRegularFile(): void
    {
        $step = $this->factoryStep('db.php', "{$this->root}/src/my-db.php", Filesystem::OP_COPY);
        $step->allowed(...$this->args());
        $step->run(...$this->args());

        static::assertFalse(is_link($this->paths->wpContent('db.php')));
    }

    #[Test]
    public function failedPublishingIsAnError(): void
    {
        $step = $this->factoryStep('db.php', "{$this->root}/src/my-db.php", Filesystem::OP_NONE);

        $step->allowed(...$this->args());

        static::assertSame(Step::ERROR, $step->run(...$this->args()));
        static::assertMatchesRegularExpression('/my-db\.php.+db\.php/', $step->error());
    }

    #[Test]
    public function downloadsUrl(): void
    {
        $target = $this->paths->wpContent('db.php');
        $this->downloader->expects('save')->with(self::URL, $target)->andReturn(true);
        $step = $this->factoryStep('db.php', self::URL);

        $step->allowed(...$this->args());

        static::assertSame(Step::SUCCESS, $step->run(...$this->args()));
        static::assertMatchesRegularExpression('/db\.php.+downloaded/i', $step->success());
    }

    #[Test]
    public function failedDownloadIsAnError(): void
    {
        $this->downloader->expects('save')->andReturn(false);
        $this->downloader->allows('error')->andReturn('Connection refused');
        $step = $this->factoryStep('db.php', self::URL);

        $step->allowed(...$this->args());

        static::assertSame(Step::ERROR, $step->run(...$this->args()));
        static::assertMatchesRegularExpression('/db\.php.+connection refused/i', $step->error());
    }

    #[Test]
    public function messagesDoNotPileUpWhenRunningAgain(): void
    {
        $this->downloader->expects('save')->times(4)->andReturn(true, true, false, false);
        $this->downloader->allows('error')->andReturn('Connection refused');
        $step = $this->factoryStep('db.php', self::URL);
        $step->allowed(...$this->args());

        $step->run(...$this->args());
        $success = $step->success();
        $step->run(...$this->args());
        static::assertSame($success, $step->success());

        $step->run(...$this->args());
        $error = $step->error();
        $step->run(...$this->args());
        static::assertSame($error, $step->error());
    }

    #[Test]
    public function existingTargetIsPreservedWhenOverwriteIsPrevented(): void
    {
        $this->createFiles($this->root, ['public/wp-content/db.php' => 'original']);
        $this->downloader->shouldNotReceive('save');
        $step = $this->factoryStep(
            'db.php',
            self::URL,
            Filesystem::OP_AUTO,
            [Config::PREVENT_OVERWRITE => true]
        );

        $step->allowed(...$this->args());

        static::assertSame(Step::NONE, $step->run(...$this->args()));
        static::assertSame('original', file_get_contents($this->paths->wpContent('db.php')));
        static::assertTrue($this->io->hasOutputThatMatches('/db\.php.+skipped/'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideNames(): iterable
    {
        yield 'file name' => ['object-cache.php', 'dropin-object-cache', 'object-cache.php'];
        yield 'path' => ['some/dir/db.php', 'dropin-db', 'db.php'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidSources(): iterable
    {
        yield 'missing file' => ['src/missing.php'];
        yield 'directory' => ['src'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideCopyOperations(): iterable
    {
        yield 'copy' => [Filesystem::OP_COPY];
        yield 'auto' => [Filesystem::OP_AUTO];
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function factoryStep(
        string $name,
        string $url,
        string $operation = Filesystem::OP_AUTO,
        array $settings = []
    ): DropinStep {

        $this->config = $this->factoryConfig($settings, $this->paths);
        $io = new Io($this->io);
        $composerFilesystem = new ComposerFilesystem();

        return new DropinStep(
            $name,
            $url,
            $operation,
            $io,
            $this->downloader,
            new OverwriteHelper($this->config, $io, $this->root, $composerFilesystem),
            new Filesystem($composerFilesystem)
        );
    }

    /**
     * @return array{Config, Paths}
     */
    private function args(): array
    {
        return [$this->config, $this->paths];
    }
}
