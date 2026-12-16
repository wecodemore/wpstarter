<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Integration\Env;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Dotenv\Dotenv;
use WeCodeMore\WpStarter\Env\WordPressEnvBridge;
use WeCodeMore\WpStarter\Tests\TestCase;

#[CoversClass(WordPressEnvBridge::class)]
class WordPressEnvBridgeTest extends TestCase
{
    private const ISOLATED_VARS = [
        'WP_ENV',
        'WORDPRESS_ENV',
        'WP_ENVIRONMENT_TYPE',
        'WPSTARTER_ENV_LOADED',
        'SYMFONY_DOTENV_VARS',
        'SYMFONY_DOTENV_PATH',
    ];

    /** @var array<mixed> */
    private array $envBackup = [];

    /** @var array<mixed> */
    private array $serverBackup = [];

    /** @var array<string> */
    private array $getenvBackup = [];

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->envBackup = $_ENV;
        $this->serverBackup = $_SERVER;
        $this->getenvBackup = getenv();
        foreach (self::ISOLATED_VARS as $name) {
            $this->unsetVar($name);
        }
        self::resetBridgeState();
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        $_ENV = $this->envBackup;
        $_SERVER = $this->serverBackup;
        $current = getenv();
        foreach ($current as $name => $value) {
            array_key_exists($name, $this->getenvBackup) or putenv($name);
        }
        foreach ($this->getenvBackup as $name => $value) {
            (($current[$name] ?? null) === $value) or putenv("{$name}={$value}");
        }
        self::resetBridgeState();

        parent::tearDown();
    }

    #[Test]
    public function loadReadsAndFiltersValuesFromFile(): void
    {
        $bridge = WordPressEnvBridge::new();
        $bridge->load('example.env', static::fixturesPath());

        static::assertSame('localhost', $bridge->read('DB_HOST'));
        static::assertSame('wp', $bridge->read('DB_NAME'));
        static::assertSame('wp_user', $bridge->read('DB_USER'));
        static::assertSame('foo&bar!baz<qux', $bridge->read('DB_PASSWORD'));
        static::assertSame('xxx_', $bridge->read('DB_TABLE_PREFIX'));
        static::assertFalse($bridge->read('ALLOW_UNFILTERED_UPLOADS'));
        static::assertSame(12, $bridge->read('EMPTY_TRASH_DAYS'));
        static::assertSame(0666, $bridge->read('FS_CHMOD_DIR'));
        static::assertSame('Awesome!', $bridge->read('MY_AWESOME_VAR'));
        static::assertSame('wp', getenv('DB_NAME'));
    }

    #[Test]
    public function loadRecordsLoadedVars(): void
    {
        $bridge = WordPressEnvBridge::new();
        $bridge->load('example.env', static::fixturesPath());

        $loaded = WordPressEnvBridge::loadedVars();

        static::assertContains('DB_NAME', $loaded);
        static::assertContains('MY_BAD_VAR', $loaded);
        static::assertContains('HTTP_MEH', $loaded);
    }

    #[Test]
    public function loadFileAcceptsFullPath(): void
    {
        $bridge = WordPressEnvBridge::new();
        $bridge->loadFile(static::fixturesPath('example.env'));

        static::assertSame('wp', $bridge->read('DB_NAME'));
    }

    #[Test]
    public function loadUsesWorkingDirWhenNoPathGiven(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, ['test.env' => "WPS_TEST_CWD=from_cwd\n"]);
        $cwd = (string) getcwd();

        try {
            chdir($dir);
            $bridge = WordPressEnvBridge::new();
            $bridge->load('test.env');
        } finally {
            chdir($cwd);
        }

        static::assertSame('from_cwd', $bridge->read('WPS_TEST_CWD'));
    }

    #[Test]
    public function loadOnlyLoadsFirstFile(): void
    {
        $bridge = WordPressEnvBridge::new();
        $bridge->load('example.env', static::fixturesPath());
        $bridge->load('more.env', static::fixturesPath());

        static::assertSame('localhost', $bridge->read('DB_HOST'));
        static::assertNull($bridge->read('FOO'));
    }

    #[Test]
    public function loadOfMissingFileDoesNotPreventLaterLoad(): void
    {
        $bridge = WordPressEnvBridge::new();
        $bridge->load('missing.env', static::fixturesPath());

        static::assertNull($bridge->read('DB_NAME'));

        $bridge->load('example.env', static::fixturesPath());

        static::assertSame('wp', $bridge->read('DB_NAME'));
    }

    #[Test]
    public function loadDoesNotOverrideActualEnv(): void
    {
        $_ENV['DB_NAME'] = 'actual';

        $bridge = WordPressEnvBridge::new();
        $bridge->load('example.env', static::fixturesPath());

        static::assertSame('actual', $bridge->read('DB_NAME'));
        static::assertNotContains('DB_NAME', WordPressEnvBridge::loadedVars());
    }

    #[Test]
    public function httpVarsAreReadOnlyWhenLoadedFromFile(): void
    {
        $_SERVER['HTTP_WPS_TEST'] = 'client controlled';

        $bridge = WordPressEnvBridge::new();
        $bridge->load('example.env', static::fixturesPath());

        static::assertSame('Yes', $bridge->read('HTTP_MEH'));
        static::assertNull($bridge->read('HTTP_WPS_TEST'));
    }

    #[Test]
    public function loadIsSkippedWhenEnvIsAlreadyLoaded(): void
    {
        $_ENV['WPSTARTER_ENV_LOADED'] = '1';

        $bridge = WordPressEnvBridge::new();
        $bridge->load('example.env', static::fixturesPath());

        static::assertNull($bridge->read('DB_NAME'));
        static::assertSame([], WordPressEnvBridge::loadedVars());

        $bridge->loadAppended('more.env', static::fixturesPath());

        static::assertNull($bridge->read('FOO'));
    }

    #[Test]
    public function loadAppendedIsSkippedWhenEnvIsAlreadyLoaded(): void
    {
        $_SERVER['WPSTARTER_ENV_LOADED'] = '1';

        $bridge = WordPressEnvBridge::new();
        $bridge->loadAppended('more.env', static::fixturesPath());

        static::assertNull($bridge->read('FOO'));
        static::assertNull($bridge->read('DB_HOST'));
    }

    #[Test]
    public function loadAppendedOverridesValuesLoadedFromFile(): void
    {
        $bridge = WordPressEnvBridge::new();
        $bridge->load('example.env', static::fixturesPath());

        static::assertSame('localhost', $bridge->read('DB_HOST'));

        $bridge->loadAppended('more.env', static::fixturesPath());

        static::assertSame('db.example.com', $bridge->read('DB_HOST'));
        static::assertSame('db.example.com', getenv('DB_HOST'));
        static::assertSame('More awesome!', $bridge->read('MY_AWESOME_VAR'));
        static::assertSame('wp', $bridge->read('DB_NAME'));
    }

    #[Test]
    public function loadAppendedAddsNewVarsAsLoaded(): void
    {
        $bridge = WordPressEnvBridge::new();
        $bridge->load('example.env', static::fixturesPath());
        $bridge->loadAppended('more.env', static::fixturesPath());

        static::assertSame('BAR BAR', $bridge->read('BAZ'));
        static::assertContains('BAZ', WordPressEnvBridge::loadedVars());
        static::assertContains('DB_NAME', WordPressEnvBridge::loadedVars());
    }

    #[Test]
    public function loadAppendedDoesNotOverrideActualEnv(): void
    {
        $_ENV['DB_HOST'] = 'actual.example.com';

        $bridge = WordPressEnvBridge::new();
        $bridge->load('example.env', static::fixturesPath());
        $bridge->loadAppended('more.env', static::fixturesPath());

        static::assertSame('actual.example.com', $bridge->read('DB_HOST'));
        static::assertNotContains('DB_HOST', WordPressEnvBridge::loadedVars());
    }

    #[Test]
    public function loadAppendedWithMissingFileDoesNothing(): void
    {
        $bridge = WordPressEnvBridge::new();
        $bridge->load('example.env', static::fixturesPath());
        $bridge->loadAppended('missing.env', static::fixturesPath());

        static::assertSame('localhost', $bridge->read('DB_HOST'));
        static::assertNull($bridge->read('BAZ'));
    }

    #[Test]
    public function loadAppendedWithoutPreviousLoadLoadsFile(): void
    {
        $bridge = WordPressEnvBridge::new();
        $bridge->loadAppended('more.env', static::fixturesPath());

        static::assertSame('db.example.com', $bridge->read('DB_HOST'));
        static::assertContains('DB_HOST', WordPressEnvBridge::loadedVars());
    }

    #[Test]
    #[DataProvider('putenvProvider')]
    public function cacheDumpRestoresLoadedValues(bool $usePutenv): void
    {
        $escaped = "it's in C:\\path\\";
        $dollar = 'costs $5 & "more"';

        $bridge = $usePutenv
            ? WordPressEnvBridge::new()
            : WordPressEnvBridge::newWithDotEnv(new Dotenv());
        $bridge->load('escaping.env', static::fixturesPath('env'));

        static::assertSame($escaped, $bridge->read('MY_ESCAPED_VAR'));
        static::assertSame($usePutenv ? $escaped : false, getenv('MY_ESCAPED_VAR'));

        $file = $this->createTempDir() . '/cache.php';
        static::assertTrue($bridge->dumpCached($file));

        self::resetBridgeState();
        foreach (['SYMFONY_DOTENV_VARS', 'MY_ESCAPED_VAR', 'MY_DOLLAR_VAR'] as $name) {
            $this->unsetVar($name);
        }

        $cached = WordPressEnvBridge::buildFromCacheDump($file);

        static::assertTrue($cached->hasCachedValues());
        static::assertContains('MY_DOLLAR_VAR', WordPressEnvBridge::loadedVars());
        static::assertSame($escaped, getenv('MY_ESCAPED_VAR'));
        static::assertSame($escaped, $_ENV['MY_ESCAPED_VAR'] ?? null);
        static::assertSame($escaped, $_SERVER['MY_ESCAPED_VAR'] ?? null);
        static::assertSame($dollar, $_ENV['MY_DOLLAR_VAR'] ?? null);
        static::assertSame($escaped, $cached->read('MY_ESCAPED_VAR'));
        static::assertSame($dollar, $cached->read('MY_DOLLAR_VAR'));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function putenvProvider(): iterable
    {
        yield 'default dotenv, with putenv' => [true];
        yield 'custom dotenv, without putenv' => [false];
    }

    /**
     * @param string $name
     * @return void
     */
    private function unsetVar(string $name): void
    {
        putenv($name);
        unset($_ENV[$name], $_SERVER[$name]);
    }

    /**
     * @return void
     */
    private static function resetBridgeState(): void
    {
        $defaults = [
            'cache' => [],
            'loadedVars' => null,
            'defaultDotEnv' => null,
            'writtenVars' => [],
        ];
        foreach ($defaults as $property => $value) {
            (new \ReflectionProperty(WordPressEnvBridge::class, $property))->setValue(null, $value);
        }
    }
}
