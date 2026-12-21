<?php

/**
 * A single site installation that is converted into a multisite only by changing env vars, as one
 * would do in a real WP Starter project:
 *
 * 1. WP-CLI creates the network tables, without changing `wp-config.php`
 * 2. We add the multisite env vars to the env file
 * 3. We flush the env cache
 * 4. We create a second site
 *
 * `sunrise.php`, a MU plugin, and the theme come from packages.
 *
 * We test:
 *
 * - Env vars are enough to enable multisite
 * - Each site has its own URL, name and pages, even if WP Starter defines `WP_HOME`
 * - `WP_DEFAULT_THEME` is used for every site
 * - `sunrise.php` and the MU plugin are published, and WordPress loads them
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\EndToEnd;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Multisite: a network with 2 sites, enabled via env vars')]
final class MultisiteTest extends EndToEndTestCase
{
    protected const HOST = 'multisite.e2e';

    /**
     * @return string
     */
    public static function targetScenario(): string
    {
        return 'multisite';
    }

    /**
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        self::createProject();
        self::composerInstall();

        self::assertCommandSucceedWithOutput(
            'wp core multisite-install --url=http://multisite.e2e --base=/ --title="Main Site"'
            . ' --admin_user=admin --admin_password=admin --admin_email=admin@example.com'
            . ' --skip-email --skip-config'
        );

        // WordPress saved WP_SITEURL (http://multisite.e2e/wp) as home URL too.
        // `wp option update` does not work: it compares the new value with WP_HOME, and do nothing
        self::assertCommandSucceedWithOutput(
            'wp db query "'
            . 'UPDATE wp_options'
            . " SET option_value='http://multisite.e2e'"
            . " WHERE option_name='home'"
            . '"'
        );

        $envVars = [
            'MULTISITE=true',
            'SUBDOMAIN_INSTALL=false',
            'DOMAIN_CURRENT_SITE=multisite.e2e',
            'PATH_CURRENT_SITE=/',
            'SITE_ID_CURRENT_SITE=1',
            'BLOG_ID_CURRENT_SITE=1',
            'SUNRISE=on',
        ];
        file_put_contents(
            self::SITE . '/site.env',
            "\n" . implode("\n", $envVars) . "\n",
            FILE_APPEND
        );
        self::assertFileExists(self::SITE . '/.env.cached.php');
        self::assertCommandSucceedWithOutput('composer wpstarter flush-env-cache');
        self::assertCommandSucceedWithOutput(
            'wp site create --slug=second --title="Second Site" --email=admin@example.com'
        );
        self::startWebServer();
    }

    #[Test]
    #[TestDox('Multisite constants are defined from env vars')]
    public function multisiteConstants(): void
    {
        self::assertTrue(self::evaluatePhpInWpCli('is_multisite()'));
        self::assertConstantsInWpCli([
            'WP_ALLOW_MULTISITE' => true,
            'MULTISITE' => true,
            'SUBDOMAIN_INSTALL' => false,
            'DOMAIN_CURRENT_SITE' => 'multisite.e2e',
            'PATH_CURRENT_SITE' => '/',
            'SITE_ID_CURRENT_SITE' => 1,
            'BLOG_ID_CURRENT_SITE' => 1,
            'SUNRISE' => 'on',
        ]);
        self::assertConstantsInWebRequest(['MULTISITE' => true]);
    }

    #[Test]
    #[TestDox('The env cache created after the flush has the multisite env vars')]
    public function envCacheHasMultisiteVars(): void
    {
        self::executeWebRequest('/')->getContent();

        self::assertFileContains('MULTISITE', self::SITE . '/.env.cached.php');
    }

    #[Test]
    #[TestDox('The network has 2 sites')]
    public function sites(): void
    {
        self::assertSame(
            'http://multisite.e2e/ http://multisite.e2e/second/',
            self::assertCommandSucceedWithOutput('wp site list --field=url')
        );
    }

    #[Test]
    #[TestDox('Each site has its own URL, even if the WP_HOME constant is defined')]
    public function urls(): void
    {
        self::assertConstantsInWpCli(['WP_HOME' => 'http://multisite.e2e']);
        self::assertSame(
            'http://multisite.e2e',
            self::evaluatePhpInWpCli('get_home_url(1)')
        );
        self::assertSame(
            'http://multisite.e2e/second',
            self::evaluatePhpInWpCli('get_home_url(2)')
        );
        self::assertSame(
            'http://multisite.e2e/wp-content',
            self::evaluatePhpInWpCli('content_url()')
        );
    }

    #[Test]
    #[TestDox('WP_DEFAULT_THEME is the theme of both sites')]
    public function defaultTheme(): void
    {
        self::assertDirectoryExists(self::SITE . '/wp-content/themes/e2e-ms-theme');
        self::assertConstantsInWpCli(['WP_DEFAULT_THEME' => 'e2e-ms-theme']);
        self::assertSame(
            'e2e-ms-theme',
            self::evaluatePhpInWpCli('get_blog_option(1, "stylesheet")')
        );
        self::assertSame(
            'e2e-ms-theme',
            self::evaluatePhpInWpCli('get_blog_option(2, "stylesheet")')
        );
    }

    #[Test]
    #[TestDox('sunrise.php from a package is symlinked, and WordPress loads it')]
    public function sunriseDropin(): void
    {
        self::assertIsSymlink(self::SITE . '/wp-content/sunrise.php');

        self::assertStringContainsString(
            'sunrise.php',
            self::assertCommandSucceedWithOutput('wp plugin list --status=dropin --field=name')
        );

        self::assertConstantsInWpCli(['E2E_SUNRISE_LOADED' => true]);

        self::assertConstantsInWebRequest(['E2E_SUNRISE_LOADED' => true]);
    }

    #[Test]
    #[TestDox('The MU plugin from a package is loaded')]
    public function muPlugin(): void
    {
        self::assertFileContains(
            'ms-mu/ms-mu.php',
            self::SITE . '/wp-content/mu-plugins/wpstarter-mu-loader.php'
        );
        self::assertConstantsInWpCli(['E2E_MS_MU' => true]);
    }

    #[Test]
    #[TestDox('The front page of the main site works')]
    public function mainSiteFrontPage(): void
    {
        $response = self::executeWebRequest('/');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<title>Main Site</title>', $response->getContent());
        // printed by the "ms-mu" MU plugin
        self::assertStringContainsString(
            'meta name="e2e-blog-id" content="1"',
            $response->getContent()
        );
    }

    #[Test]
    #[TestDox('The front page of the second site works')]
    public function secondSiteFrontPage(): void
    {
        $response = self::executeWebRequest('/second/');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<title>Second Site</title>', $response->getContent());
        // printed by the "ms-mu" MU plugin.
        self::assertStringContainsString(
            'meta name="e2e-blog-id" content="2"',
            $response->getContent()
        );
    }
}
