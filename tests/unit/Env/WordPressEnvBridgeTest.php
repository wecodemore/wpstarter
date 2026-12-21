<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Env;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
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
        'WP_STARTER_ENV_TO_CONST',
    ];

    /** @var array<mixed> */
    private array $envBackup = [];

    /** @var array<mixed> */
    private array $serverBackup = [];

    /** @var array<mixed> */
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
            if (!array_key_exists($name, $this->getenvBackup)) {
                putenv($name);
            }
        }
        foreach ($this->getenvBackup as $name => $value) {
            if (($current[$name] ?? null) !== $value) {
                /** @var string $value */
                putenv("{$name}={$value}");
            }
        }
        self::resetBridgeState();

        parent::tearDown();
    }

    #[Test]
    public function readReturnsActualEnvFromEnvSuperglobal(): void
    {
        $_ENV['WPS_TEST_VAR'] = 'from env';
        $_SERVER['WPS_TEST_VAR'] = 'from server';

        $bridge = WordPressEnvBridge::new();

        static::assertSame('from env', $bridge->read('WPS_TEST_VAR'));
        static::assertTrue($bridge->has('WPS_TEST_VAR'));
    }

    #[Test]
    public function readReturnsActualEnvFromServerSuperglobal(): void
    {
        $_SERVER['WPS_TEST_VAR'] = 'from server';

        static::assertSame('from server', WordPressEnvBridge::new()->read('WPS_TEST_VAR'));
    }

    #[Test]
    public function readReturnsNullForMissingVar(): void
    {
        $bridge = WordPressEnvBridge::new();

        static::assertNull($bridge->read('WPS_TEST_MISSING'));
        static::assertFalse($bridge->has('WPS_TEST_MISSING'));
    }

    #[Test]
    public function readIgnoresServerSuperglobalForHttpVars(): void
    {
        $_SERVER['HTTP_WPS_TEST_SERVER'] = 'client controlled';
        $_SERVER['http_wps_test_lower'] = 'client controlled';
        $_ENV['HTTP_WPS_TEST_ENV'] = 'from env';

        $bridge = WordPressEnvBridge::new();

        static::assertNull($bridge->read('HTTP_WPS_TEST_SERVER'));
        static::assertNull($bridge->read('http_wps_test_lower'));
        static::assertSame('from env', $bridge->read('HTTP_WPS_TEST_ENV'));
    }

    #[Test]
    public function readIgnoresGetenvForActualEnv(): void
    {
        putenv('WPS_TEST_PUT=put');

        static::assertNull(WordPressEnvBridge::new()->read('WPS_TEST_PUT'));
    }

    #[Test]
    public function readUsesGetenvForLoadedVars(): void
    {
        $_ENV['SYMFONY_DOTENV_VARS'] = 'WPS_TEST_LOADED,HTTP_WPS_TEST_LOADED';
        putenv('WPS_TEST_LOADED=loaded');
        putenv('HTTP_WPS_TEST_LOADED=loaded http');
        $_SERVER['HTTP_WPS_TEST_LOADED'] = 'client controlled';
        // The bridge does this when loading files.
        WordPressEnvBridge::loadedVars();

        $bridge = WordPressEnvBridge::new();

        static::assertSame('loaded', $bridge->read('WPS_TEST_LOADED'));
        static::assertSame('loaded http', $bridge->read('HTTP_WPS_TEST_LOADED'));
    }

    #[Test]
    public function readCastsScalarsToStringAndDiscardsNonScalars(): void
    {
        $_ENV['WPS_TEST_INT'] = 42;
        $_ENV['WPS_TEST_ARRAY'] = ['a'];

        $bridge = WordPressEnvBridge::new();

        static::assertSame('42', $bridge->read('WPS_TEST_INT'));
        static::assertNull($bridge->read('WPS_TEST_ARRAY'));
    }

    #[Test]
    #[DataProvider('knownVarsProvider')]
    public function readFiltersValuesByVarName(string $name, string $raw, mixed $expected): void
    {
        $_ENV[$name] = $raw;

        static::assertSame($expected, WordPressEnvBridge::new()->read($name));
    }

    #[Test]
    public function readValuesAreCachedAcrossInstances(): void
    {
        $_ENV['WPS_TEST_VAR'] = 'first';
        WordPressEnvBridge::new()->read('WPS_TEST_VAR');

        $_ENV['WPS_TEST_VAR'] = 'second';

        static::assertSame('first', WordPressEnvBridge::new()->read('WPS_TEST_VAR'));
    }

    #[Test]
    public function readManyReturnsValuesKeyedByName(): void
    {
        $_ENV['WPS_TEST_ONE'] = 'one';
        $_ENV['EMPTY_TRASH_DAYS'] = '3';

        $values = WordPressEnvBridge::new()
            ->readMany('WPS_TEST_ONE', 'EMPTY_TRASH_DAYS', 'WPS_X');

        $expected = ['WPS_TEST_ONE' => 'one', 'EMPTY_TRASH_DAYS' => 3, 'WPS_X' => null];

        static::assertSame($expected, $values);
    }

    #[Test]
    public function writeSetsVarInAllSources(): void
    {
        $bridge = WordPressEnvBridge::new();
        $bridge->write('WPS_TEST_NEW', 'new value');

        static::assertSame('new value', getenv('WPS_TEST_NEW'));
        static::assertSame('new value', $_ENV['WPS_TEST_NEW'] ?? null);
        static::assertSame('new value', $_SERVER['WPS_TEST_NEW'] ?? null);
        static::assertSame('new value', $bridge->read('WPS_TEST_NEW'));
    }

    #[Test]
    public function writtenVarsCanBeWrittenAgain(): void
    {
        $bridge = WordPressEnvBridge::new();
        $bridge->write('WPS_TEST_NEW', 'one');
        $bridge->write('WPS_TEST_NEW', 'two');
        WordPressEnvBridge::new()->write('WPS_TEST_NEW', 'three');

        static::assertSame('three', $bridge->read('WPS_TEST_NEW'));
        static::assertSame('three', getenv('WPS_TEST_NEW'));
    }

    #[Test]
    #[DataProvider('httpVarNameProvider')]
    public function writeDoesNotSetHttpVarsInServerSuperglobal(string $name): void
    {
        $bridge = WordPressEnvBridge::new();
        $bridge->write($name, 'new');

        static::assertSame('new', $_ENV[$name] ?? null);
        static::assertArrayNotHasKey($name, $_SERVER);
        static::assertSame('new', $bridge->read($name));
    }

    #[Test]
    #[DataProvider('httpVarNameProvider')]
    public function dumpCachedDoesNotSetHttpVarsInServerSuperglobal(string $name): void
    {
        $this->simulateLoadedVars([$name => 'http']);
        $file = $this->createTempDir() . '/cache.php';

        static::assertTrue(WordPressEnvBridge::new()->dumpCached($file));

        $content = (string) file_get_contents($file);
        static::assertStringContainsString("\$_ENV['{$name}'] = 'http';", $content);
        static::assertStringNotContainsString("\$_SERVER['{$name}']", $content);
    }

    #[Test]
    public function writeFiltersValue(): void
    {
        $bridge = WordPressEnvBridge::new();
        $bridge->write('WP_DEBUG', 'yes');

        static::assertTrue($bridge->read('WP_DEBUG'));
    }

    #[Test]
    public function writeFailsForActualEnvVars(): void
    {
        $_ENV['WPS_TEST_ACTUAL'] = 'actual';

        $this->expectException(\BadMethodCallException::class);
        $this->expectExceptionMessageMatches('/WPS_TEST_ACTUAL.+writable/i');

        WordPressEnvBridge::new()->write('WPS_TEST_ACTUAL', 'changed');
    }

    #[Test]
    public function writeDoesNotExposeValueInStackTrace(): void
    {
        $_ENV['DB_PASSWORD'] = 'actual';
        // phpcs:ignore WordPress.PHP.IniSet
        $ignoreArgs = ini_set('zend.exception_ignore_args', '0');

        try {
            WordPressEnvBridge::new()->write('DB_PASSWORD', 's3cret');
            static::fail('Writing an actual environment variable should fail.');
        } catch (\BadMethodCallException $exception) {
            $trace = $exception->getTraceAsString();
            static::assertStringNotContainsString('s3cret', $trace);
            static::assertStringContainsString('SensitiveParameterValue', $trace);
        } finally {
            // phpcs:ignore WordPress.PHP.IniSet
            ini_set('zend.exception_ignore_args', (string) $ignoreArgs);
        }
    }

    #[Test]
    public function writeOverridesLoadedVars(): void
    {
        $_ENV['SYMFONY_DOTENV_VARS'] = 'WPS_TEST_LOADED';
        $_ENV['WPS_TEST_LOADED'] = 'loaded';

        $bridge = WordPressEnvBridge::new();
        static::assertSame('loaded', $bridge->read('WPS_TEST_LOADED'));

        $bridge->write('WPS_TEST_LOADED', 'changed');

        static::assertSame('changed', $bridge->read('WPS_TEST_LOADED'));
        static::assertSame('changed', getenv('WPS_TEST_LOADED'));
    }

    #[Test]
    #[DataProvider('loadedVarsSourceProvider')]
    public function loadedVarsParsesSymfonyVar(string $source): void
    {
        $value = ' WPS_A, WPS_B,,WPS_A , WPS_C';
        switch ($source) {
            case 'env':
                $_ENV['SYMFONY_DOTENV_VARS'] = $value;
                break;
            case 'server':
                $_SERVER['SYMFONY_DOTENV_VARS'] = $value;
                break;
            case 'getenv':
                putenv("SYMFONY_DOTENV_VARS={$value}");
                break;
        }

        static::assertSame(['WPS_A', 'WPS_B', 'WPS_C'], WordPressEnvBridge::loadedVars());
    }

    #[Test]
    public function loadedVarsIsComputedOnce(): void
    {
        $_ENV['SYMFONY_DOTENV_VARS'] = 'WPS_A';
        WordPressEnvBridge::loadedVars();

        $_ENV['SYMFONY_DOTENV_VARS'] = 'WPS_A,WPS_B';

        static::assertSame(['WPS_A'], WordPressEnvBridge::loadedVars());
    }

    /**
     * @param array<string, string> $vars
     */
    #[Test]
    #[DataProvider('envTypeProvider')]
    public function determineEnvTypeUsesFirstNonEmptyEnvVar(array $vars, string $expected): void
    {
        foreach ($vars as $name => $value) {
            $_ENV[$name] = $value;
        }

        static::assertSame($expected, WordPressEnvBridge::new()->determineEnvType());
    }

    #[Test]
    #[DataProvider('wpEnvTypeProvider')]
    public function determineWpEnvTypeMapsAliases(
        string $envType,
        ?string $wpEnvTypeVar,
        string $expected
    ): void {

        $_ENV['WP_ENV'] = $envType;
        if ($wpEnvTypeVar !== null) {
            $_ENV['WP_ENVIRONMENT_TYPE'] = $wpEnvTypeVar;
        }

        $bridge = WordPressEnvBridge::new();

        static::assertSame($expected, $bridge->determineWpEnvType());
    }

    #[Test]
    public function dumpCachedFailsWhenNothingIsCached(): void
    {
        $file = $this->createTempDir() . '/cache.php';

        static::assertFalse(WordPressEnvBridge::new()->dumpCached($file));
        static::assertFileDoesNotExist($file);
    }

    #[Test]
    public function dumpCachedWritesDefinesForWpConstantsAndEnvForLoadedVars(): void
    {
        $this->simulateLoadedVars(['WPS_TEST_LOADED' => 'loaded', 'WPS_TEST_UNREAD' => 'unread']);
        $_ENV['EMPTY_TRASH_DAYS'] = '12';
        $_ENV['WPS_TEST_ACTUAL'] = 'actual';

        $bridge = WordPressEnvBridge::new();
        $bridge->readMany('EMPTY_TRASH_DAYS', 'WPS_TEST_ACTUAL', 'WPS_TEST_LOADED');

        $file = $this->createTempDir() . '/cache.php';
        static::assertTrue($bridge->dumpCached($file));
        $content = (string) file_get_contents($file);

        static::assertStringContainsString("define('EMPTY_TRASH_DAYS', 12);", $content);
        static::assertStringNotContainsString("putenv('EMPTY_TRASH_DAYS", $content);
        static::assertStringNotContainsString("putenv('WPS_TEST_ACTUAL", $content);
        static::assertStringNotContainsString("define('WPS_TEST_", $content);
        static::assertStringContainsString("putenv('WPS_TEST_LOADED=loaded');", $content);
        static::assertStringContainsString("\$_ENV['WPS_TEST_LOADED'] = 'loaded';", $content);
        static::assertStringContainsString("\$_SERVER['WPS_TEST_LOADED'] = 'loaded';", $content);
        static::assertStringContainsString("putenv('WPS_TEST_UNREAD=unread');", $content);
    }

    #[Test]
    public function buildFromCacheDumpRestoresLoadedEnvAndCache(): void
    {
        $this->simulateLoadedVars(['WPS_TEST_LOADED' => 'loaded', 'HTTP_WPS_TEST' => 'http']);
        $_ENV['WPS_TEST_ACTUAL'] = 'actual';

        $bridge = WordPressEnvBridge::new();
        $bridge->read('WPS_TEST_ACTUAL');
        $file = $this->createTempDir() . '/cache.php';
        static::assertTrue($bridge->dumpCached($file));

        self::resetBridgeState();
        foreach (['SYMFONY_DOTENV_VARS', 'WPS_TEST_LOADED', 'HTTP_WPS_TEST'] as $name) {
            $this->unsetVar($name);
        }
        $_ENV['WPS_TEST_ACTUAL'] = 'changed after dump';
        $_ENV['WPS_TEST_NEW'] = 'new';

        $cached = WordPressEnvBridge::buildFromCacheDump($file);

        static::assertTrue($cached->hasCachedValues());
        static::assertFalse($cached->isWpSetup());
        static::assertSame(['WPS_TEST_LOADED', 'HTTP_WPS_TEST'], WordPressEnvBridge::loadedVars());
        static::assertSame('loaded', getenv('WPS_TEST_LOADED'));
        static::assertSame('loaded', $_ENV['WPS_TEST_LOADED'] ?? null);
        static::assertSame('loaded', $_SERVER['WPS_TEST_LOADED'] ?? null);
        static::assertSame('http', $_ENV['HTTP_WPS_TEST'] ?? null);
        static::assertArrayNotHasKey('HTTP_WPS_TEST', $_SERVER);
        static::assertSame('loaded', $cached->read('WPS_TEST_LOADED'));
        static::assertSame('actual', $cached->read('WPS_TEST_ACTUAL'));
        static::assertSame('new', $cached->read('WPS_TEST_NEW'));
    }

    #[Test]
    public function buildFromCacheDumpWithMissingFileHasNoCachedValues(): void
    {
        $_ENV['WPS_TEST_ACTUAL'] = 'actual';

        $bridge = WordPressEnvBridge::buildFromCacheDump($this->createTempDir() . '/nope.php');

        static::assertFalse($bridge->hasCachedValues());
        static::assertSame('actual', $bridge->read('WPS_TEST_ACTUAL'));
    }

    #[Test]
    public function dumpCachedFailsForBridgeBuiltFromCache(): void
    {
        $_ENV['WPS_TEST_ACTUAL'] = 'actual';
        $bridge = WordPressEnvBridge::new();
        $bridge->read('WPS_TEST_ACTUAL');
        $dir = $this->createTempDir();
        $bridge->dumpCached("{$dir}/cache.php");

        $cached = WordPressEnvBridge::buildFromCacheDump("{$dir}/cache.php");

        static::assertFalse($cached->dumpCached("{$dir}/cache2.php"));
        static::assertFileDoesNotExist("{$dir}/cache2.php");
    }

    #[Test]
    public function hasCachedValuesIsFalseForBridgeNotBuiltFromCache(): void
    {
        $_ENV['WPS_TEST_ACTUAL'] = 'actual';
        $bridge = WordPressEnvBridge::new();
        $bridge->read('WPS_TEST_ACTUAL');

        static::assertFalse($bridge->hasCachedValues());
    }

    #[Test]
    #[RunInSeparateProcess]
    public function setupConstantsDefinesConstantsFromEnv(): void
    {
        $_ENV['DB_NAME'] = 'wp';
        $_ENV['DB_USER'] = 'user';
        $_ENV['EMPTY_TRASH_DAYS'] = '12';
        $_ENV['FS_CHMOD_DIR'] = '0755';
        $_ENV['WP_DEBUG'] = 'not a bool';
        $_ENV['ALLOW_UNFILTERED_UPLOADS'] = 'false';
        $_ENV['WP_ENV'] = 'Dev';
        $_ENV['WPS_TEST_INT'] = '42';
        $_ENV['WPS_TEST_RAW'] = '42';
        $_ENV['WPS_TEST_BOOL'] = 'yes';
        $_ENV['WPS_TEST_BAD_TYPE'] = 'value';
        $_ENV['WPS_TEST_NOT_LISTED'] = 'value';
        $_ENV['WP_STARTER_ENV_TO_CONST'] = 'WPS_TEST_INT:INT, WPS_TEST_RAW,WPS_TEST_BOOL:bool,'
            . 'WPS_TEST_BAD_TYPE:nope,WPS_TEST_MISSING';
        define('ALLOW_UNFILTERED_UPLOADS', true);

        $bridge = WordPressEnvBridge::new();
        // Cached before setup: the custom type must apply anyway.
        static::assertSame('yes', $bridge->read('WPS_TEST_BOOL'));
        $bridge->setupConstants();

        static::assertSame('wp', constant('DB_NAME'));
        static::assertSame('user', constant('DB_USER'));
        static::assertSame(12, constant('EMPTY_TRASH_DAYS'));
        static::assertSame(0755, constant('FS_CHMOD_DIR'));
        static::assertFalse(defined('WP_DEBUG'));
        static::assertTrue(constant('ALLOW_UNFILTERED_UPLOADS'));
        static::assertSame('dev', constant('WP_ENV'));
        static::assertSame('development', constant('WP_ENVIRONMENT_TYPE'));
        static::assertSame(42, constant('WPS_TEST_INT'));
        static::assertSame('42', constant('WPS_TEST_RAW'));
        static::assertTrue(constant('WPS_TEST_BOOL'));
        static::assertSame('value', constant('WPS_TEST_BAD_TYPE'));
        static::assertFalse(defined('WPS_TEST_NOT_LISTED'));
        static::assertFalse(defined('WPS_TEST_MISSING'));
        static::assertTrue($bridge->isWpSetup());
    }

    #[Test]
    #[RunInSeparateProcess]
    public function dumpCachedAfterSetupWritesDefinedConstants(): void
    {
        $_ENV['WP_ENVIRONMENT_TYPE'] = 'Dev';
        $_ENV['WPS_TEST_INT'] = '42';
        $_ENV['WP_STARTER_ENV_TO_CONST'] = 'WPS_TEST_INT:int';

        $bridge = WordPressEnvBridge::new();
        $bridge->setupConstants();
        $file = $this->createTempDir() . '/cache.php';
        static::assertTrue($bridge->dumpCached($file));
        $content = (string) file_get_contents($file);

        static::assertFalse($bridge->isWpSetup());
        // The mapped env type, not the raw value.
        static::assertStringContainsString(
            "define('WP_ENVIRONMENT_TYPE', 'development');",
            $content
        );
        static::assertStringContainsString("define('WPS_TEST_INT', 42);", $content);
    }

    /**
     * @return iterable<string, array{mixed, mixed, mixed}>
     */
    public static function knownVarsProvider(): iterable
    {
        yield 'bool' => ['WP_DEBUG', 'true', true];
        yield 'invalid bool' => ['WP_DEBUG', 'maybe', null];
        yield 'int' => ['EMPTY_TRASH_DAYS', '12', 12];
        yield 'float' => ['PCLZIP_TEMPORARY_FILE_RATIO', '0.5', 0.5];
        yield 'octal mod' => ['FS_CHMOD_FILE', '0644', 0644];
        yield 'int or bool as int' => ['WP_POST_REVISIONS', '5', 5];
        yield 'int or bool as bool' => ['WP_POST_REVISIONS', 'false', false];
        yield 'string or bool as string' => ['WP_DEBUG_LOG', '/logs/debug.log', '/logs/debug.log'];
        yield 'string or bool as bool' => ['WP_DEBUG_LOG', 'on', true];
        yield 'raw string' => ['DB_PASSWORD', 'a\'b"c\\d$1&<e>', 'a\'b"c\\d$1&<e>'];
        yield 'string' => ['DB_NAME', 'wordpress', 'wordpress'];
        yield 'host' => ['DB_HOST', 'db.example.com', 'db.example.com'];
        yield 'url' => ['WP_HOME', 'https://example.com/?a&b', 'https://example.com/?a&b'];
        yield 'table prefix' => ['DB_TABLE_PREFIX', 'my-prefix_', 'myprefix_'];
        yield 'wp starter bool' => ['WPDB_EXISTS', 'yes', true];
        yield 'env type is not lowercased' => ['WP_ENV', 'Staging', 'Staging'];
        yield 'unfiltered constant' => ['SUNRISE', 'on', 'on'];
        yield 'unknown var' => ['WPS_TEST_CUSTOM', 'true', 'true'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function httpVarNameProvider(): iterable
    {
        yield 'uppercase' => ['HTTP_WPS_TEST_NEW'];
        yield 'lowercase' => ['http_wps_test_new'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function loadedVarsSourceProvider(): iterable
    {
        yield 'env superglobal' => ['env'];
        yield 'server superglobal' => ['server'];
        yield 'getenv' => ['getenv'];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function envTypeProvider(): iterable
    {
        yield 'default' => [[], 'production'];
        yield 'WP_ENV lowercased' => [['WP_ENV' => 'Dev'], 'dev'];
        yield 'WP_ENV wins' => [
            ['WP_ENV' => 'one', 'WORDPRESS_ENV' => 'two', 'WP_ENVIRONMENT_TYPE' => 'three'],
            'one',
        ];
        yield 'WORDPRESS_ENV wins over WP_ENVIRONMENT_TYPE' => [
            ['WORDPRESS_ENV' => 'two', 'WP_ENVIRONMENT_TYPE' => 'three'],
            'two',
        ];
        yield 'WP_ENVIRONMENT_TYPE' => [['WP_ENVIRONMENT_TYPE' => 'QA'], 'qa'];
        yield 'empty values skipped' => [['WP_ENV' => '', 'WORDPRESS_ENV' => 'Live'], 'live'];
        yield 'unmapped value kept' => [['WP_ENV' => 'Something_Custom'], 'something_custom'];
    }

    /**
     * @return iterable<string, array{string, string|null, string}>
     */
    public static function wpEnvTypeProvider(): iterable
    {
        yield 'local' => ['local', null, 'local'];
        yield 'production' => ['production', null, 'production'];
        yield 'alias dev' => ['dev', null, 'development'];
        yield 'alias preprod' => ['preprod', null, 'staging'];
        yield 'alias uat' => ['uat', null, 'staging'];
        yield 'alias live' => ['live', null, 'production'];
        yield 'alias at start' => ['preprod-us-1', null, 'staging'];
        yield 'alias at end' => ['my.production', null, 'production'];
        yield 'alias in the middle' => ['my_dev_one', null, 'development'];
        yield 'alias glued to other letters' => ['my_devone', null, 'production'];
        yield 'unmappable' => ['something_very_custom', null, 'production'];
        yield 'WP_ENVIRONMENT_TYPE wins' => ['this_cant_be_mapped', 'DEV', 'development'];
        yield 'WP_ENVIRONMENT_TYPE unmappable' => ['dev', 'custom', 'production'];
        yield 'empty WP_ENVIRONMENT_TYPE ignored' => ['staging', '', 'staging'];
    }

    /**
     * @param array<string, string> $vars
     */
    private function simulateLoadedVars(array $vars): void
    {
        $_ENV['SYMFONY_DOTENV_VARS'] = implode(',', array_keys($vars));
        foreach ($vars as $name => $value) {
            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
            if (!str_starts_with(strtoupper($name), 'HTTP_')) {
                $_SERVER[$name] = $value;
            }
        }
        WordPressEnvBridge::loadedVars();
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
