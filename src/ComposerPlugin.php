<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter;

use Composer\Composer;
use Composer\DependencyResolver\Operation\InstallOperation;
use Composer\DependencyResolver\Operation\UpdateOperation;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\Installer\PackageEvent;
use Composer\IO\IOInterface;
use Composer\Package\PackageInterface;
use Composer\Plugin\Capability\CommandProvider;
use Composer\Plugin\Capable;
use Composer\Plugin\PluginInterface;
use Composer\Script\Event;
use Composer\Util\Filesystem;

/**
 * Composer plugin class to run all the WP Starter steps on Composer install or update and also adds
 * 'wpstarter' command to allow doing same thing "on demand".
 *
 * phpcs:disable Syde.Classes.DisallowGetterSetter
 */
final class ComposerPlugin implements
    PluginInterface,
    EventSubscriberInterface,
    Capable,
    CommandProvider
{
    public const EXTRA_KEY = 'wpstarter';
    public const EXTENSIONS_TYPE = 'wpstarter-extension';

    private static bool $autoload = false;
    private readonly IOInterface $io;
    private readonly Composer $composer;
    private readonly Util\Locator $locator;
    private readonly Util\RunMode $mode;

    /** @var PackageInterface[] */
    private array $updatedPackages = [];

    /**
     * @return array<non-falsy-string, non-falsy-string>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'post-install-cmd' => 'onAutorunBecauseInstall',
            'post-update-cmd' => 'onAutorunBecauseUpdate',
            'pre-package-update' => 'onPrePackageOperation',
            'pre-package-install' => 'onPrePackageOperation',
        ];
    }

    /**
     * @return array<non-falsy-string, class-string<Step\Step>>
     */
    public static function defaultSteps(): array
    {
        return [
            Step\CheckPathStep::NAME => Step\CheckPathStep::class,
            Step\WpConfigStep::NAME => Step\WpConfigStep::class,
            Step\IndexStep::NAME => Step\IndexStep::class,
            Step\FlushEnvCacheStep::NAME => Step\FlushEnvCacheStep::class,
            Step\MuLoaderStep::NAME => Step\MuLoaderStep::class,
            Step\EnvExampleStep::NAME => Step\EnvExampleStep::class,
            Step\DropinsStep::NAME => Step\DropinsStep::class,
            Step\MoveContentStep::NAME => Step\MoveContentStep::class,
            Step\ContentDevStep::NAME => Step\ContentDevStep::class,
            Step\WpCliConfigStep::NAME => Step\WpCliConfigStep::class,
            Step\VcsIgnoreCheckStep::NAME => Step\VcsIgnoreCheckStep::class,
        ];
    }

    /**
     * @return array<string, class-string<Capable>>
     */
    public function getCapabilities(): array
    {
        return [CommandProvider::class => __CLASS__];
    }

    /**
     * @return array{WpStarterCommand}
     */
    public function getCommands(): array
    {
        return [new WpStarterCommand()];
    }

    /**
     * @param Composer $composer
     * @param IOInterface $io
     * @return void
     */
    public function activate(Composer $composer, IOInterface $io): void
    {
        $this->composer = $composer;
        $this->io = $io;
    }

    /**
     * WP Starter is required from Composer, which means it is deployed with WordPress, and so
     * any autoloading setting that WP Starter declares will "pollute" the Composer autoloader that
     * is loaded at every WordPress request.
     * For this reason we keep in the autoload section of composer.json only the needed bare-minimum
     * then we register a simple PSR-4 loader for the rest.
     *
     * @return void
     */
    public function setupAutoload(): void
    {
        static::$autoload or spl_autoload_register(
            $this->psr4LoaderFor(__NAMESPACE__, __DIR__),
            true,
            true
        );

        static::$autoload = true;
    }

    /**
     * @param PackageEvent $event
     * @return void
     */
    public function onPrePackageOperation(PackageEvent $event): void
    {
        $operation = $event->getOperation();

        $package = null;
        if ($operation instanceof UpdateOperation) {
            $package = $operation->getTargetPackage();
        } elseif ($operation instanceof InstallOperation) {
            $package = $operation->getPackage();
        }

        if (($package !== null) && ($package->getType() !== 'composer-plugin')) {
            $this->updatedPackages[] = $package;
        }
    }

    /**
     * @param Event $event
     * @return void
     */
    public function onAutorunBecauseInstall(Event $event): void
    {
        $this->mode ??= Util\RunMode::ComposerInstall;
        $this->setupAutoload();
        if ($this->composer->getPackage()->getType() === self::EXTENSIONS_TYPE) {
            return;
        }

        $this->run(Util\SelectedStepsFactory::autorun());
    }

    /**
     * @param Event $event
     * @return void
     */
    public function onAutorunBecauseUpdate(Event $event): void
    {
        $this->mode ??= Util\RunMode::ComposerUpdate;
        $this->onAutorunBecauseInstall($event);
    }

    /**
     * @param Util\SelectedStepsFactory $factory
     * @return void
     */
    public function run(Util\SelectedStepsFactory $factory): void
    {
        $this->mode ??= $factory->isSelectedCommandMode()
            ? Util\RunMode::SelectedStepsCommand
            : Util\RunMode::GenericCommand;

        /*
         * Why two try/catch blocks: the 2nd `catch` relies on the Locator, that is built inside
         * `prepareRun()` which means we can't call `prepareRun()` in the same `try`.
         */

        try {
            $config = $this->prepareRun($this->mode);
        } catch (\Throwable $throwable) {
            $this->handlePreRunError($throwable);

            return;
        }

        $this->convertErrorsToExceptions();
        $exit = 0;
        $runner = null;

        try {
            $this->loadExtensions();
            $isFullRun = $factory->isFullRun();
            if ($isFullRun) {
                $this->checkWp($config);
                $this->logo();
            }
            $this->compatibilityMode($config);
            if ($factory->isListMode()) {
                $factory->selectAndFactory($this->locator, $this->composer);

                return;
            }
            if ($isFullRun) {
                $this->checkDb($config);
            }
            $runner = $this->mode->isSelectedStepsCommand()
                ? Step\Steps::partialMode($this->locator, $this->composer)
                : Step\Steps::fullMode($this->locator, $this->composer);

            $result = $runner
                ->addStep(...$this->factoryStepsToRun($factory))
                ->run($this->locator->config(), $this->locator->paths());

            if (($result & Step\Step::ERROR) === Step\Step::ERROR) {
                $exit = 1;
            }
        } catch (\Throwable $throwable) {
            $exit = 1;
            $this->handleRunError($throwable);
        } finally {
            restore_error_handler();
            if (
                ($this->mode->isCommand() === true)
                || (($exit > 0) && ($runner?->hadBlockingStepFailure() ?? false))
            ) {
                exit($exit);
            }
        }
    }

    /**
     * @param string ...$config
     * @return void
     */
    public function readConfig(string ...$config): void
    {
        $this->mode ??= Util\RunMode::GenericCommand;

        try {
            $this->prepareRun($this->mode);
        } catch (\Throwable $throwable) {
            $this->handlePreRunError($throwable);

            return;
        }

        $this->convertErrorsToExceptions();
        $exit = 0;

        try {
            $this->loadExtensions();
            $printer = new ConfigPrinter($this->locator);
            $printer->printConfig(...$config);
        } catch (\Throwable $throwable) {
            $exit = 1;
            $this->handleRunError($throwable);
        } finally {
            restore_error_handler();
            if ($this->mode->isCommand() === true) {
                exit($exit);
            }
        }
    }

    /**
     * @param Util\RunMode $mode
     * @return Config\Config
     */
    private function prepareRun(Util\RunMode $mode): Config\Config
    {
        $requirements = match ($mode) {
            Util\RunMode::ComposerInstall => Util\Requirements::forComposerInstall(
                $this->composer,
                $this->io,
                new Filesystem(),
                ...$this->updatedPackages
            ),
            Util\RunMode::ComposerUpdate => Util\Requirements::forComposerUpdate(
                $this->composer,
                $this->io,
                new Filesystem(),
                ...$this->updatedPackages
            ),
            Util\RunMode::SelectedStepsCommand => Util\Requirements::forSelectedStepsCommand(
                $this->composer,
                $this->io,
                new Filesystem()
            ),
            Util\RunMode::GenericCommand => Util\Requirements::forGenericCommand(
                $this->composer,
                $this->io,
                new Filesystem()
            ),
        };

        $config = $requirements->config();

        /** @var string $autoload */
        $autoload = $config->get(Config\Config::AUTOLOAD)->unwrapOrFallback('');
        if (is_file($autoload)) {
            require_once $autoload;
        }

        $this->locator = new Util\Locator($requirements, $this->composer, $this->io);

        return $config;
    }

    /**
     * @param \Throwable $throwable
     * @return void
     */
    private function handlePreRunError(\Throwable $throwable): void
    {
        $print = function (string $line): void {
            $this->io->writeError(sprintf('  <fg=red>%s</>', trim($line)));
        };

        $this->io->write('');
        $print($throwable->getMessage());
        if ($this->io->isVerbose()) {
            $this->io->write('');
            array_map($print, explode("\n", $throwable->getTraceAsString()));
        }

        if ($this->mode->isCommand() === true) {
            exit(1);
        }
    }

    /**
     * @param \Throwable $throwable
     * @return void
     */
    private function handleRunError(\Throwable $throwable): void
    {
        $lines = [$throwable->getMessage()];
        if ($this->io->isVerbose()) {
            $lines = explode("\n", $throwable->getTraceAsString());
            array_unshift($lines, '');
            array_unshift($lines, $throwable->getMessage());
        }

        $this->locator->io()->writeErrorBlock(...$lines);
    }

    /**
     * @return void
     */
    private function convertErrorsToExceptions(): void
    {
        set_error_handler(
            static function (int $code, string $msg, string $file = '', int $line = 0): bool {
                $deprecation = E_DEPRECATED | E_USER_DEPRECATED;
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions
                if ((($code & error_reporting()) === 0) || (($code & $deprecation) !== 0)) {
                    return false;
                }

                if (($file !== '') && ($line > 0)) {
                    $msg = rtrim($msg, '. ') . ", in {$file} line {$line}.";
                }

                throw new \Exception($msg, $code);
            },
            E_ALL
        );
    }

    /**
     * @param Config\Config $config
     * @return void
     */
    private function checkWp(Config\Config $config): void
    {
        $requireWp = $config->get(Config\Config::REQUIRE_WP)->not(false);
        /** @var string $versionInConfig */
        $versionInConfig = $config->get(Config\Config::WP_VERSION)->unwrapOrFallback('');
        $wpVersion = '';
        if ($requireWp) {
            $wpVersionDiscover = new Util\WpVersion(
                $this->locator->packageFinder(),
                $this->locator->io(),
                $versionInConfig
            );
            $wpVersion = $wpVersionDiscover->discover();
        }

        if (($wpVersion === '') && $requireWp) {
            throw new \RuntimeException('WordPress is required but not found.');
        }

        // If WP version found and no version is in configs, let's set it with the finding.
        if (($wpVersion !== '') && ($versionInConfig === '')) {
            $config->set(Config\Config::WP_VERSION, $wpVersion);
        }
    }

    /**
     * @param Util\SelectedStepsFactory $factory
     * @return Step\Step[]
     */
    private function factoryStepsToRun(Util\SelectedStepsFactory $factory): array
    {
        $steps = $factory->selectAndFactory($this->locator, $this->composer);
        if ($steps === []) {
            throw new \Exception($factory->lastFatalError() ?: 'Nothing to run.');
        }

        $error = $factory->lastError();
        if ($error !== '') {
            $io = $this->locator->io();
            $io->writeError("\n{$error}\n");
        }

        return $steps;
    }

    /**
     * @param string $namespace
     * @param string $dir
     * @return callable(string): void
     */
    private function psr4LoaderFor(string $namespace, string $dir): callable
    {
        // An empty namespace is a PSR-4 fallback dir, matching any class.
        $namespace = trim($namespace, '\\');
        $prefix = ($namespace === '') ? '' : "{$namespace}\\";
        $dir = rtrim($dir, '/\\');

        return static function (string $class) use ($prefix, $dir): void {
            if (($prefix !== '') && (stripos($class, $prefix) !== 0)) {
                return;
            }

            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = "{$dir}/{$relative}.php";
            if (is_file($file)) {
                require_once $file;
            }
        };
    }

    /**
     * @return void
     */
    private function loadExtensions(): void
    {
        $packages = $this->locator->packageFinder()->findByType(self::EXTENSIONS_TYPE);

        foreach ($packages as $package) {
            $this->loadExtensionAutoload($package);
        }
    }

    /**
     * @param PackageInterface $package
     * @return void
     */
    private function loadExtensionAutoload(PackageInterface $package): void
    {
        $autoload = $package->getExtra()['wpstarter-autoload'] ?? null;
        if (($autoload === []) || !is_array($autoload)) {
            return;
        }

        $files = $autoload['files'] ?? [];
        $psr4 = $autoload['psr-4'] ?? [];
        if (!is_array($files)) {
            $files = [];
        }
        if (!is_array($psr4)) {
            $psr4 = [];
        }
        if (($files === []) && ($psr4 === [])) {
            return;
        }

        $packagePath = $this->locator->packageFinder()->findPathOf($package);
        $filesystem = $this->locator->composerFilesystem();

        $this->registerExtensionPsr4Autoload($psr4, $filesystem, $packagePath);
        $this->registerExtensionFilesAutoload($files, $filesystem, $packagePath);
    }

    /**
     * @param array<mixed> $psr4
     * @param Filesystem $filesystem
     * @param string $path
     * @return void
     */
    private function registerExtensionPsr4Autoload(
        array $psr4,
        Filesystem $filesystem,
        string $path
    ): void {

        foreach ($psr4 as $namespace => $dir) {
            if (!is_string($namespace) || !is_string($dir)) {
                continue;
            }
            $fullpath = $filesystem->normalizePath("{$path}/{$dir}");
            if (is_dir($fullpath)) {
                spl_autoload_register(
                    $this->psr4LoaderFor(rtrim($namespace, '\\/'), $fullpath),
                    true,
                    true
                );
            }
        }
    }

    /**
     * @param array<mixed> $files
     * @param Filesystem $filesystem
     * @param string $path
     * @return void
     */
    private function registerExtensionFilesAutoload(
        array $files,
        Filesystem $filesystem,
        string $path
    ): void {

        foreach ($files as $file) {
            if (($file === '') || !is_string($file)) {
                continue;
            }
            $fullpath = $filesystem->normalizePath("{$path}/{$file}");
            if (file_exists($fullpath)) {
                require_once $fullpath;
            }
        }
    }

    /**
     * @return void
     */
    private function logo(): void
    {
        // phpcs:disable
        $logo = <<<LOGO
<fg=magenta>    __      __ ___  </><fg=yellow>   ___  _____  _    ___  _____  ___  ___  </>
<fg=magenta>    \ \    / /| _ \ </><fg=yellow>  / __||_   _|/_\  | _ \|_   _|| __|| _ \ </>
<fg=magenta>     \ \/\/ / |  _/ </><fg=yellow>  \__ \  | | / _ \ |   /  | |  | _| |   / </>
<fg=magenta>      \_/\_/  |_|   </><fg=yellow>  |___/  |_|/_/ \_\|_|_\  |_|  |___||_|_\ </>
LOGO;
        // phpcs:enable

        $this->io->write("\n{$logo}\n");
    }

    /**
     * @param Config\Config $config
     * @return void
     */
    private function checkDb(Config\Config $config): void
    {
        $check = $config->get(Config\Config::DB_CHECK);
        if ($check->not(false)) {
            $check->is(Util\DbChecker::HEALTH_CHECK)
                ? $this->locator->dbChecker()->mysqlcheck()
                : $this->locator->dbChecker()->check();
        }
    }

    /**
     * @param Composer $composer
     * @param IOInterface $io
     * @return void
     */
    public function deactivate(Composer $composer, IOInterface $io): void
    {
        // noop
    }

    /**
     * @param Composer $composer
     * @param IOInterface $io
     * @return void
     */
    public function uninstall(Composer $composer, IOInterface $io): void
    {
        // noop
    }

    /**
     * @param Config\Config $config
     * @return void
     */
    private function compatibilityMode(Config\Config $config): void
    {
        $paths = $this->locator->paths();
        $root = $paths->root();
        if (
            $config->get(Config\Config::WP_CONFIG_PATH)->is($root)
            || !$this->io->isVerbose()
        ) {
            return;
        }

        $wpParent = $paths->wpParent();
        $this->locator->io()->writeCommentBlock(
            'WP Starter will write wp-config.php in',
            '"compatibility mode".',
            "That is, it will be written inside '{$wpParent}' where it was located "
            . 'before updating WP Starter.',
            "If starting a project from scratch, it would be written in root folder '{$root}'."
        );
    }
}
