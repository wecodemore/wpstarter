<?php

/**
 * A project that moves and customizes everything it can, via `wpstarter.json`:
 *
 * - The webroot is `./public`, with WordPress in `./public/wp` and content in `./public/content`
 * - Env vars are in `env/settings.env` and `env/settings.env.preprod`, but `WP_POST_REVISIONS` is
 *   also set in the actual environment (`environment.env`)
 * - The environment is "preprod", a custom name that WP Starter maps to WordPress' "staging"
 * - PHP files with configuration are in `./config`
 * - `index.php` is built from a custom template
 * - Plugins, themes, etc. under development are symlinked from `./dev-content`
 * - Dropins and MU plugins come from packages, plus one dropin from a local file
 * - The env cache is off, and `wp-cli.yml`, which exists already, must not be overwritten
 *
 * We test:
 *
 * - Generated files are in the right place, custom template and existing files are respected
 * - Paths, URLs and table prefix WordPress ends up with
 * - Which env file or PHP file wins, and the debug settings of a "staging" environment
 * - MU plugins, dropins and development content are published, and WordPress loads them
 * - HTTPs detection behind a proxy, and other settings that only exist as env vars
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\EndToEnd;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Custom layout: webroot in ./public, everything customized in wpstarter.json')]
final class CustomLayoutTest extends EndToEndTestCase
{
    protected const HOST = 'custom-layout.e2e';

    private const CONTENT = self::SITE . '/public/content';

    /**
     * @return string
     */
    public static function targetScenario(): string
    {
        return 'custom-layout';
    }

    /**
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        self::createProject();
        self::assertCommandSucceedWithOutput('git init');
        file_put_contents(
            self::SITE . '/wp-cli.yml',
            "# Written by " . __CLASS__ . "\npath: public/wp\n"
        );
        self::composerInstall();
        self::installWordPress('Custom Layout Site');
        self::assertCommandSucceedWithOutput('wp theme activate e2e-dev-theme');
        self::startWebServer(self::SITE . '/public');
    }

    #[Test]
    #[TestDox('wp-config.php is in the project root, and a file that loads it is in the webroot')]
    public function wpConfigIsOutsideWebroot(): void
    {
        self::assertFileExists(self::SITE . '/wp-config.php');
        self::assertFileContains('WP_STARTER_WP_CONFIG_PATH', self::SITE . '/public/wp-config.php');
    }

    #[Test]
    #[TestDox('index.php is built from the custom template')]
    public function indexIsBuiltFromCustomTemplate(): void
    {
        self::assertFileContains('custom index.php template', self::SITE . '/public/index.php');
        self::assertFileContains('/wp/index.php', self::SITE . '/public/index.php');
        self::assertFileNotContains('{{{', self::SITE . '/public/index.php');
    }

    #[Test]
    #[TestDox('the existing wp-cli.yml is kept because of prevent-overwrite')]
    public function existingFileIsKept(): void
    {
        self::assertFileContains('Written by ' . __CLASS__, self::SITE . '/wp-cli.yml');
    }

    #[Test]
    #[TestDox('"skip-steps": no .gitignore, even if this is a Git repository')]
    public function gitignoreIsNotCreated(): void
    {
        self::assertFileDoesNotExist(self::SITE . '/.gitignore');
    }

    #[Test]
    #[TestDox('No .env.example, because there is an env file')]
    public function envExampleIsNotCreated(): void
    {
        self::assertFileDoesNotExist(self::SITE . '/env/.env.example');
    }

    #[Test]
    #[TestDox('WordPress uses the paths of the project')]
    public function paths(): void
    {
        self::assertSame(
            self::SITE . '/public/wp',
            self::evaluatePhpInWpCli('realpath(ABSPATH)')
        );
        self::assertSame(
            self::CONTENT,
            self::evaluatePhpInWpCli('realpath(WP_CONTENT_DIR)')
        );
        self::assertSame(
            self::SITE,
            self::evaluatePhpInWpCli('realpath(WPSTARTER_PATH)')
        );
        self::assertSame(
            self::SITE . '/env',
            self::evaluatePhpInWpCli('realpath(WPSTARTER_ENV_PATH)')
        );
    }

    #[Test]
    #[TestDox('URLs do not include the "public" folder')]
    public function urls(): void
    {
        self::assertConstantsInWpCli([
            'WP_SITEURL' => 'http://custom-layout.e2e/wp',
            'WP_CONTENT_URL' => 'http://custom-layout.e2e/content',
        ]);
        self::assertSame(
            'http://custom-layout.e2e',
            self::evaluatePhpInWpCli('home_url()')
        );
        self::assertSame(
            'http://custom-layout.e2e/content',
            self::evaluatePhpInWpCli('content_url()')
        );
    }

    #[Test]
    #[TestDox('DB_TABLE_PREFIX sets the prefix of tables, and DB_HOST can have a port')]
    public function database(): void
    {
        self::assertConstantsInWpCli(['DB_HOST' => 'db:3306']);
        self::assertSame(
            'e2e_',
            self::evaluatePhpInWpCli('$GLOBALS["wpdb"]->prefix')
        );
        self::assertSame(
            'e2e_options',
            self::evaluatePhpInWpCli(
                '$GLOBALS["wpdb"]->get_var("SHOW TABLES LIKE \'e2e_options\'")'
            )
        );
    }

    #[Test]
    #[TestDox('The custom environment "preprod" is "staging" for WordPress')]
    public function customEnvironment(): void
    {
        self::assertConstantsInWpCli([
            'WP_ENV' => 'preprod',
            'WP_ENVIRONMENT_TYPE' => 'staging',
            'WP_DEBUG' => true,
            'WP_DEBUG_DISPLAY' => false,
            'WP_DEBUG_LOG' => true,
            'SCRIPT_DEBUG' => true,
            'SAVEQUERIES' => false,
        ]);
        self::assertSame('staging', self::evaluatePhpInWpCli('wp_get_environment_type()'));
    }

    #[Test]
    #[TestDox('settings.env.preprod overrides settings.env')]
    public function environmentEnvFileOverridesMainEnvFile(): void
    {
        self::assertSame(
            'preprod-file',
            self::evaluatePhpInWpCli('wpstarter_getenv("E2E_OVERRIDDEN")')
        );
        self::assertConstantsInWpCli(['DISABLE_WP_CRON' => true]);
    }

    #[Test]
    #[TestDox('The actual environment overrides env files')]
    public function actualEnvironmentOverridesEnvFiles(): void
    {
        self::assertConstantsInWpCli(['WP_POST_REVISIONS' => 7]);
        self::assertConstantsInWebRequest(['WP_POST_REVISIONS' => 7]);
    }

    #[Test]
    #[TestDox('preprod.php is loaded from folder set in "env-bootstrap-dir"')]
    public function environmentPhpFileIsLoaded(): void
    {
        self::assertConstantsInWpCli(['E2E_ENV_PHP_FILE' => 'preprod.php']);
    }

    #[Test]
    #[TestDox('"early-hook-file": is loaded after preprod.php, and can add hooks')]
    public function earlyHooksFileIsLoaded(): void
    {
        self::assertConstantsInWpCli([
            'E2E_EARLY_HOOKS_LOADED' => true,
            'E2E_EARLY_HOOKS_AFTER_ENV_PHP' => true,
        ]);
        self::assertSame(
            'Set by the early hooks file',
            self::evaluatePhpInWpCli('get_bloginfo("description")')
        );
        self::assertConstantsInWebRequest(['E2E_EARLY_HOOKS_LOADED' => true]);
    }

    #[Test]
    #[TestDox('WP_ADMIN_COLOR forces the admin color scheme')]
    public function adminColor(): void
    {
        self::assertSame(
            'ectoplasm',
            self::evaluatePhpInWpCli('get_user_option("admin_color", 1)')
        );
    }

    #[Test]
    #[TestDox('MU plugins in packages are loaded')]
    public function muPluginsAreLoaded(): void
    {
        $loader = self::CONTENT . '/mu-plugins/wpstarter-mu-loader.php';

        self::assertFileContains('mu-bundle/first.php', $loader);
        self::assertFileContains('mu-bundle/second.php', $loader);
        self::assertFileContains('mu-single/single.php', $loader);
        self::assertFileNotContains('helper.php', $loader);
        self::assertConstantsInWpCli([
            'E2E_MU_BUNDLE_FIRST' => true,
            'E2E_MU_BUNDLE_SECOND' => true,
            'E2E_MU_SINGLE' => true,
            'E2E_MU_BUNDLE_HELPER' => '(not defined)',
        ]);
    }

    #[Test]
    #[TestDox('A dropin in a package is copied')]
    public function dropinFromPackage(): void
    {
        self::assertDirectoryExists(self::SITE . '/vendor/wpstarter-e2e/install-dropin');
        self::assertIsNotSymlink(self::CONTENT . '/install.php');
        self::assertSame('used', self::evaluatePhpInWpCli('get_option("e2e_install_dropin")'));
    }

    #[Test]
    #[TestDox('A dropin is copied from a local file with another name')]
    public function dropinFromLocalFile(): void
    {
        self::assertIsNotSymlink(self::CONTENT . '/db-error.php');
        self::assertFileEquals(
            self::SITE . '/resources/custom-db-error.php',
            self::CONTENT . '/db-error.php'
        );
    }

    #[Test]
    #[TestDox('WordPress recognizes dropins from package, local file and development content')]
    public function dropinsAreRecognized(): void
    {
        self::assertSame(
            'db-error.php install.php maintenance.php',
            self::assertCommandSucceedWithOutput('wp plugin list --status=dropin --field=name')
        );
    }

    #[Test]
    #[TestDox('development content is symlinked in the content folder')]
    public function developmentContentIsLinked(): void
    {
        self::assertIsSymlink(self::CONTENT . '/plugins/e2e-dev-plugin');
        self::assertIsSymlink(self::CONTENT . '/themes/e2e-dev-theme');
        self::assertIsSymlink(self::CONTENT . '/mu-plugins/e2e-dev-mu.php');
        self::assertIsSymlink(self::CONTENT . '/languages/e2e-dev-plugin-it_IT.mo');
        self::assertIsSymlink(self::CONTENT . '/maintenance.php');
    }

    #[Test]
    #[TestDox('WordPress can use the plugin, MU plugin and theme in development content')]
    public function developmentContentWorks(): void
    {
        self::assertCommandSucceedWithOutput('wp plugin activate e2e-dev-plugin');
        self::assertCommandSucceedWithOutput('wp plugin is-active e2e-dev-plugin');
        self::assertConstantsInWpCli(['E2E_DEV_MU_PLUGIN_LOADED' => true]);
        self::assertStringContainsString(
            'E2E Dev Theme',
            self::executeWebRequest('/')->getContent()
        );
    }

    #[Test]
    #[TestDox('The front page works')]
    public function frontPage(): void
    {
        $response = self::executeWebRequest('/');

        self::assertSame(200, $response->getStatusCode());
        self::assertMatchesRegularExpression(
            '~<title>[^<]*Custom Layout Site~',
            $response->getContent()
        );
    }

    #[Test]
    #[TestDox('WP_FORCE_SSL_FORWARDED_PROTO: a request is HTTPS if the proxy says so')]
    public function httpsBehindProxy(): void
    {
        $https = '[is_ssl(), $_SERVER["HTTPS"] ?? null]';

        self::assertSame(
            [false, null],
            self::evaluatePhpInWebRequest($https)
        );
        self::assertSame(
            [true, 'on'],
            self::evaluatePhpInWebRequest($https, ['X-Forwarded-Proto' => 'https'])
        );
    }

    #[Test]
    #[TestDox('Neither WP-CLI nor web requests create the env cache because disabled')]
    public function envCacheIsDisabled(): void
    {
        self::assertCommandSucceedWithOutput('wp option get home');
        self::executeWebRequest('/')->getContent();

        self::assertFileDoesNotExist(self::SITE . '/env/.env.cached.php');
    }
}
