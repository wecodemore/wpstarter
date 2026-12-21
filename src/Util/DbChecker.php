<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Util;

use Symfony\Component\Process\ExecutableFinder;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Env\WordPressEnvBridge;
use WeCodeMore\WpStarter\Io\Io;

/**
 * Check status of WP DB and set two constants holding status for DB found and WP installed.
 *
 * @phpstan-type EnvValues = array{
 *       "DB_HOST": non-empty-string,
 *       "DB_NAME": non-empty-string,
 *       "DB_USER": non-empty-string,
 *       "DB_PASSWORD": string,
 *       "DB_TABLE_PREFIX": non-empty-string
 *  }
 */
class DbChecker
{
    public const WP_INSTALLED = 'WP_INSTALLED';
    public const WPDB_EXISTS = 'WPDB_EXISTS';
    public const WPDB_ENV_VALID = 'WPDB_ENV_VALID';
    public const CHECK_MYSQLCHECK = 'health';
    public const CHECK_MYSQLI = 'mysqli';
    public const CHECK_AUTO = 'auto';

    /** @var EnvValues  */
    private readonly array $environment;
    private bool|null $exists = null;
    private bool|null $installed = null;

    private string $error = '';
    private string $success = '';

    /**
     * @param WordPressEnvBridge $env
     * @param Io $io
     * @param Config $config
     * @param SystemProcess $process
     * @param ExecutableFinder $finder
     */
    public function __construct(
        private readonly WordPressEnvBridge $env,
        private readonly Io $io,
        private readonly Config $config,
        private readonly SystemProcess $process,
        private readonly ExecutableFinder $finder
    ) {
    }

    /**
     * @return bool
     */
    public function dbExists(): bool
    {
        if ($this->exists === null) {
            $this->ensureChecked();
        }

        return $this->exists ?? false;
    }

    /**
     * @return bool
     */
    public function isInstalled(): bool
    {
        if ($this->installed === null) {
            $this->ensureChecked();
        }

        return $this->installed ?? false;
    }

    /**
     * @return bool
     */
    public function isEnvValid(): bool
    {
        if (!$this->env->has(self::WPDB_ENV_VALID)) {
            $this->ensureChecked();
        }

        return (bool) $this->env->read(self::WPDB_ENV_VALID);
    }

    /**
     * @return string
     */
    public function success(): string
    {
        if ($this->exists === null) {
            $this->ensureChecked();
        }

        return $this->success;
    }

    /**
     * @return string
     */
    public function error(): string
    {
        if ($this->error === '') {
            $this->ensureChecked();
        }

        return $this->error;
    }

    /**
     * @return bool
     *
     * @phpstan-assert-if-true bool $this->exists
     * @phpstan-assert-if-true bool $this->installed
     */
    public function hasChecked(): bool
    {
        if (
            $this->env->has(self::WPDB_EXISTS)
            || $this->env->has(self::WPDB_ENV_VALID)
            || $this->env->has(self::WP_INSTALLED)
        ) {
            $this->exists = (bool) $this->env->read(self::WPDB_EXISTS);
            $this->installed = (bool) $this->env->read(self::WP_INSTALLED);

            return true;
        }

        return false;
    }

    /**
     * @return bool
     */
    public function check(): bool
    {
        if ($this->hasChecked()) {
            return $this->exists || $this->installed;
        }

        /** @var self::CHECK_*|bool $config */
        $config = $this->config->get(Config::DB_CHECK)->unwrapOrFallback(false);
        if ($config === false) {
            return false;
        }

        try {
            $env = $this->readEnvironment();
        } catch (\Throwable $throwable) {
            $this->error = $throwable->getMessage();
            $this->setupEnv(false, false, false);

            return false;
        }

        return match ($config) {
            self::CHECK_MYSQLCHECK => $this->mysqlcheck($env),
            self::CHECK_MYSQLI => $this->mysqliCheck($env),
            default => $this->mysqlcheck($env, fallback: true),
        };
    }

    /**
     * @param EnvValues $env
     * @return bool
     */
    private function mysqliCheck(array $env): bool
    {
        [$connected, $dbExists, $wpInstalled] = $this->tryConnection(
            $env['DB_HOST'],
            $env['DB_NAME'],
            $env['DB_TABLE_PREFIX'],
            $env['DB_USER'],
            $env['DB_PASSWORD']
        );

        $this->setupEnv($connected, $dbExists, $wpInstalled);

        [$success, $error] = match (true) {
            !$connected => ['', $this->error],
            $wpInstalled => ['DB found and WordPress looks installed.', ''],
            $dbExists => ['DB found, but WordPress looks not installed.', ''],
            default => ['', 'DB not found.'],
        };

        $this->success = $success;
        $this->error = $error;

        return ($connected && ($wpInstalled || $dbExists));
    }

    /**
     * @param EnvValues $env
     * @param bool $fallback
     * @return bool
     */
    private function mysqlcheck(array $env, bool $fallback = false): bool
    {
        $checker = $this->finder->find('mysqlcheck') ?? '';
        if ($checker === '') {
            if (!$fallback) {
                $this->error = 'mysqlcheck not found, can not check DB health.';

                return false;
            }

            return $this->mysqliCheck($env);
        }

        [$host, $port, $socket] = $this->parseHost($env['DB_HOST']);
        $args = ['WPS_DBCHECK_NAME' => $env['DB_NAME']];
        $command = $checker . ' --no-defaults "${:WPS_DBCHECK_NAME}" --check'
            . ' --default-character-set=utf8';
        $options = [
            'host' => $host,
            'port' => ($port === null) ? null : (string) $port,
            'socket' => $socket,
            'user' => $env['DB_USER'],
            'password' => $env['DB_PASSWORD'],
        ];
        foreach ($options as $option => $value) {
            if (($value === null) || ($value === '')) {
                continue;
            }
            $placeholder = 'WPS_DBCHECK_' . strtoupper($option);
            $args[$placeholder] = $value;
            $command .= " --{$option}=\"\${:{$placeholder}}\"";
        }

        $this->io->writeCommentIfVerbose('- Checking database via mysqlcheck...');
        if ($this->process->executeSilently($command, null, $args)) {
            $this->success = 'Database status is OK';
            $this->exists = true;
            $this->setupEnv(true, true, false);

            return true;
        }

        $this->error = 'Database health check via mysqlcheck failed.';

        return false;
    }

    /**
     * @return void
     */
    private function ensureChecked(): void
    {
        if ($this->hasChecked()) {
            return;
        }

        try {
            $this->mysqliCheck($this->readEnvironment());
        } catch (\Throwable) {
            // do nothing
        }
    }

    /**
     * @param string $dbHost
     * @return array{string, int|null, string|null} host, port, socket
     */
    private function parseHost(string $dbHost): array
    {
        $socket = null;
        $socketPos = strpos($dbHost, ':/');
        if ($socketPos !== false) {
            $socket = substr($dbHost, $socketPos + 1);
            $dbHost = substr($dbHost, 0, $socketPos);
        }

        $host = $dbHost;
        $port = null;
        $isIpV6 = substr_count($dbHost, ':') > 1;
        $pattern = $isIpV6
            ? '~^\[(?<host>[^\]]+)\](?::(?<port>\d+))?$~'
            : '~^(?<host>[^:]*):(?<port>\d+)$~';
        if (preg_match($pattern, $dbHost, $matches) === 1) {
            $host = $matches['host'];
            $port = (($matches['port'] ?? '') !== '') ? (int) $matches['port'] : null;
        }

        return [($host === '') ? 'localhost' : $host, $port, $socket];
    }

    /**
     * @param bool $valid
     * @param bool $exists
     * @param bool $installed
     * @return void
     */
    private function setupEnv(bool $valid, bool $exists, bool $installed): void
    {
        $this->env->write(self::WPDB_ENV_VALID, $valid ? '1' : '');
        $this->env->write(self::WPDB_EXISTS, $exists ? '1' : '');
        $this->env->write(self::WP_INSTALLED, $installed ? '1' : '');
        $this->exists = $exists;
        $this->installed = $installed;
    }

    /**
     * @param string $host
     * @param string $dbName
     * @param string $dbPrefix
     * @param string $user
     * @param string $password
     * @return array{bool, bool, bool} connected, DB exists, WP installed
     */
    private function tryConnection(
        string $host,
        string $dbName,
        string $dbPrefix,
        string $user,
        #[\SensitiveParameter] string $password
    ): array {

        $connected = false;
        $dbExists = false;
        $wpInstalled = false;

        try {
            [$host, $port, $socket] = $this->parseHost($host);
            if (str_contains($host, ':')) {
                $host = "[{$host}]"; // IPv6
            }

            $this->io->writeCommentIfVerbose('- Trying database connection via mysqli_connect...');
            $db = @\mysqli_connect($host, $user, $password ?: '', null, $port, $socket);

            if (($db === false) || ($db->connect_errno !== 0)) {
                if ($db !== false) {
                    \mysqli_close($db);
                }
                $this->error = 'Could not connect to the DB.';

                return [false, false, false];
            }

            $connected = true;
            $dbExists = @\mysqli_select_db($db, $dbName);
            if ($dbExists) {
                $result = @mysqli_query($db, "SELECT 1 FROM {$dbPrefix}users");
                $wpInstalled = ($result instanceof \mysqli_result) && ($result->field_count > 0);
            }
            @\mysqli_close($db);

            return [$connected, $dbExists, $wpInstalled];
        } catch (\Throwable $exception) {
            $this->error = 'Could not connect to the DB: ' . $exception->getMessage();

            return [$connected, $dbExists, $wpInstalled];
        }
    }

    /**
     * @return EnvValues
     */
    private function readEnvironment(): array
    {
        if (isset($this->environment)) {
            return $this->environment;
        }

        $keys = [
            'DB_HOST' => 'localhost',
            'DB_USER' => '',
            'DB_NAME' => '',
            'DB_PASSWORD' => '',
            'DB_TABLE_PREFIX' => 'wp_',
        ];

        $valid = [];
        foreach ($keys as $key => $default) {
            $envValue = $this->env->read($key);
            $value = is_scalar($envValue) ? (string) $envValue : null;
            if (($value ?? '') === '') {
                $value = $default;
            }
            $valid[$key] = $value;
        }

        if (($valid['DB_USER'] === '') || ($valid['DB_NAME'] === '')) {
            throw new \Error('Environment not ready, DB status can\'t be checked.');
        }

        $this->environment = $valid;

        return $valid;
    }
}
