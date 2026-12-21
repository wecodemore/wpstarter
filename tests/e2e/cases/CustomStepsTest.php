<?php

/**
 * A project that extends WP Starter with its own steps and scripts:
 *
 * - Configuration is in `config/wpstarter.json`, and `./wpstarter.json` overrides part of it
 * - New steps: `e2e-htaccess` and `e2e-section-editor` (which edits `wp-config.php`)
 * - A step replacing the default "index" step
 * - Steps that must not run: `e2e-skipped` (in "skip-steps"),` e2e-not-allowed` (its `allowed()` is
 * false), `e2e-halted` (stopped by a script), `e2e-command-only` (in "command-steps")
 * - `e2e-extension` is a step from a package of type "wpstarter-extension"
 * - `e2e-runtime-added` is a step that the "pre-wpstarter" script adds
 * - Scripts before and after some of the steps
 * - The environment is "local", with env vars in `.env` and `.env.local`
 *
 * We test:
 *
 * - Which of the two configuration files wins
 * - Which steps run, in which order, and that custom steps can create and edit files
 * - When scripts run, what they receive, and how they can stop a step or other scripts
 * - Debug settings of a "local" environment, where env is never cached
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\EndToEnd;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Custom steps: steps and scripts from the project and from an extension package')]
final class CustomStepsTest extends EndToEndTestCase
{
    protected const HOST = 'custom-steps.e2e';

    private const STEPS_LOG = self::SITE . '/e2e-log/events.jsonl';

    private static string $installOutput;

    /** @var list<array<string, mixed>> */
    private static array $installLog;

    /**
     * @return string
     */
    public static function targetScenario(): string
    {
        return 'custom-steps';
    }

    /**
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        self::createProject();
        self::$installOutput = self::composerInstall();
        self::$installLog = self::stepsLog();
        self::installWordPress('Custom Steps Site');
        self::startWebServer(self::SITE . '/web');
    }

    #[Test]
    #[TestDox('./wpstarter.json overrides the file set in composer.json')]
    public function rootConfigFileWins(): void
    {
        // config/wpstarter.json skips the step that creates this file, ./wpstarter.json does not.
        self::assertFileExists(self::SITE . '/wp-cli.yml');
        // "autoload" in config/wpstarter.json is a missing file: without the one in
        // ./wpstarter.json no custom step could run.
        self::assertContains('e2e-htaccess', self::stepsInLog(self::$installLog));
    }

    #[Test]
    #[TestDox('composer install runs and skips expected steps')]
    public function customStepsRun(): void
    {
        self::assertSame(
            ['index', 'e2e-htaccess', 'e2e-section-editor', 'e2e-extension', 'e2e-runtime-added'],
            self::stepsInLog(self::$installLog)
        );
    }

    #[Test]
    #[TestDox('A custom step can create a file')]
    public function customStepCreatesFile(): void
    {
        self::assertFileExists(self::SITE . '/web/.htaccess');
        self::assertMatchesRegularExpression(
            '~^RewriteRule .+ (\./)?wp/\$1 \[L\]$~m',
            file_get_contents(self::SITE . '/web/.htaccess')
        );
    }

    #[Test]
    #[TestDox('A custom step replaces the default step with the same name')]
    public function customStepReplacesDefaultStep(): void
    {
        self::assertFileContains('e2e custom index step', self::SITE . '/web/index.php');
    }

    #[Test]
    #[TestDox('A step in "command-steps" runs when selected via command')]
    public function commandStep(): void
    {
        file_put_contents(self::STEPS_LOG, '');

        self::assertCommandSucceedWithOutput('composer wpstarter e2e-command-only');

        // The "pre-wpstarter" script always adds 'e2e-runtime-added'
        self::assertSame(
            ['e2e-command-only', 'e2e-runtime-added'],
            self::stepsInLog(self::stepsLog())
        );
        self::assertSame(
            ['command'],
            array_unique(array_column(self::stepsLog(), 'mode'))
        );
    }

    #[Test]
    #[TestDox('A custom step modify wp-config.php sections once even if it runs again')]
    public function customStepEditsWpConfig(): void
    {
        self::assertCommandSucceedWithOutput('composer wpstarter e2e-section-editor');
        self::assertCommandSucceedWithOutput('composer wpstarter e2e-section-editor');

        self::assertSame(
            1,
            substr_count(
                (string) file_get_contents(self::SITE . '/wp-config.php'),
                "define('E2E_SECTION_APPENDED', true);"
            )
        );
        self::assertConstantsInWpCli([
            'E2E_SECTION_APPENDED' => true,
            'AUTH_KEY' => 'e2e-auth-key-from-section-editor',
        ]);

        self::assertConstantsInWebRequest(['E2E_SECTION_APPENDED' => true]);
    }

    #[Test]
    #[TestDox('"pre-wpstarter" runs before anything else, "post-wpstarter" after')]
    public function wpStarterScripts(): void
    {
        $first = self::$installLog[0];
        $last = self::$installLog[array_key_last(self::$installLog)];

        self::assertSame('preWpStarter', $first['name']);
        self::assertTrue($first['is_steps_runner']);
        self::assertSame('afterWpStarter', $last['name']);
        self::assertTrue($last['is_steps_runner']);
        // 2 is Step::SUCCESS, but interface is not loaded here
        self::assertSame(2, $last['result']);
    }

    #[Test]
    #[TestDox('"pre-" and "post-" scripts run once, before and after the step, with its result')]
    public function scriptsBeforeAndAfterStep(): void
    {
        self::assertSame(
            // 4 is Step::NONE, 2 is Step::SUCCESS, but interface is not loaded here
            [['pre', 4], ['post', 2]],
            self::scriptsInLog('wpconfig')
        );
    }

    #[Test]
    #[TestDox('A "pre-" script can halt the step and the other scripts of the step')]
    public function scriptHaltsStep(): void
    {
        // 4 is Step::NONE, but interface is not loaded here
        self::assertSame([['haltStep', 4]], self::scriptsInLog('e2e-halted'));
        self::assertNotContains('e2e-halted', self::stepsInLog(self::$installLog));
    }

    #[Test]
    #[TestDox('A "pre-" script can only stop the other "pre-" scripts')]
    public function scriptStopsOtherScripts(): void
    {
        self::assertSame(
            // 4 is Step::NONE, 2 is Step::SUCCESS, but interface is not loaded here
            [['stopPropagation', 4], ['post', 2]],
            self::scriptsInLog('e2e-htaccess')
        );

        self::assertContains('e2e-htaccess', self::stepsInLog(self::$installLog));
    }

    #[Test]
    #[TestDox('Scripts of a step that is not allowed do not run')]
    public function scriptsOfNotAllowedStep(): void
    {
        self::assertSame([], self::scriptsInLog('e2e-not-allowed'));
    }

    #[Test]
    #[TestDox('A script with the old name of a step runs, with a deprecation notice')]
    public function deprecatedScriptName(): void
    {
        // 2 is Step::SUCCESS, but interface is not loaded here
        self::assertSame([['post', 2]], self::scriptsInLog('wpcliconfig'));
        self::assertMatchesRegularExpression(
            '~post-build-wpcliconfig.+?deprecated~i',
            self::$installOutput
        );
    }

    #[Test]
    #[TestDox('The local environment turns on debug and development settings')]
    public function localEnvironment(): void
    {
        self::assertConstantsInWpCli([
            'WP_ENV' => 'local',
            'WP_ENVIRONMENT_TYPE' => 'local',
            'WP_LOCAL_DEV' => true,
            'WP_DEVELOPMENT_MODE' => 'all',
            'WP_DEBUG' => true,
            'WP_DEBUG_DISPLAY' => true,
            'WP_DEBUG_LOG' => false,
            'SAVEQUERIES' => true,
            'SCRIPT_DEBUG' => true,
            'WP_DISABLE_FATAL_ERROR_HANDLER' => true,
        ]);
        self::assertSame('all', self::evaluatePhpInWpCli('wp_get_development_mode()'));
        self::assertConstantsInWebRequest(['WP_DEVELOPMENT_MODE' => 'all']);
    }

    #[Test]
    #[TestDox('.env.local is loaded, because the environment is "local"')]
    public function environmentEnvFileIsLoaded(): void
    {
        self::assertSame(
            'loaded',
            self::evaluatePhpInWpCli('wpstarter_getenv("E2E_LOCAL_ENV_FILE")')
        );
    }

    #[Test]
    #[TestDox('In the local environment neither WP-CLI nor web requests create the env cache')]
    public function envIsNotCached(): void
    {
        self::assertCommandSucceedWithOutput('wp option get home');
        self::executeWebRequest('/')->getContent();

        self::assertFileDoesNotExist(self::SITE . '/.env.cached.php');
    }

    #[Test]
    #[TestDox('WordPress works, with the paths and URLs of the project')]
    public function wordPressWorks(): void
    {
        self::assertSame(
            self::SITE . '/web/wp',
            self::evaluatePhpInWpCli('realpath(ABSPATH)')
        );

        self::assertSame(
            self::SITE . '/web/wp-content',
            self::evaluatePhpInWpCli('realpath(WP_CONTENT_DIR)')
        );

        self::assertConstantsInWpCli([
            'WP_SITEURL' => 'http://custom-steps.e2e/wp',
            'WP_CONTENT_URL' => 'http://custom-steps.e2e/wp-content',
        ]);

        self::assertSame(200, self::executeWebRequest('/')->getStatusCode());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function stepsLog(): array
    {
        return array_map(
            static fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
            file(self::STEPS_LOG, FILE_IGNORE_NEW_LINES)
        );
    }

    /**
     * @param list<array<string, mixed>> $log
     * @return list<string>
     */
    private static function stepsInLog(array $log): array
    {
        $steps = array_filter($log, static fn (array $entry): bool => $entry['type'] === 'step');

        return array_column($steps, 'name');
    }

    /**
     * @return list<array{string, int}>
     */
    private static function scriptsInLog(string $step): array
    {
        $scripts = array_filter(
            self::$installLog,
            static function (array $entry) use ($step): bool {
                return ($entry['type'] === 'script') && ($entry['step'] === $step);
            }
        );

        return array_map(
            static function (array $entry): array {
                return [$entry['name'], $entry['result']];
            },
            array_values($scripts)
        );
    }
}
