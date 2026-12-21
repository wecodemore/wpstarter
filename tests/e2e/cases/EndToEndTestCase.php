<?php

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\EndToEnd;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\ResponseInterface;

abstract class EndToEndTestCase extends TestCase
{
    protected const SITE = '/srv/site';
    protected const HOST = 'localhost';

    private static ?Process $webServer = null;

    /**
     * @return string
     */
    abstract public static function targetScenario(): string;

    /**
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        self::$webServer?->stop();
        self::$webServer = null;
    }

    /**
     * @param string $command
     * @return string
     */
    protected static function assertCommandSucceedWithOutput(string $command): string
    {
        return self::collectProcessOutput(self::createProcess($command)->mustRun());
    }

    /**
     * @param string $command
     * @return string
     */
    protected static function assertCommandFailsWithOutput(string $command): string
    {
        $process = self::createProcess($command);
        self::assertNotSame(0, $process->run(), "Expected to fail: {$command}");

        return self::collectProcessOutput($process);
    }

    /**
     * @param array<string, mixed> $expected
     */
    protected static function assertConstantsInWpCli(array $expected): void
    {
        self::assertSame(
            $expected,
            self::evaluatePhpInWpCli(self::phpExpressionToEvaluateConstants($expected))
        );
    }

    /**
     * @param array<string, mixed> $expected
     */
    protected static function assertConstantsInWebRequest(array $expected): void
    {
        self::assertSame(
            $expected,
            self::evaluatePhpInWebRequest(self::phpExpressionToEvaluateConstants($expected))
        );
    }

    /**
     * @param string $needle
     * @param string $file
     * @return void
     */
    protected static function assertFileContains(string $needle, string $file): void
    {
        self::assertFileExists($file);
        self::assertStringContainsString($needle, (string) file_get_contents($file));
    }

    /**
     * @param string $needle
     * @param string $file
     * @return void
     */
    protected static function assertFileNotContains(string $needle, string $file): void
    {
        self::assertFileExists($file);
        self::assertStringNotContainsString($needle, (string) file_get_contents($file));
    }

    /**
     * @param string $path
     * @return void
     */
    protected static function assertIsSymlink(string $path): void
    {
        self::assertFileExists($path);
        self::assertTrue(is_link($path));
    }

    /**
     * @param string $path
     * @return void
     */
    protected static function assertIsNotSymlink(string $path): void
    {
        self::assertFileExists($path);
        self::assertFalse(is_link($path));
    }

    /**
     * @return void
     */
    protected static function createProject(): void
    {
        $source = self::scenarioPath('project');
        Process::fromShellCommandline('rm -rf "$TO" && cp -a "$FROM" "$TO"')
            ->mustRun(null, ['FROM' => $source, 'TO' => self::SITE]);

        $host = getenv('E2E_DB_HOST');
        $password = getenv('E2E_DB_ROOT_PASSWORD');

        static::assertIsString($host);
        static::assertIsString($password);

        $name = getenv('E2E_DB_NAME');
        $db = new \mysqli($host, 'root', $password); // phpcs:ignore WordPress.DB.RestrictedClasses
        $db->query("DROP DATABASE IF EXISTS `{$name}`");
        $db->query("CREATE DATABASE `{$name}`");
    }

    /**
     * @return string
     */
    protected static function composerInstall(): string
    {
        $output = self::assertCommandSucceedWithOutput('composer install');
        self::assertMatchesRegularExpression('/wp starter.+?success/i', $output);

        return $output;
    }

    /**
     * @param string $title
     * @return void
     */
    protected static function installWordPress(string $title): void
    {
        self::assertCommandSucceedWithOutput(
            "wp core install --url=http://localhost --title='{$title}' --skip-email"
            . ' --admin_user=admin --admin_password=admin --admin_email=admin@example.com'
        );
    }

    /**
     * @param string $webroot
     * @return void
     */
    protected static function startWebServer(string $webroot = self::SITE): void
    {
        static::assertIsString(static::HOST);

        self::$webServer = self::startPhpServer(static::HOST . ':80', $webroot);
    }

    /**
     * @param string $address
     * @param string $folder
     * @param string ...$router
     * @return Process
     */
    protected static function startPhpServer(
        string $address,
        string $folder,
        string ...$router
    ): Process {

        $server = new Process(
            ['php', '-S', $address, '-t', $folder, ...$router],
            $folder,
            self::loadEnvironment(),
            timeout: null
        );
        $server->start();
        $server->waitUntil(
            static function (string $type, string $output): bool {
                return str_contains($output, 'started');
            }
        );

        return $server;
    }

    /**
     * @param string $urlPath
     * @param array $headers
     * @param string|null $host
     * @return ResponseInterface
     */
    protected static function executeWebRequest(
        string $urlPath,
        array $headers = [],
        ?string $host = null
    ): ResponseInterface {

        $host ??= static::HOST;
        static::assertIsString($host);

        return HttpClient::create()->request(
            'GET',
            "http://{$host}{$urlPath}",
            ['headers' => $headers, 'max_redirects' => 0]
        );
    }

    /**
     * @param string $phpExpression
     * @return mixed
     */
    protected static function evaluatePhpInWpCli(string $phpExpression): mixed
    {
        $process = new Process(
            ['wp', 'eval', "echo PHP_EOL . json_encode({$phpExpression});"],
            self::SITE,
            self::loadEnvironment()
        );
        $lines = explode("\n", trim($process->mustRun()->getOutput()));

        return json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param string $phpExpression
     * @param array $headers
     * @param string|null $host
     * @return mixed
     */
    protected static function evaluatePhpInWebRequest(
        string $phpExpression,
        array $headers = [],
        ?string $host = null
    ): mixed {

        $webroot = self::$webServer?->getWorkingDirectory();
        static::assertIsString($webroot);

        $file = 'e2e-' . md5($phpExpression) . '.php';
        $wpLoad = glob("{$webroot}/*/wp-load.php");
        static::assertIsArray($wpLoad);

        $wpLoad = var_export($wpLoad[0], true); // phpcs:ignore
        file_put_contents(
            "{$webroot}/{$file}",
            "<?php require {$wpLoad}; echo PHP_EOL . json_encode({$phpExpression});"
        );
        $response = self::executeWebRequest("/{$file}", $headers, $host)->getContent();
        $lines = explode("\n", trim($response));

        return json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array $expected
     * @return string
     */
    private static function phpExpressionToEvaluateConstants(array $expected): string
    {
        $names = var_export(array_keys($expected), true); // phpcs:ignore

        return <<<PHP
            array_combine(
                $names,
                array_map(
                    fn (\$name) => defined(\$name) ? constant(\$name) : '(not defined)',
                    $names
                )
            )
        PHP;
    }

    /**
     * @param string $command
     * @return Process
     */
    private static function createProcess(string $command): Process
    {
        return Process::fromShellCommandline(
            $command,
            cwd: self::SITE,
            env: self::loadEnvironment(),
            input: null,
            timeout: 600
        );
    }

    /**
     * @param Process $process
     * @return string
     */
    private static function collectProcessOutput(Process $process): string
    {
        $output = $process->getOutput() . ' ' . $process->getErrorOutput();

        return trim(preg_replace('/\s+/', ' ', $output) ?? '');
    }

    /**
     * @return array<string, string>
     */
    private static function loadEnvironment(): array
    {
        $file = self::scenarioPath('environment.env');
        $env = is_file($file) ? parse_ini_file($file, false, INI_SCANNER_RAW) : [];
        static::assertIsArray($env);

        /** @var array<string, string> */
        return $env;
    }

    /**
     * @param string $path
     * @return string
     */
    private static function scenarioPath(string $path): string
    {
        return dirname(__DIR__) . '/scenarios/' . static::targetScenario() . "/{$path}";
    }
}
