<?php

declare(strict_types=1);

namespace WeCodeMore\WpStarter;

use Composer\IO\IOInterface;
use WeCodeMore\WpStarter\Util\Locator;

final readonly class ConfigPrinter
{
    private Config\Config $config;
    private Util\Paths $paths;
    private IOInterface $io;

    /**
     * @param Locator $locator
     */
    public function __construct(Locator $locator)
    {
        $this->config = $locator->config();
        $this->paths = $locator->paths();
        $this->io = $locator->composerIo();
    }

    /**
     * @param string|null $param
     * @return void
     */
    public function printConfig(string|null $param = null): void
    {
        $parts = ($param === null) ? [] : explode('.', $param);

        if (strtolower($parts[0] ?? '') !== 'paths') {
            $this->doPrintConfig(...$parts);

            return;
        }

        array_shift($parts);
        if (count($parts) > 1) {
            throw new \Error($this->pathsErrorMessage(implode('.', $parts)));
        }

        $this->doPrintPaths($parts[0] ?? null);
    }

    /**
     * @param string ...$tokens
     * @return void
     */
    private function doPrintConfig(string ...$tokens): void
    {
        $value = $this->config->toArray();

        $traversed = [];
        foreach ($tokens as $key) {
            $parent = implode('.', $traversed);
            if (!is_array($value)) {
                throw new \Error(sprintf("Invalid config, '%s' has no nested values.", $parent));
            }
            if (!array_key_exists($key, $value)) {
                throw new \Error($this->configErrorMessage($key, $parent, $value));
            }

            $traversed[] = $key;
            $value = $value[$key];
        }

        $this->io->write($this->encode($value, implode('.', $tokens)));
    }

    /**
     * @param string|null $path
     * @return void
     */
    private function doPrintPaths(string|null $path): void
    {
        $array = $this->paths->toArray();

        if (($path === null) || array_key_exists($path, $array)) {
            $value = ($path === null) ? $array : $array[$path];
            $this->io->write($this->encode($value, $path ?? ''));

            return;
        }

        $allKeys = array_keys($array);
        $suggestions = $this->findSuggestions($path, $allKeys);
        $suggestion = null;
        if ($suggestions !== null) {
            $fullKeys = array_map(static fn (string $str) => "paths.{$str}", $suggestions);
            $any = count($fullKeys) > 1 ? 'any of ' : '';
            $suggestion = sprintf("did you mean %s`%s`?", $any, implode('`, `', $fullKeys));
        }

        throw new \Error($this->pathsErrorMessage($path, $suggestion));
    }

    /**
     * @param string $key
     * @param string $parent
     * @param array<mixed> $value
     * @return string
     */
    private function configErrorMessage(string $key, string $parent, array $value): string
    {
        $top = ($parent === '') ? '' : sprintf(" in '%s'", $parent);

        $keys = array_map(
            static fn (string $key) => ($top === '') ? $key : "{$parent}.{$key}",
            array_keys($value)
        );

        $keysCount = count($keys);

        $suggestion = null;
        if (($keysCount > 1) && ($parent === '')) {
            $suggestions = $this->findSuggestions($key, array_keys($value));
            if ($suggestions !== null) {
                $suggestion = sprintf(
                    "did you mean %s'%s'?",
                    (count($suggestions) > 1) ? 'any of ' : '',
                    implode("', '", $suggestions)
                );
            }
        }

        $suggestion = match (true) {
            ($suggestion !== null) => $suggestion,
            ($keysCount > 1) => sprintf("please provide any of '%s'", implode("', '", $keys)),
            ($keysCount === 1) => sprintf("did you mean '%s'?", $keys[0]),
            default => sprintf("'%s' has no nested values", $parent),
        };

        return sprintf("Invalid config '%s'%s, %s", $key, $top, $suggestion);
    }

    /**
     * @param string $path
     * @param string|null $suggestion
     * @return string
     */
    private function pathsErrorMessage(string $path, ?string $suggestion = null): string
    {
        if ($suggestion === null) {
            $allKeys = array_keys($this->paths->toArray());
            $fullKeys = array_map(static fn (string $str) => "paths.{$str}", $allKeys);
            $last = array_pop($fullKeys);
            $suggestion = sprintf(
                "please provide just `paths`, or any of `%s`, or `%s`.",
                implode("`, `", $fullKeys),
                $last
            );
        }

        return sprintf('Invalid `paths.%s` key provided, %s', $path, $suggestion);
    }

    /**
     * @param string $key
     * @param list<string> $validKeys
     * @return non-empty-list<string>|null
     */
    private function findSuggestions(string $key, array $validKeys): array|null
    {
        $found = [];
        $start = [];
        $useStart = strlen($key) > 3;
        foreach ($validKeys as $candidate) {
            $distance = levenshtein($key, $candidate);
            if ($distance < 3) {
                $found[] = compact('distance', 'candidate');
            }
            if ($useStart && str_starts_with($candidate, $key)) {
                $start[] = ['distance' => strlen($candidate), 'candidate' => $candidate];
            }
        }
        if ($found === []) {
            $found = $start;
        }
        if (($found === []) || (count($found) > 4)) {
            return null;
        }
        usort(
            $found,
            static fn (array $left, array $right) => $left['distance'] <=> $right['distance']
        );

        return array_column($found, 'candidate');
    }

    /**
     * @param mixed $value
     * @param string $key
     * @return string
     */
    private function encode(mixed $value, string $key): string
    {
        if (
            ($value !== null)
            && !is_scalar($value)
            && !is_array($value)
            && !($value instanceof \JsonSerializable)
        ) {
            throw new \Error(sprintf("Configuration '%s' is not JSON-encodable.", $key));
        }

        return json_encode(
            $value,
            JSON_THROW_ON_ERROR |
            JSON_UNESCAPED_SLASHES |
            JSON_UNESCAPED_LINE_TERMINATORS |
            JSON_UNESCAPED_UNICODE
        );
    }
}
