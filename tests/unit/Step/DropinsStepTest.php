<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Step;

use Composer\Package\PackageInterface;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Step\DropinsStep;
use WeCodeMore\WpStarter\Step\OptionalStep;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\Filesystem;
use WeCodeMore\WpStarter\Util\PackageFinder;
use WeCodeMore\WpStarter\Util\Paths;
use WeCodeMore\WpStarter\Util\UrlDownloader;

#[CoversClass(DropinsStep::class)]
class DropinsStepTest extends TestCase
{
    private string $root;
    private Paths $paths;
    private Config $config;
    private PackageFinder&MockInterface $packageFinder;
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
                'src/my-db.php' => 'db',
                'src/my-cache.php' => 'cache',
            ]
        );
        $this->paths = $this->factoryPaths($this->root);
        $this->packageFinder = \Mockery::mock(PackageFinder::class);
        $this->downloader = \Mockery::mock(UrlDownloader::class);
        $this->packageFinder->allows('findByType')->andReturn([])->byDefault();
    }

    #[Test]
    public function notAllowedWithoutDropins(): void
    {
        $step = $this->factoryStep();

        static::assertFalse($step->allowed($this->config, $this->paths));
        static::assertMatchesRegularExpression('/no dropins/i', $step->conditionsNotMet());
    }

    #[Test]
    public function allowedWithConfiguredDropins(): void
    {
        $dropins = ['db.php' => "{$this->root}/src/my-db.php"];
        $step = $this->factoryStep([Config::DROPINS => $dropins]);

        static::assertTrue($step->allowed($this->config, $this->paths));
    }

    #[Test]
    public function allowedWithDropinPackages(): void
    {
        $package = \Mockery::mock(PackageInterface::class);
        $this->packageFinder->allows('findByType')->with('wordpress-dropin')->andReturn([$package]);
        $step = $this->factoryStep();

        static::assertTrue($step->allowed($this->config, $this->paths));
    }

    #[Test]
    public function publishesConfiguredDropins(): void
    {
        $step = $this->factoryStep(
            [
                Config::DROPINS => [
                    'db.php' => "{$this->root}/src/my-db.php",
                    'object-cache.php' => "{$this->root}/src/my-cache.php",
                ],
                Config::DROPINS_OPERATION => Filesystem::OP_COPY,
            ]
        );

        static::assertSame(Step::SUCCESS, $step->run($this->config, $this->paths));
        static::assertSame('db', file_get_contents($this->paths->wpContent('db.php')));
        static::assertSame('cache', file_get_contents($this->paths->wpContent('object-cache.php')));
        static::assertMatchesRegularExpression('/db\.php.+object-cache\.php/s', $step->success());
        static::assertSame('', $step->error());
    }

    #[Test]
    public function partialSuccessWhenSomeDropinsFail(): void
    {
        $this->downloader->expects('save')->andReturn(false);
        $this->downloader->allows('error')->andReturn('Connection refused');
        $step = $this->factoryStep(
            [
                Config::DROPINS => [
                    'db.php' => "{$this->root}/src/my-db.php",
                    'object-cache.php' => 'https://example.com/object-cache.php',
                ],
            ]
        );

        $result = $step->run($this->config, $this->paths);

        static::assertSame(Step::SUCCESS | Step::ERROR, $result);
        static::assertFileExists($this->paths->wpContent('db.php'));
        static::assertMatchesRegularExpression('/db\.php/', $step->success());
        static::assertMatchesRegularExpression('/object-cache\.php.+refused/i', $step->error());
    }

    #[Test]
    public function invalidDropinSourceIsAnError(): void
    {
        $step = $this->factoryStep([Config::DROPINS => ['db.php' => "{$this->root}/src"]]);

        static::assertSame(Step::ERROR, $step->run($this->config, $this->paths));
        static::assertFileDoesNotExist($this->paths->wpContent('db.php'));
        static::assertMatchesRegularExpression('/not a valid/i', $step->error());
    }

    #[Test]
    public function noneOperationPublishesNothing(): void
    {
        $step = $this->factoryStep(
            [
                Config::DROPINS => ['db.php' => "{$this->root}/src/my-db.php"],
                Config::DROPINS_OPERATION => Filesystem::OP_NONE,
            ]
        );

        static::assertSame(Step::NONE, $step->run($this->config, $this->paths));
        static::assertFileDoesNotExist($this->paths->wpContent('db.php'));
    }

    #[Test]
    #[DataProvider('provideAskAnswers')]
    public function askOperationUsesAnswer(string $answer, int $expectedResult): void
    {
        $step = $this->factoryStep(
            [
                Config::DROPINS => ['db.php' => "{$this->root}/src/my-db.php"],
                Config::DROPINS_OPERATION => OptionalStep::ASK,
            ],
            new TestIo(interactive: true, answers: [$answer])
        );

        static::assertSame($expectedResult, $step->run($this->config, $this->paths));
        static::assertSame(
            $expectedResult === Step::SUCCESS,
            file_exists($this->paths->wpContent('db.php'))
        );
    }

    #[Test]
    public function publishesOnlyKnownDropinsFromPackages(): void
    {
        $packageDir = "{$this->root}/vendor/acme/dropins";
        $this->createFiles(
            $packageDir,
            [
                'object-cache.php' => 'cache from package',
                'not-a-dropin.php' => 'nope',
                'README.md' => 'readme',
            ]
        );
        $package = \Mockery::mock(PackageInterface::class);
        $this->packageFinder->allows('findByType')->with('wordpress-dropin')->andReturn([$package]);
        $this->packageFinder->allows('findPathOf')->with($package)->andReturn($packageDir);
        $step = $this->factoryStep([Config::DROPINS_OPERATION => Filesystem::OP_COPY]);

        static::assertSame(Step::SUCCESS, $step->run($this->config, $this->paths));
        static::assertSame(
            'cache from package',
            file_get_contents($this->paths->wpContent('object-cache.php'))
        );
        static::assertFileDoesNotExist($this->paths->wpContent('not-a-dropin.php'));
        static::assertFileDoesNotExist($this->paths->wpContent('README.md'));
        static::assertFileExists("{$packageDir}/object-cache.php");
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function provideAskAnswers(): iterable
    {
        yield 'copy' => ['c', Step::SUCCESS];
        yield 'nothing' => ['n', Step::NONE];
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function factoryStep(array $settings = [], ?TestIo $io = null): DropinsStep
    {
        $this->config = $this->factoryConfig($settings, $this->paths);
        $locator = $this->factoryLocator(
            $io ?? new TestIo(),
            $this->config,
            $this->paths,
            $this->packageFinder,
            $this->downloader
        );

        return new DropinsStep($locator);
    }
}
