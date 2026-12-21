<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Env;

/**
 * Filters to set assign proper types to env variables.
 *
 * Env variables are always strings. WP Starter uses env variables to store WordPress configuration
 * constants, but those might need to be set with different types. E.g. an env var "false" needs to
 * be set as _boolean_ `false`, even because PHP evaluates "false" string as true.
 *
 * This class provides a way to filter variable and assign proper type. This class is not aware of
 * the "conversion strategy" to use, that is passed beside the input value to class methods.
 * The strategy to use is defined in the `WordPressEnvBridge` class constants.
 */
final readonly class Filters
{
    /**
     * @param string $name
     * @return FilterType|null
     */
    public static function resolveFilterName(string $name): ?FilterType
    {
        $type = FilterType::tryFrom(strtolower(trim($name)));

        return ($type === FilterType::TablePrefix) ? null : $type;
    }

    /**
     * @param FilterType $type
     * @param mixed $value
     * @return int|float|bool|string|null
     */
    public function filter(FilterType $type, mixed $value): bool|int|float|string|null
    {
        try {
            return $this->applyFilter($type, $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param FilterType $type
     * @param mixed $value
     * @return int|float|bool|string
     */
    private function applyFilter(FilterType $type, mixed $value): bool|int|float|string
    {
        return match ($type) {
            FilterType::Bool => $this->filterBool($value),
            FilterType::Int => $this->filterInt($value),
            FilterType::Float => $this->filterFloat($value),
            FilterType::String => $this->filterString($value),
            FilterType::RawString => $this->filterRawString($value),
            FilterType::IntOrBool => $this->filterIntOrBool($value),
            FilterType::StringOrBool => $this->filterStringOrBool($value),
            FilterType::OctalMod => $this->filterOctalMod($value),
            FilterType::Path => $this->filterPath($value),
            FilterType::Url => $this->filterUrl($value),
            FilterType::Host => $this->filterHost($value),
            FilterType::TablePrefix => $this->filterTablePrefix($value),
        };
    }

    /**
     * @param mixed $value
     * @return bool
     */
    private function filterBool(mixed $value): bool
    {
        if (in_array($value, ['', null], true)) {
            throw new \Exception('Invalid bool.');
        }

        $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($bool === null) {
            throw new \Exception('Invalid bool.');
        }

        return $bool;
    }

    /**
     * @param mixed $value
     * @return int
     */
    private function filterInt(mixed $value): int
    {
        if (!is_numeric($value) && !is_bool($value)) {
            throw new \Exception('Invalid integer.');
        }

        return (int) $value;
    }

    /**
     * @param mixed $value
     * @return float
     */
    private function filterFloat(mixed $value): float
    {
        if (!is_numeric($value)) {
            throw new \Exception('Invalid float.');
        }

        return (float) $value;
    }

    /**
     * @param mixed $value
     * @return string
     */
    private function filterString(mixed $value): string
    {
        if (!is_scalar($value)) {
            throw new \Exception('Invalid scalar.');
        }

        return strip_tags((string) $value);
    }

    /**
     * @param mixed $value
     * @return string
     */
    private function filterRawString(mixed $value): string
    {
        if (!is_scalar($value)) {
            throw new \Exception('Invalid scalar.');
        }

        return (string) $value;
    }

    /**
     * @param mixed $value
     * @return bool|int
     */
    private function filterIntOrBool(mixed $value): bool|int
    {
        return is_numeric($value) ? $this->filterInt($value) : $this->filterBool($value);
    }

    /**
     * @param mixed $value
     * @return bool|string
     */
    private function filterStringOrBool(mixed $value): bool|string
    {
        $var = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return ($var === null) ? $this->filterString($value) : $this->filterBool($value);
    }

    /**
     * @param mixed $value
     * @return int
     */
    private function filterOctalMod(mixed $value): int
    {
        if (is_int($value) && ($value >= 0) && ($value <= 0777)) {
            return $value;
        }

        if (!is_string($value) || (preg_match('/^[0-7]{1,4}$/', trim($value)) !== 1)) {
            throw new \Exception('Invalid octal mod.');
        }

        $mod = (int) octdec(trim($value));
        if ($mod > 0777) {
            throw new \Exception('Invalid octal mod.');
        }

        return $mod;
    }

    /**
     * @param mixed $value
     * @return string
     */
    private function filterPath(mixed $value): string
    {
        if (!is_string($value)) {
            throw new \Exception('Invalid string.');
        }

        if (preg_match('~[\x00-\x1F\x7F]~', $value) === 1) {
            throw new \Exception('Invalid path.');
        }

        return $value;
    }

    /**
     * @param mixed $value
     * @return string
     */
    private function filterUrl(mixed $value): string
    {
        if (!is_string($value)) {
            throw new \Exception('Invalid string.');
        }

        $filtered = filter_var($value, FILTER_SANITIZE_URL, FILTER_NULL_ON_FAILURE);
        if (($filtered === null) || ($filtered === '')) {
            throw new \Exception('Invalid URL.');
        }

        return $filtered;
    }

    /**
     * @param mixed $value
     * @return string
     */
    private function filterHost(mixed $value): string
    {
        if (!is_string($value)) {
            throw new \Exception('Invalid string.');
        }

        // Supports things like: `host`, `host:port`, `host:/path/to/socket`, `[ipv6]:port`, etc.
        $host = $value;
        $socket = '';
        if (str_contains($host, ':/')) {
            [$host, $socket] = explode(':/', $host, 2);
            if (($host === '') && ($socket === '')) {
                throw new \Exception('Invalid host string.');
            }
            if ($socket !== '') {
                $socket = $this->filterPath($socket);
            }
            if ($host === '') {
                return ':/' . $this->filterPath($socket);
            }
        }

        if (preg_match('~^(?<host>.+?)(?::(?<port>\d+))?$~', $host, $matches) !== 1) {
            throw new \Exception('Invalid host.');
        }
        $port = $matches['port'] ?? '';
        if (($port !== '') && (((int) $port < 1) || ((int) $port > 65535))) {
            throw new \Exception('Invalid host port.');
        }

        $validated = $matches['host'];
        $this->validateHostName($validated);
        if ($port !== '') {
            $validated .= ":{$port}";
        }
        if ($socket !== '') {
            $validated .= ":/{$socket}";
        }

        return $validated;
    }

    /**
     * @param string $host
     * @return void
     */
    private function validateHostName(string $host): void
    {
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            if (filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
                throw new \Exception('Invalid IPv6.');
            }
            return;
        }

        if (preg_replace('~[0-9]|\.~', '', $host) === '') {
            if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
                throw new \Exception('Invalid IPv4.');
            }
            return;
        }

        if (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            throw new \Exception('Invalid host.');
        }
    }

    /**
     * @param mixed $value
     * @return string
     */
    private function filterTablePrefix(mixed $value): string
    {
        if (($value === '') || !is_string($value)) {
            return 'wp_';
        }

        return (string) preg_replace('#\W#', '', $value);
    }
}
