<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Env;

use Symfony\Component\Dotenv\Dotenv;

/**
 * Handle WordPress related environment variables using Symfony Env component.
 *
 * phpcs:disable Syde.Classes.PropertyLimit
 */
class WordPressEnvBridge
{
    public const WP_CONSTANTS = [
        'ABSPATH' => FilterType::Path,
        'ADMIN_COOKIE_PATH' => FilterType::Path,
        'ALLOW_SUBDIRECTORY_INSTALL' => FilterType::Bool,
        'ALLOW_UNFILTERED_UPLOADS' => FilterType::Bool,
        'ALTERNATE_WP_CRON' => FilterType::Bool,
        'AUTH_COOKIE' => FilterType::String,
        'AUTH_KEY' => FilterType::RawString,
        'AUTH_SALT' => FilterType::RawString,
        'AUTOMATIC_UPDATER_DISABLED' => FilterType::Bool,
        'AUTOSAVE_INTERVAL' => FilterType::Int,

        'BACKGROUND_COLOR' => FilterType::String,
        'BACKGROUND_IMAGE' => FilterType::String,
        'BLOGUPLOADDIR' => FilterType::Path,
        'BLOG_ID_CURRENT_SITE' => FilterType::Int,

        'COMPRESS_CSS' => FilterType::Bool,
        'COMPRESS_SCRIPTS' => FilterType::Bool,
        'CONCATENATE_SCRIPTS' => FilterType::Bool,
        'COOKIEHASH' => FilterType::String,
        'COOKIEPATH' => FilterType::Path,
        'COOKIE_DOMAIN' => FilterType::Host,
        'CORE_UPGRADE_SKIP_NEW_BUNDLED' => FilterType::Bool,
        'CUSTOM_TAGS' => FilterType::String,
        'CUSTOM_USER_META_TABLE' => FilterType::String,
        'CUSTOM_USER_TABLE' => FilterType::String,

        'DB_CHARSET' => FilterType::String,
        'DB_COLLATE' => FilterType::String,
        'DB_HOST' => FilterType::Host,
        'DB_NAME' => FilterType::String,
        'DB_PASSWORD' => FilterType::RawString,
        'DB_USER' => FilterType::String,
        'DIEONDBERROR' => FilterType::Bool,
        'DISABLE_WP_CRON' => FilterType::Bool,
        'DISALLOW_FILE_EDIT' => FilterType::Bool,
        'DISALLOW_FILE_MODS' => FilterType::Bool,
        'DISALLOW_UNFILTERED_HTML' => FilterType::Bool,
        'DOMAIN_CURRENT_SITE' => FilterType::Host,
        'DO_NOT_UPGRADE_GLOBAL_TABLES' => FilterType::Bool,

        'EDIT_ANY_USER' => FilterType::Bool,
        'EMPTY_TRASH_DAYS' => FilterType::Int,
        'ENFORCE_GZIP' => FilterType::Bool,
        'ERRORLOGFILE' => FilterType::Path,

        'FORCE_SSL_ADMIN' => FilterType::Bool,
        'FORCE_SSL_LOGIN' => FilterType::Bool,
        'FS_CHMOD_DIR' => FilterType::OctalMod,
        'FS_CHMOD_FILE' => FilterType::OctalMod,
        'FS_CONNECT_TIMEOUT' => FilterType::Int,
        'FS_METHOD' => FilterType::String,
        'FS_TIMEOUT' => FilterType::Int,
        'FTP_ASCII' => FilterType::Int,
        'FTP_AUTOASCII' => FilterType::Int,
        'FTP_BASE' => FilterType::Path,
        'FTP_BINARY' => FilterType::Int,
        'FTP_CONTENT_DIR' => FilterType::Path,
        'FTP_FORCE' => FilterType::Bool,
        'FTP_HOST' => FilterType::Host,
        'FTP_LANG_DIR' => FilterType::Path,
        'FTP_PASS' => FilterType::RawString,
        'FTP_PLUGIN_DIR' => FilterType::Path,
        'FTP_PRIKEY' => FilterType::RawString,
        'FTP_PUBKEY' => FilterType::RawString,
        'FTP_SSH' => FilterType::Bool,
        'FTP_SSL' => FilterType::Bool,
        'FTP_USER' => FilterType::String,

        'HEADER_IMAGE' => FilterType::Url,
        'HEADER_IMAGE_WIDTH' => FilterType::Int,
        'HEADER_IMAGE_HEIGHT' => FilterType::Int,
        'HEADER_TEXTCOLOR' => FilterType::String,

        'IMAGE_EDIT_OVERWRITE' => FilterType::Bool,

        'LANGDIR' => FilterType::Path,
        'LOGGED_IN_COOKIE' => FilterType::String,
        'LOGGED_IN_KEY' => FilterType::RawString,
        'LOGGED_IN_SALT' => FilterType::RawString,

        'MEDIA_TRASH' => FilterType::Bool,
        'MULTISITE' => FilterType::Bool,
        'MUPLUGINDIR' => FilterType::Path,
        'MU_BASE' => FilterType::Path,
        'MYSQL_CLIENT_FLAGS' => FilterType::Int,
        'MYSQL_NEW_LINK' => FilterType::Bool,

        'NOBLOGREDIRECT' => FilterType::String,
        'NONCE_KEY' => FilterType::RawString,
        'NONCE_SALT' => FilterType::RawString,
        'NO_HEADER_TEXT' => FilterType::String,

        'PASS_COOKIE' => FilterType::String,
        'PATH_CURRENT_SITE' => FilterType::Path,
        'PCLZIP_ERROR_EXTERNAL' => FilterType::Int,
        'PCLZIP_READ_BLOCK_SIZE' => FilterType::Int,
        'PCLZIP_SEPARATOR' => FilterType::String,
        'PCLZIP_TEMPORARY_DIR' => FilterType::Path,
        'PCLZIP_TEMPORARY_FILE_RATIO' => FilterType::Float,
        'PLUGINS_COOKIE_PATH' => FilterType::Path,
        'POST_BY_EMAIL' => FilterType::Bool,
        'PO_MAX_LINE_LEN' => FilterType::Int,
        'PRIMARY_NETWORK_ID' => FilterType::Int,

        'RECOVERY_MODE_COOKIE' => FilterType::String,
        'RECOVERY_MODE_EMAIL' => FilterType::String,

        'SAVEQUERIES' => FilterType::Bool,
        'SCRIPT_DEBUG' => FilterType::Bool,
        'SECRET_KEY' => FilterType::RawString,
        'SECRET_SALT' => FilterType::RawString,
        'SECURE_AUTH_COOKIE' => FilterType::String,
        'SECURE_AUTH_KEY' => FilterType::RawString,
        'SECURE_AUTH_SALT' => FilterType::RawString,
        'SHORTINIT' => FilterType::Bool,
        'SITECOOKIEPATH' => FilterType::Path,
        'SITE_ID_CURRENT_SITE' => FilterType::Int,
        'SUBDOMAIN_INSTALL' => FilterType::Bool,
        'SUNRISE' => null,

        'TEST_COOKIE' => FilterType::String,

        'UPLOADBLOGSDIR' => FilterType::Path,
        'UPLOADS' => FilterType::Path,
        'USER_COOKIE' => FilterType::String,

        'VHOST' => FilterType::Host,

        'WP_ACCESSIBLE_HOSTS' => FilterType::String,
        'WP_ALLOW_MULTISITE' => FilterType::Bool,
        'WP_ALLOW_REPAIR' => FilterType::Bool,
        'WP_AUTO_UPDATE_CORE' => FilterType::StringOrBool,
        'WP_CACHE' => FilterType::Bool,
        'WP_CONTENT_DIR' => FilterType::Path,
        'WP_CONTENT_URL' => FilterType::Url,
        'WP_CRON_LOCK_TIMEOUT' => FilterType::Int,
        'WP_DEBUG' => FilterType::Bool,
        'WP_DEBUG_DISPLAY' => FilterType::Bool,
        'WP_DEBUG_LOG' => FilterType::StringOrBool,
        'WP_DEFAULT_THEME' => FilterType::String,
        'WP_DEVELOPMENT_MODE' => FilterType::String,
        'WP_DISABLE_FATAL_ERROR_HANDLER' => FilterType::Bool,
        'WP_FEATURE_BETTER_PASSWORDS' => FilterType::Bool,
        'WP_HOME' => FilterType::Url,
        'WP_HTTP_BLOCK_EXTERNAL' => FilterType::Bool,
        'WP_JSON_SERIALIZE_COMPATIBLE' => FilterType::Bool,
        'WP_LANG_DIR' => FilterType::Path,
        'WP_LOAD_IMPORTERS' => FilterType::Bool,
        'WP_LOCAL_DEV' => FilterType::Bool,
        'WP_MAIL_INTERVAL' => FilterType::Int,
        'WP_MAX_MEMORY_LIMIT' => FilterType::String,
        'WP_MEMORY_LIMIT' => FilterType::String,
        'WP_PLUGIN_DIR' => FilterType::Path,
        'WP_PLUGIN_URL' => FilterType::Url,
        'WP_POST_REVISIONS' => FilterType::IntOrBool,
        'WP_PROXY_BYPASS_HOSTS' => FilterType::String,
        'WP_PROXY_HOST' => FilterType::Host,
        'WP_PROXY_PASSWORD' => FilterType::RawString,
        'WP_PROXY_PORT' => FilterType::Int,
        'WP_PROXY_USERNAME' => FilterType::String,
        'WP_SITEURL' => FilterType::Url,
        'WP_SPECULATIVE_LOADING_DEFAULT_EAGERNESS' => FilterType::String,
        'WP_SPECULATIVE_LOADING_DEFAULT_MODE' => FilterType::String,
        'WP_TEMP_DIR' => FilterType::Path,
        'WP_TEMPLATE_PART_AREA_FOOTER' => FilterType::String,
        'WP_TEMPLATE_PART_AREA_HEADER' => FilterType::String,
        'WP_TEMPLATE_PART_AREA_SIDEBAR' => FilterType::String,
        'WP_TEMPLATE_PART_AREA_UNCATEGORIZED' => FilterType::String,
        'WP_USE_EXT_MYSQL' => FilterType::Bool,
        'WP_USE_THEMES' => FilterType::Bool,

        'WPLANG' => FilterType::String,
        'WPMU_ACCEL_REDIRECT' => FilterType::Bool,
        'WPMU_PLUGIN_DIR' => FilterType::Path,
        'WPMU_PLUGIN_URL' => FilterType::Url,
        'WPMU_SENDFILE' => FilterType::Bool,
    ];

    public const CACHE_DUMP_FILE = '/.env.cached.php';
    public const CUSTOM_ENV_TO_CONST_VAR_NAME = 'WP_STARTER_ENV_TO_CONST';
    public const DB_TABLE_PREFIX_VAR_NAME = 'DB_TABLE_PREFIX';
    public const WP_ADMIN_COLOR_VAR_NAME = 'WP_ADMIN_COLOR';
    public const WP_FORCE_SSL_FORWARDED_PROTO_VAR_NAME = 'WP_FORCE_SSL_FORWARDED_PROTO';
    public const WP_INSTALLED_VAR_NAME = 'WP_INSTALLED';
    public const WPDB_ENV_VALID_VAR_NAME = 'WPDB_ENV_VALID';
    public const WPDB_EXISTS_VAR_NAME = 'WPDB_EXISTS';

    public const WP_STARTER_VARS = [
        self::CUSTOM_ENV_TO_CONST_VAR_NAME => FilterType::String,
        self::DB_TABLE_PREFIX_VAR_NAME => FilterType::TablePrefix,
        self::WP_ADMIN_COLOR_VAR_NAME => FilterType::String,
        self::WP_FORCE_SSL_FORWARDED_PROTO_VAR_NAME => FilterType::Bool,
        self::WP_INSTALLED_VAR_NAME => FilterType::Bool,
        self::WPDB_ENV_VALID_VAR_NAME => FilterType::Bool,
        self::WPDB_EXISTS_VAR_NAME => FilterType::Bool,
    ];

    public const WP_STARTER_ENV_VARS = [
        'WP_ENV',
        'WORDPRESS_ENV',
        'WP_ENVIRONMENT_TYPE',
    ];

    public const ENV_TYPES = [
        'local' => 'local',
        'development' => 'development',
        'dev' => 'development',
        'develop' => 'development',
        'staging' => 'staging',
        'stage' => 'staging',
        'pre' => 'staging',
        'preprod' => 'staging',
        'pre-prod' => 'staging',
        'pre-production' => 'staging',
        'preproduction' => 'staging',
        'test' => 'staging',
        'tests' => 'staging',
        'testing' => 'staging',
        'uat' => 'staging',
        'qa' => 'staging',
        'acceptance' => 'staging',
        'accept' => 'staging',
        'production' => 'production',
        'prod' => 'production',
        'live' => 'production',
        'public' => 'production',
    ];

    private static ?Dotenv $defaultDotEnv = null;

    /** @var list<non-empty-string>|null */
    private static ?array $loadedVars = null;

    /** @var array<string, array{string, bool|int|float|string|null}> */
    private static array $cache = [];

    /** @var array<string, true> */
    private static array $writtenVars = [];

    private readonly Filters $filters;
    private readonly string $envType;
    private readonly string $wpEnvType;
    private readonly bool $wordPressSetup;

    /** @var array<string, FilterType> */
    private array $customFiltersConfig = [];

    /** @var list<string> */
    private array $definedConstants = [];

    /**
     * @return WordPressEnvBridge
     */
    public static function new(): WordPressEnvBridge
    {
        return new self(null, false);
    }

    /**
     * @param Dotenv $dotenv
     * @return WordPressEnvBridge
     */
    public static function newWithDotEnv(Dotenv $dotenv): WordPressEnvBridge
    {
        return new self($dotenv, false);
    }

    /**
     * @param string $file
     * @return WordPressEnvBridge
     */
    public static function buildFromCacheDump(string $file): WordPressEnvBridge
    {
        if (file_exists($file)) {
            /** @var array<string, array{string, bool|int|float|string|null}>|null $cached */
            $cached = @include $file;
            if (is_array($cached)) {
                self::$cache = $cached;
            }
        }

        $instance = new self(null, isset($cached) && ($cached !== []));

        return $instance;
    }

    /**
     * Symfony stores a variable with the keys of variables it loads.
     *
     * @return list<non-empty-string>
     */
    public static function loadedVars(): array
    {
        if (self::$loadedVars !== null) {
            return self::$loadedVars;
        }

        self::$loadedVars = [];
        $loadedVarNamesStr = $_ENV['SYMFONY_DOTENV_VARS']
            ?? $_SERVER['SYMFONY_DOTENV_VARS']
            ?? null;
        if (!is_string($loadedVarNamesStr)) {
            $loadedVarNamesStr = getenv('SYMFONY_DOTENV_VARS');
        }
        $loadedVarNames = explode(',', (is_string($loadedVarNamesStr) ? $loadedVarNamesStr : ''));
        foreach ($loadedVarNames as $loadedVarName) {
            $loadedVarSafeName = trim($loadedVarName);
            if (
                ($loadedVarSafeName !== '')
                && !in_array($loadedVarSafeName, self::$loadedVars, true)
            ) {
                self::$loadedVars[] = $loadedVarSafeName;
            }
        }

        return self::$loadedVars;
    }

    /**
     * @param Dotenv|null $dotenv
     * @param bool $fromCache
     */
    private function __construct(
        private readonly ?Dotenv $dotenv,
        private readonly bool $fromCache,
    ) {
    }

    /**
     * @param string $file
     * @param string|null $path
     * @return void
     */
    public function load(string $file = '.env', ?string $path = null): void
    {
        $this->loadFile($this->fullpathFor($file, $path));
    }

    /**
     * @return string
     */
    public function determineEnvType(): string
    {
        if (isset($this->envType)) {
            return $this->envType;
        }

        $envType = 'production';

        foreach (self::WP_STARTER_ENV_VARS as $var) {
            $envByVar = $this->read($var);
            if (is_string($envByVar) && ($envByVar !== '')) {
                $envType = strtolower($envByVar);
                break;
            }
        }

        $this->envType = $envType;

        return $envType;
    }

    /**
     * @return string
     */
    public function determineWpEnvType(): string
    {
        if (isset($this->wpEnvType)) {
            return $this->wpEnvType;
        }

        $baseType = null;
        $rawWpEnv = $this->read('WP_ENVIRONMENT_TYPE');
        if (is_string($rawWpEnv) && ($rawWpEnv !== '')) {
            $baseType = strtolower($rawWpEnv);
        }
        $baseType ??= $this->determineEnvType();

        $envTypeWp = self::ENV_TYPES[$baseType] ?? null;
        if ($envTypeWp !== null) {
            $this->wpEnvType = $envTypeWp;

            return $this->wpEnvType;
        }

        foreach (self::ENV_TYPES as $envTypeName => $envTypeMapped) {
            if (preg_match("~(?:^|[^a-z]+){$envTypeName}(?:[^a-z]+|$)~", $baseType) === 1) {
                $this->wpEnvType = $envTypeMapped;

                return $this->wpEnvType;
            }
        }

        $this->wpEnvType = 'production';

        return $this->wpEnvType;
    }

    /**
     * @param string $path
     * @return void
     */
    public function loadFile(string $path): void
    {
        if (self::isEnvLoaded()) {
            self::$loadedVars = [];

            return;
        }

        if (self::$loadedVars !== null) {
            return;
        }

        $path = $this->fullpathFor('', $path);
        if ($path !== '') {
            $this->dotEnv()->load($path);
            self::loadedVars();
        }
    }

    /**
     * @return bool
     */
    private static function isEnvLoaded(): bool
    {
        $loaded = $_ENV['WPSTARTER_ENV_LOADED'] ?? $_SERVER['WPSTARTER_ENV_LOADED'] ?? null;

        return $loaded !== null;
    }

    /**
     * @param string $file
     * @param string|null $path
     * @return void
     */
    public function loadAppended(string $file, ?string $path = null): void
    {
        if (self::$loadedVars === null) {
            $this->load($file, $path);

            return;
        }

        // With "WPSTARTER_ENV_LOADED", no env file is loaded, environment-specific ones included.
        if (self::isEnvLoaded()) {
            return;
        }

        $fullpath = $this->fullpathFor($file, $path);
        if ($fullpath === '') {
            return;
        }

        $contents = @file_get_contents($fullpath);
        /** @var array<string, string> $values */
        $values = (is_string($contents) && ($contents !== ''))
            ? $this->dotEnv()->parse($contents, $fullpath)
            : [];
        foreach ($values as $name => $value) {
            if (($name === '') || !$this->isWritable($name)) {
                continue;
            }
            $this->write($name, $value);
            if (!$this->isLoadedVar($name)) {
                self::$loadedVars[] = $name;
            }
        }
    }

    /**
     * @param string $name
     * @return bool
     */
    public function has(string $name): bool
    {
        return $this->read($name) !== null;
    }

    /**
     * @return bool
     */
    public function hasCachedValues(): bool
    {
        return $this->fromCache && (self::$cache !== []);
    }

    /**
     * @param string $name
     * @return bool|int|float|string|null
     *
     * phpcs:disable Generic.Metrics.CyclomaticComplexity
     */
    public function read(string $name): bool|int|float|string|null
    {
        // phpcs:enable Generic.Metrics.CyclomaticComplexity

        $cached = self::$cache[$name] ?? null;
        if ($cached !== null) {
            return $cached[1];
        }

        if ($this->fromCache && (self::$loadedVars === null)) {
            self::loadedVars();
        }

        // We don't check $_SERVER for keys starting with 'HTTP_' because clients can write there.
        $serverSafe = !str_starts_with(strtoupper($name), 'HTTP_');

        // We consider anything not loaded by Symfony Dot Env as "actual" environment, and because
        // of thread safety issues, we don't use getenv() for those "actual" environment variables.
        $hasLoadedVars = (self::$loadedVars !== null) && (self::$loadedVars !== []);
        $loadedVar = $hasLoadedVars && $this->isLoadedVar($name);

        $value = $_ENV[$name] ?? ($serverSafe ? ($_SERVER[$name] ?? null) : null);

        if (($value === null) && $loadedVar) {
            $value = getenv($name);
            if ($value === false) {
                $value = null;
            }
        }

        // Superglobals can contain anything, but environment variables must be strings.
        // We can cast later scalar values.
        // `is_scalar()` also discards null, and that is fine because we want to return null if
        // that's the value we got here.

        return is_scalar($value) ? $this->maybeFilterThenCache($name, (string) $value) : null;
    }

    /**
     * @param string ...$names
     * @return array<string, mixed>
     *
     * @no-named-arguments
     */
    public function readMany(string ...$names): array
    {
        $values = [];
        foreach ($names as $name) {
            $values[$name] = $this->read($name);
        }

        return $values;
    }

    /**
     * @param string $name
     * @param string $value
     * @return void
     */
    public function write(string $name, #[\SensitiveParameter] string $value): void
    {
        if (!$this->isWritable($name)) {
            throw new \BadMethodCallException("{$name} is not a writable ENV var.");
        }

        putenv("{$name}={$value}");
        $_ENV[$name] = $value;
        if (!str_starts_with(strtoupper($name), 'HTTP_')) {
            $_SERVER[$name] = $value;
        }
        self::$writtenVars[$name] = true;

        $this->maybeFilterThenCache($name, $value);
    }

    /**
     * @param string $file
     * @return bool
     */
    public function dumpCached(string $file): bool
    {
        $symfonyLoaded = $this->loadSymfonyVarsForCache();
        if ($symfonyLoaded === null) {
            return false;
        }

        if (self::$cache === []) {
            return false;
        }

        $content = "<?php\n";

        // Store the loaded vars keys in SYMFONY_DOTENV_VARS var so that self::loadedVars() on
        // the cached instance will work.
        if ($symfonyLoaded !== '') {
            $content .= $this->dumpEnvVar('SYMFONY_DOTENV_VARS', $symfonyLoaded) . "\n";
        }

        foreach (self::$cache as $key => [$value, $filtered]) {
            // For defined constants, dump the `define` with filtered value, if any.
            if (
                in_array($key, $this->definedConstants, true)
                || array_key_exists($key, self::WP_CONSTANTS)
            ) {
                $content .= $this->dumpDefine($key, ($value !== $filtered) ? $filtered : $value);
            }

            // For actual environment values, do nothing.
            if (((self::$loadedVars ?? []) === []) || !$this->isLoadedVar($key)) {
                $content .= "\n";
                continue;
            }

            // For env loaded from file, dump the variable definition.
            $content .= $this->dumpEnvVar($key, $value) . "\n";
        }

        $content .= sprintf("return %s;\n", var_export(self::$cache, true)); // phpcs:ignore

        $success = @file_put_contents($file, $content);

        return (bool) $success;
    }

    /**
     * @return void
     */
    public function setupConstants(): void
    {
        /** @var bool $done */
        static $done;
        if ($done) {
            return;
        }

        $done = true;
        $names = $this->setupEnvConstants();
        foreach (array_keys(self::WP_CONSTANTS) as $key) {
            if ($this->defineConstantFromVar($key)) {
                $names[] = $key;
            }
        }

        $customVarsToSetRaw = $this->read(self::CUSTOM_ENV_TO_CONST_VAR_NAME);
        $customVarsToSetStr = is_string($customVarsToSetRaw) ? $customVarsToSetRaw : '';
        $customVarsToSet = explode(',', $customVarsToSetStr);
        foreach ($customVarsToSet as $customVarToSetStr) {
            $varData = explode(':', trim($customVarToSetStr), 2);
            $varName = $varData[0];
            if ($varName === '') {
                continue;
            }

            $varFilter = Filters::resolveFilterName($varData[1] ?? '');
            if ($varFilter !== null) {
                $this->customFiltersConfig[$varName] = $varFilter;
                $cached = self::$cache[$varName] ?? null;
                if ($cached !== null) {
                    $this->maybeFilterThenCache($varName, $cached[0]);
                }
            }
            if ($this->defineConstantFromVar($varName)) {
                $names[] = $varName;
            }
        }

        $this->definedConstants = $names;
        $this->customFiltersConfig = [];
        $this->wordPressSetup = count(array_intersect($names, ['DB_NAME', 'DB_USER'])) === 2;
    }

    /**
     * @return list<string>
     */
    public function setupEnvConstants(): array
    {
        $names = [];
        $envType = $this->determineEnvType();
        if (!defined('WP_ENV')) {
            define('WP_ENV', $envType);
            $names[] = 'WP_ENV';
        }
        if (!defined('WP_ENVIRONMENT_TYPE')) {
            define('WP_ENVIRONMENT_TYPE', $this->determineWpEnvType());
            $names[] = 'WP_ENVIRONMENT_TYPE';
        }

        return $names;
    }

    /**
     * @return bool
     */
    public function isWpSetup(): bool
    {
        return isset($this->wordPressSetup) && $this->wordPressSetup;
    }

    /**
     * @return string|null
     */
    private function loadSymfonyVarsForCache(): ?string
    {
        if ($this->fromCache) {
            return null;
        }

        // Make sure cached env contains all loaded vars.
        $symfonyLoaded = '';
        $toLoad = self::$loadedVars ?? [];
        foreach ($toLoad as $key) {
            $symfonyLoaded .= ($symfonyLoaded === '') ? $key : ",{$key}";
            $this->read($key);
        }

        return $symfonyLoaded;
    }

    /**
     * @param string $name
     * @param bool|int|float|string|null $value
     * @return string
     */
    private function dumpDefine(string $name, bool|int|float|string|null $value): string
    {
        // WP_ENV and WP_ENVIRONMENT_TYPE constants are not the raw env values (they are
        // lowercased and mapped by `setupEnvConstants()`), so dump the actual constants.
        if (in_array($name, self::WP_STARTER_ENV_VARS, true)) {
            if (!defined($name)) {
                return '';
            }
            $value = constant($name);
        }

        $nameExported = var_export($name, true); // phpcs:ignore
        $valueExported = var_export($value, true); // phpcs:ignore

        return "define({$nameExported}, {$valueExported});\n";
    }

    /**
     * @param string $name
     * @param string $value
     * @return string
     */
    private function dumpEnvVar(string $name, string $value): string
    {
        $nameExported = var_export($name, true); // phpcs:ignore
        $valueExported = var_export($value, true); // phpcs:ignore
        $code = sprintf("putenv(%s);\n", var_export("{$name}={$value}", true)); // phpcs:ignore
        $code .= "\$_ENV[{$nameExported}] = {$valueExported};\n";
        if (!str_starts_with(strtoupper($name), 'HTTP_')) {
            $code .= "\$_SERVER[{$nameExported}] = {$valueExported};\n";
        }

        return $code;
    }

    /**
     * @param string $name
     * @return bool
     */
    private function isLoadedVar(string $name): bool
    {
        return in_array($name, self::loadedVars(), true);
    }

    /**
     * @param string $name
     * @param string $value
     * @return bool|int|float|string|null
     */
    private function maybeFilterThenCache(
        string $name,
        #[\SensitiveParameter] string $value
    ): bool|int|float|string|null {

        $filter = in_array($name, self::WP_STARTER_ENV_VARS, true) ? FilterType::String : null;

        $filter = $filter
            ?? self::WP_CONSTANTS[$name]
            ?? self::WP_STARTER_VARS[$name]
            ?? $this->customFiltersConfig[$name]
            ?? null;

        if ($filter === null) {
            self::$cache[$name] = [$value, $value];

            return $value;
        }

        $this->filters ??= new Filters();
        $filtered = $this->filters->filter($filter, $value);
        self::$cache[$name] = [$value, $filtered];

        return $filtered;
    }

    /**
     * @param string $name
     * @return bool
     */
    private function defineConstantFromVar(string $name): bool
    {
        $value = $this->read($name);

        if ($value === null) {
            return false;
        }

        defined($name) or define($name, $value);

        return true;
    }

    /**
     * @param string $name
     * @return bool
     */
    private function isWritable(string $name): bool
    {
        return isset(self::$writtenVars[$name]) || !$this->has($name) || $this->isLoadedVar($name);
    }

    /**
     * @param string $filename
     * @param string|null $basePath
     * @return string
     */
    private function fullpathFor(string $filename, ?string $basePath = null): string
    {
        $basePath ??= getcwd();
        $fullpath = realpath(rtrim(rtrim((string) $basePath, '\\/') . "/{$filename}", '\\/'));
        if (($fullpath === false) || !is_file($fullpath) || !is_readable($fullpath)) {
            return '';
        }

        return $fullpath;
    }

    /**
     * @return Dotenv
     */
    private function dotEnv(): Dotenv
    {
        $dotEnv = $this->dotenv ?? self::$defaultDotEnv;
        if ($dotEnv === null) {
            self::$defaultDotEnv = new Dotenv();
            self::$defaultDotEnv->usePutenv(true);
            $dotEnv = self::$defaultDotEnv;
        }

        return $dotEnv;
    }
}
