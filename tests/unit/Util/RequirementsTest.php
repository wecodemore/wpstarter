<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Util;

use Composer\Composer;
use Composer\IO\IOInterface;
use Composer\Package\Package;
use Composer\Util\Filesystem as ComposerFilesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\ComposerPlugin;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\Requirements;

#[CoversClass(Requirements::class)]
class RequirementsTest extends TestCase
{
    private const NESTED_WP_EXTRA = [
        'wordpress-install-dir' => 'public/wp',
        'wordpress-content-dir' => 'public/wp-content',
    ];

    private string $root = '';
    private string $cwd = '';

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->root = $this->createTempDir();
        $this->cwd = (string) getcwd();
        // Requirements builds Paths without an explicit root, so root is the current dir.
        chdir($this->root);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        chdir($this->cwd);
        parent::tearDown();
    }

    #[Test]
    #[DataProvider('provideModes')]
    public function setsModeFlags(string $factory, array $expectedFlags): void
    {
        $config = $this->factoryRequirements([], $factory)->config();

        $actual = [
            $config->get(Config::IS_WPSTARTER_COMMAND)->unwrap(),
            $config->get(Config::IS_WPSTARTER_SELECTED_COMMAND)->unwrap(),
            $config->get(Config::IS_COMPOSER_INSTALL)->unwrap(),
            $config->get(Config::IS_COMPOSER_UPDATE)->unwrap(),
        ];

        /** @var array{bool, bool, bool, bool} $expectedFlags */

        static::assertSame($expectedFlags, $actual);
    }

    #[Test]
    #[DataProvider('provideComposerModes')]
    public function storesUpdatedPackagesInComposerMode(callable $factory): void
    {
        $one = new Package('test/one', '1.0.0.0', '1.0.0');
        $two = new Package('test/two', '2.0.0.0', '2.0.0');

        /** @var Requirements $requirements */
        $requirements = $factory(
            $this->factoryComposer([], $this->root),
            new TestIo(),
            new ComposerFilesystem(),
            $one,
            $two
        );

        $packages = $requirements->config()->get(Config::COMPOSER_UPDATED_PACKAGES)->unwrap();

        static::assertSame([$one, $two], $packages);
    }

    #[Test]
    public function exposesBootstrapObjects(): void
    {
        $requirements = Requirements::forGenericCommand(
            $this->factoryComposer([], $this->root),
            new TestIo(),
            new ComposerFilesystem()
        );

        $config = $requirements->config();

        static::assertSame($this->root, $requirements->paths()->root());
        static::assertSame("{$this->root}/vendor", $requirements->paths()->vendor());
        static::assertSame([], $config->get(Config::COMPOSER_UPDATED_PACKAGES)->unwrap());
    }

    #[Test]
    public function readsConfigFromExtra(): void
    {
        $config = $this->factoryRequirements([ComposerPlugin::EXTRA_KEY => ['wp-version' => '7.1']])
            ->config();

        static::assertSame('7.1.0', $config->get(Config::WP_VERSION)->unwrap());
    }

    #[Test]
    public function configFileOverridesExtraObject(): void
    {
        $this->createFiles($this->root, [
            'wpstarter.json' => '{"wp-version": "7.2", "env-file": "my.env"}',
        ]);

        $extra = [ComposerPlugin::EXTRA_KEY => ['wp-version' => '7.1', 'require-wp' => false]];
        $config = $this->factoryRequirements($extra)->config();

        static::assertSame('7.2.0', $config->get(Config::WP_VERSION)->unwrap());
        static::assertSame('my.env', $config->get(Config::ENV_FILE)->unwrap());
        static::assertFalse($config->get(Config::REQUIRE_WP)->unwrap());
    }

    #[Test]
    public function extraStringIsConfigFilePathAndWpStarterJsonOverridesIt(): void
    {
        $this->createFiles($this->root, [
            'config/custom.json' => '{"wp-version": "7.1", "env-file": "my.env"}',
            'wpstarter.json' => '{"wp-version": "7.2"}',
        ]);

        $config = $this->factoryRequirements([ComposerPlugin::EXTRA_KEY => '/config/custom.json'])
            ->config();

        static::assertSame('7.2.0', $config->get(Config::WP_VERSION)->unwrap());
        static::assertSame('my.env', $config->get(Config::ENV_FILE)->unwrap());
    }

    #[Test]
    public function extraStringWorksWithoutWpStarterJson(): void
    {
        $this->createFiles($this->root, ['custom.json' => '{"wp-version": "7.1"}']);

        $config = $this->factoryRequirements([ComposerPlugin::EXTRA_KEY => 'custom.json'])
            ->config();

        static::assertSame('7.1.0', $config->get(Config::WP_VERSION)->unwrap());
    }

    #[Test]
    public function invalidConfigFileIsIgnored(): void
    {
        $this->createFiles($this->root, ['wpstarter.json' => '{not json']);

        $config = $this->factoryRequirements([ComposerPlugin::EXTRA_KEY => ['wp-version' => '7.1']])
            ->config();

        static::assertSame('7.1.0', $config->get(Config::WP_VERSION)->unwrap());
    }

    #[Test]
    public function wpConfigPathIsRootWhenWordPressParentIsRoot(): void
    {
        $config = $this->factoryRequirements([])->config();

        static::assertSame($this->root, $config->get(Config::WP_CONFIG_PATH)->unwrap());
    }

    #[Test]
    public function wpConfigPathIsRootWhenNoWpConfigInWordPressParent(): void
    {
        $config = $this->factoryRequirements(self::NESTED_WP_EXTRA)->config();

        static::assertSame($this->root, $config->get(Config::WP_CONFIG_PATH)->unwrap());
    }

    #[Test]
    public function wpConfigPathIsRootWhenWpConfigInWordPressParentIsNotFromWpStarter(): void
    {
        $this->createFiles($this->root, ['public/wp-config.php' => "<?php\n// some config\n"]);

        $config = $this->factoryRequirements(self::NESTED_WP_EXTRA)->config();

        static::assertSame($this->root, $config->get(Config::WP_CONFIG_PATH)->unwrap());
    }

    #[Test]
    public function wpConfigPathIsWordPressParentInCompatMode(): void
    {
        $this->createFiles($this->root, [
            'public/wp-config.php' => "<?php\nWordPressEnvBridge::load();\n",
        ]);

        $config = $this->factoryRequirements(self::NESTED_WP_EXTRA)->config();

        static::assertSame("{$this->root}/public", $config->get(Config::WP_CONFIG_PATH)->unwrap());
    }

    #[Test]
    public function usesCustomTemplatesDir(): void
    {
        $this->createFiles($this->root, ['my-templates/index.php' => 'custom']);

        $io = new TestIo();
        $extra = [ComposerPlugin::EXTRA_KEY => ['templates-dir' => 'my-templates']];
        $paths = $this->factoryRequirements($extra, 'forGenericCommand', $io)->paths();

        static::assertSame("{$this->root}/my-templates/index.php", $paths->template('index.php'));
        static::assertSame([], $io->errors());
    }

    #[Test]
    public function noTemplatesDirUsesDefaultWithoutError(): void
    {
        $io = new TestIo();
        $paths = $this->factoryRequirements([], 'forGenericCommand', $io)->paths();

        static::assertSame($this->defaultTemplate(), $paths->template('index.php'));
        static::assertSame([], $io->errors());
    }

    #[Test]
    public function invalidTemplatesDirFallsBackToDefaultWithError(): void
    {
        $io = new TestIo();
        $extra = [ComposerPlugin::EXTRA_KEY => ['templates-dir' => 'missing']];
        $paths = $this->factoryRequirements($extra, 'forGenericCommand', $io)->paths();

        static::assertSame($this->defaultTemplate(), $paths->template('index.php'));
        static::assertMatchesRegularExpression('/invalid.+templates-dir/is', $io->allOutput());
    }

    #[Test]
    public function templatesDirThatIsNotADirFallsBackToDefaultWithError(): void
    {
        $this->createFiles($this->root, ['templates.txt' => 'not a dir']);

        $io = new TestIo();
        $extra = [ComposerPlugin::EXTRA_KEY => ['templates-dir' => 'templates.txt']];
        $paths = $this->factoryRequirements($extra, 'forGenericCommand', $io)->paths();

        static::assertSame($this->defaultTemplate(), $paths->template('index.php'));
        static::assertMatchesRegularExpression('/templates.+not.+found/is', $io->allOutput());
    }

    /**
     * @return iterable<string, array{string, array{bool, bool, bool, bool}}>
     */
    public static function provideModes(): iterable
    {
        // Flags: wpstarter command, selected command, composer install, composer update
        yield 'generic command' => ['forGenericCommand', [true, false, false, false]];
        yield 'selected steps command' => ['forSelectedStepsCommand', [true, true, false, false]];
        yield 'composer install' => ['forComposerInstall', [false, false, true, false]];
        yield 'composer update' => ['forComposerUpdate', [false, false, false, true]];
    }

    /**
     * @return iterable<string, array{callable}>
     */
    public static function provideComposerModes(): iterable
    {
        yield 'install' => [Requirements::forComposerInstall(...)];
        yield 'update' => [Requirements::forComposerUpdate(...)];
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function factoryRequirements(
        array $extra,
        string $factory = 'forGenericCommand',
        ?TestIo $io = null
    ): Requirements {

        /** @var callable(Composer, IOInterface, ComposerFilesystem):Requirements $constructor */
        $constructor = [Requirements::class, $factory];

        return $constructor(
            $this->factoryComposer($extra, $this->root),
            $io ?? new TestIo(),
            new ComposerFilesystem()
        );
    }

    /**
     * @return string
     */
    private function defaultTemplate(): string
    {
        return static::packagePath() . '/templates/index.php';
    }
}
