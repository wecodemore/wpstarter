<?php

/**
 * A project that resembles a container platform project, with no env files:
 *
 * - All env vars are in the actual environment (`environment.env`), including WPSTARTER_ENV_LOADED,
 *   which tells WP Starter not to load env files
 * - An .env.develop file exists, as a decoy: it must be ignored
 * - There is no `WP_HOME`: WP Starter must calculate it from each request
 * - WordPress is not a Composer package (`"require-wp": false`)
 * - WordPress themes and plugins are moved to the content folder (`"move-content": true`)
 * - The `.env.example` is copied from a custom file
 * - Tables are checked with mysqlcheck (`"db-check": "health"`)
 *
 * We test:
 *
 * - Env vars from the environment become constants, and env files are ignored
 * - URLs follow the host of the request
 * - Default themes and plugins are moved, and WordPress finds them
 * - Debug settings of a "development" environment
 * - The database check passes
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\EndToEnd;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Actual environment: no env files, no WP_HOME, WordPress not installed by Composer')]
final class ActualEnvironmentTest extends EndToEndTestCase
{
    protected const HOST = 'actual-env.e2e';

    private static string $installOutput;

    /** @var list<string> */
    private static array $coreThemes;

    /** @var list<string> */
    private static array $corePlugins;

    /**
     * @return string
     */
    public static function targetScenario(): string
    {
        return 'actual-environment';
    }

    /**
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        self::createProject();
        self::assertCommandSucceedWithOutput(
            'mkdir public && wp core download --path=public/wordpress'
        );
        $coreContent = self::SITE . '/public/wordpress/wp-content';
        self::$coreThemes = array_map('basename', glob("{$coreContent}/themes/*", GLOB_ONLYDIR));
        self::$corePlugins = array_map('basename', glob("{$coreContent}/plugins/*"));
        self::$installOutput = self::composerInstall();
        self::installWordPress('Actual Environment Site');
        self::startWebServer(self::SITE . '/public');
    }

    #[Test]
    #[TestDox('"db-check": "health": the database is checked with mysqlcheck')]
    public function databaseIsChecked(): void
    {
        self::assertMatchesRegularExpression('/database.+?ok/i', self::$installOutput);
    }

    #[Test]
    #[TestDox('wp-config.php, index.php and wp-cli.yml are generated')]
    public function filesAreGenerated(): void
    {
        self::assertFileExists(self::SITE . '/wp-config.php');
        self::assertFileContains('WP_STARTER_WP_CONFIG_PATH', self::SITE . '/public/wp-config.php');
        self::assertFileContains('/wordpress/index.php', self::SITE . '/public/index.php');
        self::assertMatchesRegularExpression(
            '~^path:\s*public/wordpress/?\s*$~m',
            (string) file_get_contents(self::SITE . '/wp-cli.yml')
        );
    }

    #[Test]
    #[TestDox('No .gitignore, because this is not a Git repository')]
    public function gitignoreIsNotCreated(): void
    {
        self::assertFileDoesNotExist(self::SITE . '/.gitignore');
    }

    #[Test]
    #[TestDox('.env.example is a copy of the custom file')]
    public function envExampleIsCopied(): void
    {
        self::assertFileEquals(self::SITE . '/resources/env.example', self::SITE . '/.env.example');
    }

    #[Test]
    #[TestDox('themes and plugins shipped with WordPress are in the content folder')]
    public function contentIsMoved(): void
    {
        self::assertNotEmpty(self::$coreThemes);
        foreach (self::$coreThemes as $theme) {
            self::assertDirectoryExists(self::SITE . "/public/wp-content/themes/{$theme}");
        }
        foreach (self::$corePlugins as $plugin) {
            self::assertFileExists(self::SITE . "/public/wp-content/plugins/{$plugin}");
        }
        self::assertSame([], glob(self::SITE . '/public/wordpress/wp-content/*'));
        self::assertEqualsCanonicalizing(
            self::$coreThemes,
            self::evaluatePhpInWpCli('array_keys(wp_get_themes())')
        );
    }

    #[Test]
    #[TestDox('Env vars in the actual environment become constants')]
    public function constants(): void
    {
        self::assertConstantsInWpCli([
            'DISALLOW_FILE_MODS' => true,
            'E2E_ACTUAL_ONLY' => 'from-actual-env',
        ]);
    }

    #[Test]
    #[TestDox('env files are ignored')]
    public function envFilesAreIgnored(): void
    {
        self::assertNull(self::evaluatePhpInWpCli('wpstarter_getenv("E2E_DECOY")'));
        self::assertFalse(self::evaluatePhpInWpCli('getenv("E2E_DECOY")'));
        self::assertConstantsInWpCli(['WP_POST_REVISIONS' => true]);
    }

    #[Test]
    #[TestDox('develop.php is still loaded')]
    public function environmentPhpFileIsLoaded(): void
    {
        self::assertConstantsInWpCli(['E2E_ENV_PHP_FILE' => 'develop.php']);
    }

    #[Test]
    #[TestDox('The environment "develop" is "development" for WordPress')]
    public function developmentEnvironment(): void
    {
        self::assertConstantsInWpCli([
            'WP_ENV' => 'develop',
            'WP_ENVIRONMENT_TYPE' => 'development',
            'WP_DEBUG' => true,
            'WP_DEBUG_DISPLAY' => true,
            'WP_DEBUG_LOG' => false,
            'SAVEQUERIES' => true,
            'SCRIPT_DEBUG' => true,
            'WP_DISABLE_FATAL_ERROR_HANDLER' => true,
        ]);
        self::assertSame('development', self::evaluatePhpInWpCli('wp_get_environment_type()'));
        self::assertSame('', self::evaluatePhpInWpCli('wp_get_development_mode()'));
    }

    #[Test]
    #[TestDox('WordPress uses the paths of the project')]
    public function paths(): void
    {
        self::assertSame(
            self::SITE . '/public/wordpress',
            self::evaluatePhpInWpCli('realpath(ABSPATH)')
        );
        self::assertSame(
            self::SITE . '/public/wp-content',
            self::evaluatePhpInWpCli('realpath(WP_CONTENT_DIR)')
        );
        self::assertSame(
            self::SITE,
            self::evaluatePhpInWpCli('realpath(WPSTARTER_PATH)')
        );
        self::assertSame(
            self::SITE,
            self::evaluatePhpInWpCli('realpath(WPSTARTER_ENV_PATH)')
        );
    }

    #[Test]
    #[TestDox('The front page works')]
    public function frontPage(): void
    {
        $response = self::executeWebRequest('/');

        self::assertSame(200, $response->getStatusCode());

        self::assertMatchesRegularExpression(
            '~<title>[^<]*Actual Environment Site~',
            $response->getContent()
        );

        self::assertStringContainsString('http://actual-env.e2e/', $response->getContent());
    }

    #[Test]
    #[TestDox('URLs are resolved correctly from request host with cached env')]
    public function urlsFollowRequestWhenCached(): void
    {
        self::assertCommandSucceedWithOutput('rm -f .env.cached.php');
        self::executeWebRequest('/')->getContent();
        self::assertFileExists(self::SITE . '/.env.cached.php');

        $otherServer = self::startPhpServer('other-host.e2e:8080', self::SITE . '/public');
        self::assertSame(
            [
                'http://other-host.e2e:8080',
                'http://other-host.e2e:8080/wordpress',
                'http://other-host.e2e:8080/wp-content',
            ],
            self::evaluatePhpInWebRequest(
                '[home_url(), site_url(), WP_CONTENT_URL]',
                host: 'other-host.e2e:8080'
            )
        );
        $otherServer->stop();

        self::assertConstantsInWebRequest([
            'E2E_ACTUAL_ONLY' => 'from-actual-env',
            'WP_ENVIRONMENT_TYPE' => 'development',
        ]);
    }
}
