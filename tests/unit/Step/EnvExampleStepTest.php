<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Step;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Step\EnvExampleStep;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\FileContentBuilder;
use WeCodeMore\WpStarter\Util\Paths;
use WeCodeMore\WpStarter\Util\Salter;
use WeCodeMore\WpStarter\Util\UrlDownloader;

#[CoversClass(EnvExampleStep::class)]
class EnvExampleStepTest extends TestCase
{
    #[Test]
    #[DataProvider('provideExistingEnvFiles')]
    public function notAllowedWhenEnvFileExists(array $settings, string $envFile): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, [$envFile => 'FOO=bar']);
        /** @var array<string, string> $settings */
        [$step, $config, $paths] = $this->factoryStep($dir, $settings);

        static::assertFalse($step->allowed($config, $paths));
        static::assertMatchesRegularExpression('~already exists~i', $step->conditionsNotMet());
    }

    #[Test]
    public function allowedWhenEnvFileExistsElsewhere(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, ['.env' => 'FOO=bar']);
        [$step, $config, $paths] = $this->factoryStep($dir, [Config::ENV_DIR => 'env']);

        static::assertTrue($step->allowed($config, $paths));
        static::assertSame('', $step->conditionsNotMet());
    }

    #[Test]
    public function notAllowedWhenDisabled(): void
    {
        $dir = $this->createTempDir();
        [$step, $config, $paths] = $this->factoryStep($dir, [Config::ENV_EXAMPLE => false]);

        static::assertFalse($step->allowed($config, $paths));
        static::assertMatchesRegularExpression(
            '~disabled.+?env-example~i',
            $step->conditionsNotMet()
        );
    }

    #[Test]
    #[DataProvider('provideTargetPaths')]
    public function runWritesDefaultTemplateWithSaltsToEnvDir(array $settings, string $target): void
    {
        $dir = $this->createTempDir();
        $salter = new Salter();
        /** @var array<string, string> $settings */
        [$step, $config, $paths] = $this->factoryStep($dir, $settings, salter: $salter);

        $result = $step->run($config, $paths);

        static::assertSame(Step::SUCCESS, $result);
        static::assertSame("{$dir}/{$target}", $step->targetPath($paths));
        $this->assertDefaultTemplateWithSalts("{$dir}/{$target}", $paths, $salter);
    }

    #[Test]
    public function runCopiesCustomFileGivenAsPathRelativeToRoot(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, ['config/my.env.example' => 'MY_VAR=example']);
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::ENV_EXAMPLE => 'config/my.env.example']
        );

        $result = $step->run($config, $paths);

        static::assertSame(Step::SUCCESS, $result);
        static::assertStringEqualsFile("{$dir}/.env.example", 'MY_VAR=example');
    }

    #[Test]
    public function runDownloadsFileGivenAsUrl(): void
    {
        $dir = $this->createTempDir();
        $url = 'https://example.com/env.example';
        $downloader = \Mockery::mock(UrlDownloader::class);
        $downloader->expects('fetch')->with($url)->andReturn('MY_VAR=example');
        $downloader->allows('error')->andReturn('');
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::ENV_EXAMPLE => $url],
            $downloader
        );

        static::assertSame(Step::SUCCESS, $step->run($config, $paths));
        static::assertStringEqualsFile("{$dir}/.env.example", 'MY_VAR=example');
    }

    #[Test]
    public function runFailsWhenDownloadFails(): void
    {
        $dir = $this->createTempDir();
        $url = 'https://example.com/env.example';
        $downloader = \Mockery::mock(UrlDownloader::class);
        $downloader->expects('fetch')->andReturn('');
        $downloader->allows('error')->andReturn('Network unreachable');
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::ENV_EXAMPLE => $url],
            $downloader
        );

        static::assertSame(Step::ERROR, $step->run($config, $paths));
        static::assertMatchesRegularExpression('~example\.com~i', $step->error());
        static::assertFileDoesNotExist("{$dir}/.env.example");
    }

    #[Test]
    public function runDoesNothingWhenDisabled(): void
    {
        $dir = $this->createTempDir();
        [$step, $config, $paths] = $this->factoryStep($dir, [Config::ENV_EXAMPLE => false]);

        static::assertSame(Step::NONE, $step->run($config, $paths));
        static::assertFileDoesNotExist("{$dir}/.env.example");
    }

    #[Test]
    public function runWritesDefaultTemplateWithSaltsWhenConfigIsAsk(): void
    {
        $dir = $this->createTempDir();
        $salter = new Salter();
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::ENV_EXAMPLE => 'ask'],
            salter: $salter
        );

        static::assertSame(Step::SUCCESS, $step->run($config, $paths));
        $this->assertDefaultTemplateWithSalts("{$dir}/.env.example", $paths, $salter);
    }

    #[Test]
    #[DataProvider('provideAskAnswers')]
    public function askConfirmAsksWhenConfigIsAsk(?string $answer, bool $expected): void
    {
        $dir = $this->createTempDir();
        [$step, $config] = $this->factoryStep($dir, [Config::ENV_EXAMPLE => 'ask']);
        $io = new TestIo(answers: [$answer]);

        static::assertSame($expected, $step->askConfirm($config, new Io($io)));
        static::assertCount(1, $io->questions());
    }

    #[Test]
    public function askConfirmDoesNotAskWhenConfigIsNotAsk(): void
    {
        $dir = $this->createTempDir();
        [$step, $config] = $this->factoryStep($dir, []);
        $io = new TestIo();

        static::assertTrue($step->askConfirm($config, new Io($io)));
        static::assertSame([], $io->questions());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function provideExistingEnvFiles(): iterable
    {
        yield 'default .env in root' => [[], '.env'];
        yield '.env in env-dir' => [[Config::ENV_DIR => 'env'], 'env/.env'];
        yield 'custom env file in root' => [[Config::ENV_FILE => 'site.env'], 'site.env'];
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function provideTargetPaths(): iterable
    {
        yield 'no env-dir' => [[], '.env.example'];
        yield 'env-dir' => [[Config::ENV_DIR => 'env'], 'env/.env.example'];
    }

    /**
     * @return iterable<string, array{string|null, bool}>
     */
    public static function provideAskAnswers(): iterable
    {
        yield 'yes' => ['y', true];
        yield 'no' => ['n', false];
        yield 'default' => [null, true];
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{EnvExampleStep, Config, Paths}
     */
    private function factoryStep(
        string $dir,
        array $settings,
        ?UrlDownloader $downloader = null,
        ?Salter $salter = null
    ): array {

        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig($settings, $paths);
        $downloader ??= \Mockery::mock(UrlDownloader::class);
        $salter ??= new Salter();
        $step = new EnvExampleStep($this->factoryLocator($paths, $config, $downloader, $salter));

        return [$step, $config, $paths];
    }

    /**
     * @param string $file
     * @param Paths $paths
     * @param Salter $salter
     * @return void
     */
    private function assertDefaultTemplateWithSalts(
        string $file,
        Paths $paths,
        Salter $salter
    ): void {

        $keys = $salter->keys();
        $expected = (new FileContentBuilder())->build($paths, '.env.example', $keys);

        static::assertStringEqualsFile($file, $expected);
        foreach ($keys as $key => $salt) {
            static::assertTrue(
                str_contains($expected, $salt),
                "The .env.example template does not use the {$key} salt."
            );
        }
    }
}
