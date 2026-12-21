<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit;

use Composer\DependencyResolver\Operation\InstallOperation;
use Composer\DependencyResolver\Operation\OperationInterface;
use Composer\DependencyResolver\Operation\UninstallOperation;
use Composer\DependencyResolver\Operation\UpdateOperation;
use Composer\Installer\PackageEvent;
use Composer\Package\Package;
use Composer\Plugin\Capability\CommandProvider;
use Composer\Repository\InstalledArrayRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\ComposerPlugin;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\PackageFinder;
use WeCodeMore\WpStarter\WpStarterCommand;

#[CoversClass(ComposerPlugin::class)]
class ComposerPluginTest extends TestCase
{
    /** @var list<callable> */
    private array $autoloaders = [];

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->autoloaders = spl_autoload_functions();
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        foreach (spl_autoload_functions() as $autoloader) {
            in_array($autoloader, $this->autoloaders, true)
                or spl_autoload_unregister($autoloader);
        }

        parent::tearDown();
    }

    #[Test]
    public function subscribesToComposerEvents(): void
    {
        $events = ComposerPlugin::getSubscribedEvents();

        static::assertSame(
            [
                'post-install-cmd' => 'onAutorunBecauseInstall',
                'post-update-cmd' => 'onAutorunBecauseUpdate',
                'pre-package-update' => 'onPrePackageOperation',
                'pre-package-install' => 'onPrePackageOperation',
            ],
            $events
        );
        foreach ($events as $method) {
            static::assertTrue(method_exists(ComposerPlugin::class, $method));
        }
    }

    #[Test]
    public function providesWpStarterCommand(): void
    {
        $plugin = new ComposerPlugin();

        static::assertSame(
            [CommandProvider::class => ComposerPlugin::class],
            $plugin->getCapabilities()
        );

        $commands = $plugin->getCommands();
        static::assertCount(1, $commands);
        static::assertInstanceOf(WpStarterCommand::class, $commands[0]);
        static::assertSame('wpstarter', $commands[0]->getName());
    }

    #[Test]
    #[DataProvider('provideOperations')]
    public function collectsPackagesFromPackageOperations(array $operations, array $expected): void
    {
        $plugin = new ComposerPlugin();
        $composer = $this->factoryComposer();
        $repo = new InstalledArrayRepository();
        /** @var array<OperationInterface> $operations */
        foreach ($operations as $operation) {
            $event = new PackageEvent(
                'pre-package-install',
                $composer,
                new TestIo(),
                false,
                $repo,
                $operations,
                $operation
            );
            $plugin->onPrePackageOperation($event);
        }

        $collected = (new \ReflectionProperty(ComposerPlugin::class, 'updatedPackages'))
            ->getValue($plugin);
        static::assertSame($expected, $collected);
    }

    #[Test]
    public function loadsExtensionsPsr4AndFilesAutoload(): void
    {
        $namespace = 'WpStarterTestExt' . bin2hex(random_bytes(4));
        $dir = $this->createTempDir();
        $this->createFiles($dir, [
            'src/Foo.php' => "<?php namespace {$namespace}; class Foo {}",
            'src/Sub/Bar.php' => "<?php namespace {$namespace}\\Sub; class Bar {}",
            'functions.php' => "<?php namespace {$namespace}; function loaded(): void {}",
        ]);
        $autoload = [
            'psr-4' => ["{$namespace}\\" => 'src/'],
            'files' => [42, 'functions.php'],
        ];

        $this->loadExtensions($dir, $autoload);

        static::assertTrue(function_exists("{$namespace}\\loaded"));
        static::assertTrue(class_exists("{$namespace}\\Foo"));
        static::assertTrue(class_exists("{$namespace}\\Sub\\Bar"));
    }

    #[Test]
    public function extensionsPsr4LoaderMatchesWholeNamespaceSegments(): void
    {
        $namespace = 'WpStarterTestExt' . bin2hex(random_bytes(4));
        $dir = $this->createTempDir();
        $this->createFiles($dir, [
            'src/Qux.php' => "<?php namespace {$namespace}\\Foo; class Qux {}",
            'src/Bar/Baz.php' => "<?php namespace {$namespace}\\FooBar; class Baz {}",
        ]);

        $this->loadExtensions($dir, ['psr-4' => ["{$namespace}\\Foo" => 'src']]);

        // Same length as the registered namespace, so only the namespace check excludes it.
        static::assertFalse(class_exists("{$namespace}\\Bar\\Qux"));
        static::assertFalse(class_exists("{$namespace}\\Foo\\Qux", false));
        static::assertTrue(class_exists("{$namespace}\\Foo\\Qux"));
        static::assertFalse(class_exists("{$namespace}\\FooBar\\Baz"));
    }

    #[Test]
    #[DataProvider('provideNamespaceFormats')]
    public function extensionsPsr4NamespaceIsNormalized(string $format): void
    {
        $namespace = 'WpStarterTestExt' . bin2hex(random_bytes(4));
        $dir = $this->createTempDir();
        $this->createFiles($dir, [
            'src/Foo.php' => "<?php namespace {$namespace}; class Foo {}",
        ]);

        $this->loadExtensions($dir, ['psr-4' => [sprintf($format, $namespace) => 'src/']]);

        static::assertTrue(class_exists("{$namespace}\\Foo"));
    }

    #[Test]
    public function extensionsPsr4EmptyNamespaceIsFallbackForAnyClass(): void
    {
        $namespace = 'WpStarterTestExt' . bin2hex(random_bytes(4));
        $dir = $this->createTempDir();
        $this->createFiles($dir, [
            "src/{$namespace}/Foo.php" => "<?php namespace {$namespace}; class Foo {}",
        ]);

        $this->loadExtensions($dir, ['psr-4' => ['' => 'src/']]);

        static::assertTrue(class_exists("{$namespace}\\Foo"));
    }

    #[Test]
    #[DataProvider('provideIgnoredAutoload')]
    public function ignoresInvalidOrMissingExtensionsAutoload(mixed $autoload): void
    {
        $this->loadExtensions($this->createTempDir(), $autoload);

        static::assertSame($this->autoloaders, spl_autoload_functions());
    }

    #[Test]
    public function errorsAreConvertedToExceptions(): void
    {
        $exception = null;
        $this->withErrorsConverted(
            static function () use (&$exception): void {
                try {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions
                    trigger_error('Boom. ', E_USER_WARNING);
                } catch (\Throwable $thrown) {
                    $exception = $thrown;
                }
            }
        );

        static::assertInstanceOf(\Throwable::class, $exception);
        static::assertMatchesRegularExpression(
            '~^Boom, in ' . preg_quote(__FILE__, '~') . ' line \d+\.$~',
            $exception->getMessage()
        );
        static::assertSame(E_USER_WARNING, $exception->getCode());
    }

    #[Test]
    #[DataProvider('provideNotConvertedErrors')]
    public function silencedErrorsAndDeprecationsAreNotConverted(int $level, bool $silenced): void
    {
        $message = 'Not converted ' . bin2hex(random_bytes(4));

        $this->withErrorsConverted(
            static function () use ($level, $silenced, $message): void {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions
                $silenced ? @trigger_error($message, $level) : trigger_error($message, $level);
            }
        );

        static::assertSame($message, error_get_last()['message'] ?? null);
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function provideOperations(): iterable
    {
        $library = self::package('acme/library');
        $plugin = self::package('acme/plugin', 'composer-plugin');
        $updated = self::package('acme/updated', 'library', '2.0.0');

        yield 'install' => [[new InstallOperation($library)], [$library]];
        yield 'update collects target' => [
            [new UpdateOperation(self::package('acme/updated'), $updated)],
            [$updated],
        ];
        yield 'composer plugins ignored' => [[new InstallOperation($plugin)], []];
        yield 'uninstall ignored' => [[new UninstallOperation($library)], []];
        yield 'operations accumulate' => [
            [new InstallOperation($library), new InstallOperation($plugin)],
            [$library],
        ];
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideIgnoredAutoload(): iterable
    {
        yield 'no autoload' => [null];
        yield 'autoload not an array' => ['src/'];
        yield 'empty autoload' => [['psr-4' => [], 'files' => []]];
        yield 'invalid entries' => [['psr-4' => 'src/', 'files' => [42]]];
        yield 'missing paths' => [
            ['psr-4' => ['Acme\\' => 'missing/'], 'files' => ['missing.php']],
        ];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideNamespaceFormats(): iterable
    {
        yield 'no trailing separator' => ['%s'];
        yield 'trailing separator' => ['%s\\'];
        yield 'leading separator' => ['\\%s\\'];
        yield 'trailing slash' => ['%s/'];
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function provideNotConvertedErrors(): iterable
    {
        yield 'silenced warning' => [E_USER_WARNING, true];
        yield 'deprecation' => [E_USER_DEPRECATED, false];
    }

    /**
     * @param string $name
     * @param string $type
     * @param string $version
     * @return Package
     */
    private static function package(
        string $name,
        string $type = 'library',
        string $version = '1.0.0'
    ): Package {

        $package = new Package($name, "{$version}.0", $version);
        $package->setType($type);

        return $package;
    }

    /**
     * @param string $packageDir
     * @param mixed $autoload
     * @return void
     */
    private function loadExtensions(string $packageDir, mixed $autoload): void
    {
        $package = self::package('acme/extension', ComposerPlugin::EXTENSIONS_TYPE);
        if ($autoload !== null) {
            $package->setExtra(['wpstarter-autoload' => $autoload]);
        }

        $finder = \Mockery::mock(PackageFinder::class);
        $finder->allows('findByType')->with(ComposerPlugin::EXTENSIONS_TYPE)->andReturn([$package]);
        $finder->allows('findPathOf')->with($package)->andReturn($packageDir);

        $plugin = new ComposerPlugin();
        (new \ReflectionProperty(ComposerPlugin::class, 'locator'))
            ->setValue($plugin, $this->factoryLocator($finder));

        (new \ReflectionMethod(ComposerPlugin::class, 'loadExtensions'))->invoke($plugin);
    }

    /**
     * PHPUnit lowers error_reporting() while running tests: restore it, or the handler ignores
     * everything. Not converted errors reach PHP standard handling: keep them off the output.
     *
     * phpcs:disable WordPress.PHP.IniSet
     * phpcs:disable WordPress.PHP.DevelopmentFunctions
     */
    private function withErrorsConverted(callable $callback): void
    {
        $errorReporting = error_reporting(E_ALL);
        $displayErrors = ini_set('display_errors', '0');
        $logErrors = ini_set('log_errors', '0');
        (new \ReflectionMethod(ComposerPlugin::class, 'convertErrorsToExceptions'))
            ->invoke(new ComposerPlugin());

        try {
            $callback();
        } finally {
            restore_error_handler();
            error_reporting($errorReporting);
            ini_set('display_errors', (string) $displayErrors);
            ini_set('log_errors', (string) $logErrors);
        }
    }
}
