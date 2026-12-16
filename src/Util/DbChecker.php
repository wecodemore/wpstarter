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
use WeCodeMore\WpStarter\Env\WordPressEnvBridge;
use WeCodeMore\WpStarter\Io\Io;

/**
 * Check status of WP DB and set two constants holding status for DB found and WP installed.
 */
class DbChecker
{
    public const WP_INSTALLED = 'WP_INSTALLED';
    public const WPDB_EXISTS = 'WPDB_EXISTS';
    public const WPDB_ENV_VALID = 'WPDB_ENV_VALID';
    public const HEALTH_CHECK = 'health';

    private bool|null $exists = null;
    private bool|null $installed = null;

    /**
     * @param WordPressEnvBridge $env
     * @param Io $io
     * @param SystemProcess $process
     * @param ExecutableFinder $finder
     */
    public function __construct(
        private readonly WordPressEnvBridge $env,
        private readonly Io $io,
        private readonly SystemProcess $process,
        private readonly ExecutableFinder $finder
    ) {
    }

    /**
     * @return bool
     */
    public function dbExists(): bool
    {
        if (!is_bool($this->exists)) {
            $this->check();
        }

        return (bool) $this->exists;
    }

    /**
     * @return bool
     */
    public function isInstalled(): bool
    {
        if (!is_bool($this->installed)) {
            $this->check();
        }

        return (bool) $this->installed;
    }

    /**
     * @return bool
     */
    public function isEnvValid(): bool
    {
        $this->check();

        return (bool) $this->env->read(self::WPDB_ENV_VALID);
    }

    /**
     * @return void
     */
    public function check(): void
    {
        if ($this->hasCheckVars()) {
            $this->exists = (bool) $this->env->read(self::WPDB_EXISTS);
            $this->installed = (bool) $this->env->read(self::WP_INSTALLED);

            return;
        }

        /** @var array<string, string> $env */
        $env = $this->env->readMany(
            'DB_HOST',
            'DB_USER',
            'DB_NAME',
            'DB_PASSWORD',
            'DB_TABLE_PREFIX'
        );

        if ((($env['DB_USER'] ?? '') === '') || (($env['DB_NAME'] ?? '') === '')) {
            $this->write('Environment not ready, DB status can\'t be checked.', error: true);
            $this->setupEnv(false, false, false);

            return;
        }

        if (($env['DB_HOST'] ?? '') === '') {
            $env['DB_HOST'] = 'localhost';
        }

        if (($env['DB_TABLE_PREFIX'] ?? '') === '') {
            $env['DB_TABLE_PREFIX'] = 'wp_';
        }

        [$connected, $dbExists, $wpInstalled] = $this->tryConnection(
            $env['DB_HOST'],
            $env['DB_NAME'],
            $env['DB_TABLE_PREFIX'],
            $env['DB_USER'],
            $env['DB_PASSWORD'] ?: ''
        );

        $this->setupEnv($connected, $dbExists, $wpInstalled);

        match (true) {
            !$connected => $this->write('Could not connect to DB server.', error: true),
            $wpInstalled => $this->write('DB found and WordPress looks installed.'),
            $dbExists => $this->write('DB found, but WordPress looks not installed.'),
            default => $this->write('DB not found.', error: true),
        };
    }

    /**
     * @return bool
     */
    public function mysqlcheck(): bool
    {
        if (!$this->dbExists()) {
            return false;
        }

        $checker = $this->finder->find('mysqlcheck') ?? '';
        if ($checker === '') {
            $this->io->writeError('- [WPDB Check] mysqlcheck not found, can not check DB health.');

            return false;
        }

        [$host, $port, $socket] = $this->parseHost($this->readString('DB_HOST'));
        $user = $this->readString('DB_USER');
        $password = $this->readString('DB_PASSWORD');

        $args = ['WPS_DBCHECK_NAME' => $this->readString('DB_NAME')];
        $command = $checker . ' --no-defaults "${:WPS_DBCHECK_NAME}" --check'
            . ' --default-character-set=utf8';
        $options = [
            'host' => $host,
            'port' => ($port === null) ? null : (string) $port,
            'socket' => $socket,
            'user' => $user,
            'password' => $password,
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
        $ok = $this->process->executeSilently($command, null, $args);

        $ok
            ? $this->write('Database tables are OK')
            : $this->io->writeError('[WPDB Check] Database health check via mysqlcheck failed.');

        return $ok;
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
     * @param string $line
     * @param bool $verbose
     * @param bool $error
     * @return void
     */
    private function write(string $line, bool $verbose = false, bool $error = false): void
    {
        $params = $error ? '<fg=bright-yellow>[NO]</>' : '<info>[OK]</info>';
        $template = "- %s WPDB Check: <comment>%s</comment>";

        $verbose
            ? $this->io->writeIfVerbose(sprintf($template, $params, $line), $error)
            : $this->io->write(sprintf($template, $params, $line), $error);
    }

    /**
     * @param string $name
     * @return string
     */
    private function readString(string $name): string
    {
        $value = $this->env->read($name);

        return is_scalar($value) ? (string) $value : '';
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
            $db = @\mysqli_connect($host, $user, $password ?: '', null, $port, $socket);

            if (($db === false) || ($db->connect_errno !== 0)) {
                if ($db !== false) {
                    \mysqli_close($db);
                }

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
            $this->write($exception->getMessage(), true);

            return [$connected, $dbExists, $wpInstalled];
        }
    }

    /**
     * @return bool
     */
    private function hasCheckVars(): bool
    {
        return $this->env->has(self::WPDB_ENV_VALID)
            || $this->env->has(self::WPDB_EXISTS)
            || $this->env->has(self::WP_INSTALLED);
    }
}
