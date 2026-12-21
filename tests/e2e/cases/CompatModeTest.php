<?php

/**
 * A project that used an earlier version. That version wrote `wp-config.php` in the webroot, not in
 * the project root. When WP Starter finds one of its `wp-config.php` files there, it keeps writing
 * it there: that is "compatibility mode". Moreover:
 *
 * - Env vars are in `config/app.env` and `config/app.env.local` (`"env-dir", "env-file"`)
 * - The environment is "Local" (`WORDPRESS_ENV`), but `WP_ENVIRONMENT_TYPE` is "staging"
 * - An early hooks file turns on the env cache via filter, which is off by default in "local"
 * - `WP_HOME` is HTTPs
 * - Only one of the salts keys (`AUTH_KEY`) is in the env file
 * - The env file has values of every type WP Starter knows, and some invalid values
 *
 * We test:
 *
 * - Compatibility mode: where wp-config.php is, and which paths WP Starter uses
 * - What depends on the WP Starter environment, and what on the WordPress environment type
 * - Every type of env var, with and without env cache
 * - The filter to turn on the env cache
 * - Salts in env files are used, the others are generated
 * - WP Starter information in Site Health
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\EndToEnd;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Compatibility mode: wp-config.php stays in the webroot, as in earlier versions')]
final class CompatModeTest extends EndToEndTestCase
{
    protected const HOST = 'compat.e2e';

    private const WP_CONFIG = self::SITE . '/public/wp-config.php';
    private const ENV_CACHE = self::SITE . '/config/.env.cached.php';

    /** Constants from the env file: values have the right type, invalid ones are not defined */
    private const CONSTANTS = [
        'FS_CHMOD_DIR' => 0750,
        'WP_AUTO_UPDATE_CORE' => 'minor',
        'WP_DEBUG_LOG' => '/tmp/e2e-compat-debug.log',
        'WP_CACHE' => false,
        'EMPTY_TRASH_DAYS' => 0,
        'WP_MEMORY_LIMIT' => '256M',
        'COOKIE_DOMAIN' => 'compat.e2e',
        'E2E_IOB_NUM' => 3,
        'E2E_IOB_BOOL' => true,
        'E2E_SOB_STR' => 'hello',
        'E2E_SOB_BOOL' => false,
        'E2E_MOD' => 0640,
        'E2E_HOST' => '[::1]:3306',
        'E2E_SOCKET' => 'localhost:/var/run/mysqld/mysqld.sock',
        'E2E_URL' => 'http://example.com/ab',
        'E2E_PATH' => '/srv/data',
        'E2E_BAD_TYPE' => '<i>raw</i>',
        'E2E_BAD_HOST' => '(not defined)',
        'E2E_BAD_INT' => '(not defined)',
        'WP_ENVIRONMENT_TYPE' => 'staging',
    ];

    /**
     * @return string
     */
    public static function targetScenario(): string
    {
        return 'compat-mode';
    }

    /**
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        self::createProject();
        self::assertCommandSucceedWithOutput('mkdir public');
        file_put_contents(
            self::WP_CONFIG,
            "<?php // Earlier version, it uses WeCodeMore\\WpStarter\\Env\\WordPressEnvBridge\n"
        );
        self::composerInstall();
        self::installWordPress('Compat Mode Site');
        self::startWebServer(self::SITE . '/public');
    }

    #[Test]
    #[TestDox('wp-config.php in the webroot is replaced in place, and there is none in the root')]
    public function wpConfigIsInWebroot(): void
    {
        self::assertFileContains('WordPressEnvBridge::', self::WP_CONFIG);
        self::assertFileContains('#@@/ENV_VARIABLES', self::WP_CONFIG);
        self::assertFileNotContains('Earlier version', self::WP_CONFIG);
        self::assertFileDoesNotExist(self::SITE . '/wp-config.php');
    }

    #[Test]
    #[TestDox('index.php is generated, .env.example is not because there is an env file')]
    public function otherFiles(): void
    {
        self::assertFileContains('/wp/index.php', self::SITE . '/public/index.php');
        self::assertFileDoesNotExist(self::SITE . '/config/.env.example');
    }

    #[Test]
    #[TestDox('WordPress uses the paths of the project, and WPSTARTER_PATH is the env folder')]
    public function paths(): void
    {
        self::assertSame(
            self::SITE . '/public/wp',
            self::evaluatePhpInWpCli('realpath(ABSPATH)')
        );
        self::assertSame(
            self::SITE . '/public/wp-content',
            self::evaluatePhpInWpCli('realpath(WP_CONTENT_DIR)')
        );
        self::assertSame(
            self::SITE . '/config',
            self::evaluatePhpInWpCli('realpath(WPSTARTER_PATH)')
        );
        self::assertSame(
            self::SITE . '/config',
            self::evaluatePhpInWpCli('realpath(WPSTARTER_ENV_PATH)')
        );
    }

    #[Test]
    #[TestDox('URLs are HTTPs')]
    public function urls(): void
    {
        self::assertConstantsInWpCli([
            'WP_HOME' => 'https://compat.e2e',
            'WP_SITEURL' => 'https://compat.e2e/wp',
            'WP_CONTENT_URL' => 'https://compat.e2e/wp-content',
        ]);
        self::assertSame('https://compat.e2e', self::evaluatePhpInWpCli('home_url()'));
        self::assertSame('https://compat.e2e', self::evaluatePhpInWebRequest('home_url()'));
    }

    #[Test]
    #[TestDox('The environment is "local", and env-specific files are loaded')]
    public function environmentFilesAreLoaded(): void
    {
        self::assertConstantsInWpCli([
            'WP_ENV' => 'local',
            'E2E_ENV_PHP_FILE' => 'local.php',
            'E2E_OVERRIDDEN' => 'from-app-env-local',
            'E2E_EARLY_HOOKS_LOADED' => true,
        ]);
        self::assertSame(
            'from-app-env-local',
            self::evaluatePhpInWpCli('wpstarter_getenv("E2E_OVERRIDDEN")')
        );
        self::assertConstantsInWebRequest(['E2E_OVERRIDDEN' => 'from-app-env-local']);
    }

    #[Test]
    #[TestDox('The WP environment type is "staging": debug settings are for that, not for "local"')]
    public function wordPressEnvironmentType(): void
    {
        self::assertConstantsInWpCli([
            'WP_ENVIRONMENT_TYPE' => 'staging',
            'WP_DEBUG' => true,
            'WP_DEBUG_DISPLAY' => false,
            'SCRIPT_DEBUG' => true,
            'WP_LOCAL_DEV' => '(not defined)',
        ]);
        self::assertSame('', self::evaluatePhpInWpCli('wp_get_development_mode()'));
        self::assertSame('staging', self::evaluatePhpInWpCli('wp_get_environment_type()'));
        self::assertSame('staging', self::evaluatePhpInWebRequest('wp_get_environment_type()'));
    }

    #[Test]
    #[TestDox('A salt in the env file is used, others are generated')]
    public function salts(): void
    {
        self::assertConstantsInWpCli(['AUTH_KEY' => 'e2e-auth-key-from-env']);
        self::assertSame(64, self::evaluatePhpInWpCli('strlen(SECURE_AUTH_KEY)'));
    }

    #[Test]
    #[TestDox('Env vars of every type become the right constants, without env cache')]
    public function constantsWithoutCache(): void
    {
        self::assertCommandSucceedWithOutput('rm -f config/.env.cached.php');

        self::assertConstantsInWpCli(self::CONSTANTS);
    }

    #[Test]
    #[TestDox('Env vars of every type become the same constants, from the env cache')]
    public function constantsFromCache(): void
    {
        self::assertCommandSucceedWithOutput('rm -f config/.env.cached.php');
        self::assertCommandSucceedWithOutput('wp option get home');
        self::assertFileExists(self::ENV_CACHE);

        self::assertConstantsInWpCli(self::CONSTANTS);
        self::assertConstantsInWebRequest(self::CONSTANTS);
    }

    #[Test]
    #[TestDox('"wpstarter.skip-cache-env" filter: gets the default and the environment')]
    public function filterToEnableCache(): void
    {
        self::assertCommandSucceedWithOutput(
            'rm -f config/.env.cached.php .e2e-skip-cache-env.json'
        );
        self::assertCommandSucceedWithOutput('wp option get home');

        // This is saved by the filter in project/config/early-hooks.php
        self::assertJsonStringEqualsJsonFile(
            self::SITE . '/.e2e-skip-cache-env.json',
            '{"skip": true, "env": "local"}'
        );
        self::assertFileExists(self::ENV_CACHE);
    }

    #[Test]
    #[TestDox('Site Health has a WP Starter section with expected fields')]
    public function siteHealth(): void
    {
        $fields = self::evaluatePhpInWpCli(
            'apply_filters("debug_information", [])["wp-starter"]["fields"]'
        );

        self::assertStringContainsString('local', json_encode($fields['env-type']));
        self::assertStringContainsString('staging', json_encode($fields['wp-env-type']));
        self::assertArrayHasKey('env-cache-enabled', $fields);
        self::assertArrayHasKey('early-hooks-file', $fields);
        self::assertArrayHasKey('env-php-file', $fields);
        self::assertArrayHasKey('base-path', $fields);
        self::assertArrayHasKey('env-path', $fields);
    }
}
