<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Config;

use Composer\Util\Filesystem as ComposerFilesystem;
use WeCodeMore\WpStarter\Step\OptionalStep;
use WeCodeMore\WpStarter\Util\DbChecker;
use WeCodeMore\WpStarter\Util\Filesystem;
use WeCodeMore\WpStarter\Util\Paths;
use WeCodeMore\WpStarter\Util\WpVersion;

/**
 * All this class methods receive a "$value" coming from JSON, so we don't have type safety.
 * Methods will check the type and act accordingly.
 */
final readonly class Validator
{
    /**
     * @param Paths $paths
     * @param ComposerFilesystem $filesystem
     */
    public function __construct(
        private Paths $paths,
        private ComposerFilesystem $filesystem
    ) {
    }

    /**
     * Validate the "prevent overwrite" setting.
     *
     * It is expected either:
     * - an array of paths, relative to root and possibly using glob patterns, to never overwrite;
     * - the word "ask", which means ask the user in case of existing file;
     * - a boolean(-like), which enables or not overwrite protection.
     *
     * @param mixed $value
     * @return Result
     */
    public function validateOverwrite(mixed $value): Result
    {
        if ($value === null) {
            return Result::none();
        }

        if (is_array($value)) {
            return $this->validateGlobPathArray($value);
        }

        return $this->validateBoolOrAsk($value);
    }

    /**
     * Validate an array of custom steps to process.
     *
     * It is expected an array of class names implementing step interface.
     * A single class name is accepted and transparently converted to a one-item array.
     *
     * @param mixed $value
     * @return Result
     */
    public function validateSteps(mixed $value): Result
    {
        if ($this->isFalsy($value)) {
            return Result::none();
        }

        if (!is_array($value)) {
            return Result::errored('Steps config must be an array.');
        }

        $steps = [];
        foreach ($value as $name => $step) {
            if (!is_string($step) || !$this->isValidEntityName($step)) {
                continue;
            }

            $step = ltrim(trim($step), '\\');
            $name = is_string($name)
                ? trim($name)
                : basename(str_replace('\\', '/', $step));

            if (strtolower($name) === 'config') {
                return Result::errored("The word 'config' can not be used as step name.");
            }

            $steps[$name] = $step;
        }

        if ($steps === []) {
            return Result::errored('No valid step classes provided.');
        }

        return Result::ok($steps);
    }

    /**
     * Validate custom scripts that are callback executed either before or after each step.
     *
     * It is expected an associative array where the keys are strings that starts with either
     * "pre-" or "post-" followed by the name of target step and values are either a callback or
     * an array of callbacks.
     *
     * @param mixed $value
     * @return Result
     */
    public function validateScripts(mixed $value): Result
    {
        if ($this->isFalsy($value)) {
            return Result::ok([]);
        }

        $error = 'Scripts config must an array where keys are script names (start with "pre-" or '
            . '"post-" and values are a single callback or a list of callbacks.';

        if (!is_array($value)) {
            return Result::errored($error);
        }

        $allScripts = [];

        foreach ($value as $name => $scripts) {
            if (!is_string($name) || (preg_match('~^(?:pre|post)\-.+$~i', $name) !== 1)) {
                return Result::errored($error);
            }

            $name = strtolower($name);

            if (is_string($scripts) && $this->isCallback($scripts)) {
                $allScripts[$name] = [$scripts];
                continue;
            }

            if (!is_array($scripts)) {
                return Result::errored($error);
            }

            $validScripts = array_filter($scripts, $this->isCallback(...));
            if ($validScripts !== []) {
                $allScripts[$name] = array_values($validScripts);
            }
        }

        if ($allScripts === []) {
            return Result::errored('No valid scripts provided.');
        }

        return Result::ok($allScripts);
    }

    /**
     * @param mixed $value
     * @return Result
     */
    public function validateDbCheck(mixed $value): Result
    {
        $checks = [DbChecker::CHECK_MYSQLI, DbChecker::CHECK_MYSQLCHECK, DbChecker::CHECK_AUTO];
        $checkString = is_string($value) ? strtolower($value) : '';
        if (in_array($checkString, $checks, true)) {
            return Result::ok($checkString);
        }

        return $this->validateBool($value);
    }

    /**
     * @param mixed $value
     * @return Result
     *
     * phpcs:disable SlevomatCodingStandard.Complexity.Cognitive
     */
    public function validateDropins(mixed $value): Result
    {
        // phpcs:enable SlevomatCodingStandard.Complexity.Cognitive

        if ($this->isFalsy($value)) {
            return Result::none();
        }

        if (!is_array($value) && !is_string($value)) {
            return Result::errored('Dropins config must be an array.');
        }

        $dropins = [];
        foreach ((array) $value as $basename => $dropin) {
            $dropin = $this->validateUrlOrPath($dropin)->unwrapOrFallback(null);
            if (($dropin === '') || !is_string($dropin)) {
                continue;
            }
            if (is_numeric($basename)) {
                $basename = (filter_var($dropin, FILTER_VALIDATE_URL) !== false)
                    ? basename((string) parse_url($dropin, PHP_URL_PATH))
                    : basename($dropin);
            }
            if ($basename !== '') {
                $dropins[$basename] = $dropin;
            }
        }

        return ($dropins !== [])
            ? Result::ok($dropins)
            : Result::errored('No valid dropins provided.');
    }

    /**
     * Validate the operation to apply for "content dev".
     *
     * @param mixed $value
     * @return Result
     */
    public function validateContentDevOperation(mixed $value): Result
    {
        return $this->validateOperation(Config::CONTENT_DEV_OPERATION, $value);
    }

    /**
     * Validate the operation to apply for "content dev".
     *
     * @param mixed $value
     * @return Result
     */
    public function validateDropinsOperation(mixed $value): Result
    {
        return $this->validateOperation(Config::DROPINS_OPERATION, $value);
    }

    /**
     * Validate WP version.
     *
     * Checks that given value represent a valid WP version. It does not check that the version
     * actually exists, just that the value _looks like_ valid version, e.g "4.9.8" or "1.0-alpha".
     * Something like "8.5.1.5" will be considered valid, even if that version does not exist (yet).
     * The returned result in case of success wraps a normalized value in the form "x.x.x".
     *
     * @param mixed $value
     * @return Result
     */
    public function validateWpVersion(mixed $value): Result
    {
        if ($value === null) {
            return Result::none();
        }

        if (!is_string($value) && !is_int($value)) {
            return Result::errored('WP version is expected to be a string or an integer.');
        }

        $normalized = WpVersion::normalize((string) $value);
        if ($normalized === '') {
            return Result::errored("{$value} does not represent a valid WP version.");
        }

        return Result::ok($normalized);
    }

    /**
     * Generic validator that checks given value is either: a boolean, a valid URL, a valid path,
     * or the word "ask".
     *
     * @param mixed $value
     * @return Result
     */
    public function validateBoolOrAskOrUrlOrPath(mixed $value): Result
    {
        $boolOrAskOrUrl = $this->validateBoolOrAskOrUrl($value);
        if ($boolOrAskOrUrl->notEmpty()) {
            return $boolOrAskOrUrl;
        }

        if (!is_string($value)) {
            return Result::errored(
                sprintf(
                    'Given value must be either a valid URL, a valid path, or a boolean, or "%s".',
                    OptionalStep::ASK
                )
            );
        }

        return $this->validatePath($value);
    }

    /**
     * Generic validator that checks given value is either: a boolean, a valid URL, or the word
     * "ask".
     *
     * @param mixed $value
     * @return Result
     */
    public function validateBoolOrAskOrUrl(mixed $value): Result
    {
        $boolOrAsk = $this->validateBoolOrAsk($value);

        if ($boolOrAsk->notEmpty()) {
            return $boolOrAsk;
        }

        if (is_string($value)) {
            return $this->validateUrl(trim($value));
        }

        return Result::errored(
            sprintf(
                'Given value must be either a valid URL, a boolean or "%s".',
                OptionalStep::ASK
            )
        );
    }

    /**
     * Generic validator that checks given value is either: a boolean or the word "ask".
     *
     * @param mixed $value
     * @return Result
     */
    public function validateBoolOrAsk(mixed $value): Result
    {
        if ($value === OptionalStep::ASK) {
            return Result::ok(OptionalStep::ASK);
        }

        return $this->validateBool($value);
    }

    /**
     * Generic validator that checks given value is either a valid URL or a valid path.
     *
     * @param mixed $value
     * @return Result
     */
    public function validateUrlOrPath(mixed $value): Result
    {
        $url = $this->validateUrl($value);
        if ($url->notEmpty()) {
            return $url;
        }

        return $this->validatePath($value);
    }

    /**
     * Validate given value is a valid path, i.e. existing file or folder.
     *
     * @param mixed $value
     * @return Result
     */
    public function validatePath(mixed $value): Result
    {
        if ($value === null) {
            return Result::none();
        }

        /** @var string|null $path */
        $path = $this->validateDirName($value)->unwrapOrFallback();

        if (($path ?? '') === '') {
            return Result::errored('Given value must be the path to an existing file or folder.');
        }

        $fullpath = $this->filesystem->isAbsolutePath($path)
            ? $path
            : $this->paths->root($this->filesystem->normalizePath("/{$path}"));

        return is_file($fullpath) || is_dir($fullpath)
            ? Result::ok($fullpath)
            : Result::errored('Given value must be the path to an existing file or folder.');
    }

    /**
     * Validate given value is a valid file name.
     *
     * Unfortunately there's no real effective way to check if a string will make a valid file name
     * in PHP. We know some characters are invalid, but some combinations of valid characters are
     * invalid names. E.g. spaces and dots are valid characters, but a string made entirely of dots
     * and spaces is not a valid file name. On top of that PHP has issues with UTF-8 names.
     *
     * This method tries its best to return error in case of clearly wrong file names.
     *
     * @param mixed $value
     * @return Result
     */
    public function validateFileName(mixed $value): Result
    {
        if (!is_string($value)) {
            return Result::errored('A file name must be in a string.');
        }

        $normalized = $this->filesystem->normalizePath($value);
        if ($normalized === '') {
            return Result::errored("{$value} is not a valid file name.");
        }

        // "prefix" necessary because pathinfo does not work well with entirely non-ASCII names.
        $basename = pathinfo("prefix{$normalized}", PATHINFO_BASENAME);
        if ($basename !== "prefix{$normalized}") {
            return Result::errored("{$value} is not a valid file name.");
        }

        $regex = '~(\$|\+|\!|\*|\(|\)|,|\{|\}|\||\^|\[|\]|`|"|\>|\<|\#|;|\?|\:|&|\')~';
        $hasInvalidChars = preg_match($regex, $normalized) === 1;

        if (
            $hasInvalidChars
            || (str_replace([' ', '.', '~', '%', '@', '='], '', $normalized) === '')
            || str_contains($normalized, '..')
        ) {
            return Result::errored("{$value} is not a valid file name.");
        }

        return Result::ok($normalized);
    }

    /**
     * Validate given value is a valid folder name. No check is done if the folder actually exist.
     *
     * This relies on "validateFileName" method, and so its limitations apply here as well.
     *
     * @param mixed $value
     * @return Result
     * @see Validator::validateFileName()
     *
     * phpcs:disable SlevomatCodingStandard.Complexity.Cognitive
     */
    public function validateDirName(mixed $value): Result
    {
        // phpcs:enable SlevomatCodingStandard.Complexity.Cognitive
        if (!is_string($value)) {
            return Result::errored('Folder name must be in a string.');
        }

        if (in_array($value, ['.', './', '/'], true)) {
            return Result::ok($value);
        }

        $normalized = $this->filesystem->normalizePath($value);
        if ($normalized === '') {
            return Result::errored("{$value} is not a valid folder name.");
        }

        $trimmed = $normalized;
        $startWithSlash = $trimmed[0] === '/';
        if ($startWithSlash) {
            $trimmed = (substr($trimmed, 1) ?: '');
        }

        $relStartMatch = [];
        while (
            !$startWithSlash
            && (preg_match('~^\.{1,2}/(.+)?~', $trimmed, $relStartMatch) === 1)
        ) {
            $trimmed = $relStartMatch[1] ?? '';
        }

        if (!str_contains($trimmed, '/')) {
            if (!$this->validateFileName($trimmed)->notEmpty()) {
                return Result::errored("{$value} is not a valid folder name.");
            }

            return Result::ok($normalized);
        }

        // extract a prefix being a protocol://, protocol:, protocol://drive: or simply drive:
        $regex = '{^(?:[0-9a-z]{2,}+:(?://(?:[a-z]:)?)?|[a-z]:)(?:/?(.+))+}i';
        if (
            ($trimmed === $normalized)
            && (preg_match($regex, $trimmed, $driveStartMatch) === 1)
        ) {
            $trimmed = $driveStartMatch[1];
        }

        foreach (explode('/', $trimmed) as $part) {
            if (!$this->validateFileName($part)->notEmpty()) {
                return Result::errored("{$value} is not a valid folder name.");
            }
        }

        return Result::ok($normalized);
    }

    /**
     * Validate given value is a valid glob path.
     *
     * Similar to validateDirName() and validateFileName() (that are used for the check) the method
     * checks if a path looks like a valid path to be used in glob function in PHP.
     *
     * @param mixed $value
     * @return Result
     * @see Validator::validateFileName()
     * @see Validator::validateDirName()
     */
    public function validateGlobPath(mixed $value): Result
    {
        if (!is_string($value) || ($value === '')) {
            return Result::errored("Glob path must be in a non-empty string.");
        }

        if (
            (str_replace(['*', '.', '/', '?'], '', $value) === '')
            && !str_contains($value, '..')
            && !str_contains($value, '//')
        ) {
            return Result::ok($value);
        }

        $path1 = str_replace(['*', '?', '[', ']'], ['aa', 'a', '', ''], $value);

        $valid = (str_contains($path1, '/') || str_contains($path1, '\\'))
            ? $this->validateDirName($path1)
            : $this->validateFileName($path1);

        if ($valid->notEmpty()) {
            return Result::ok($value);
        }

        return Result::errored("{$value} is not a valid glob path.");
    }

    /**
     * Validate given value to be an array of valid glob paths.
     *
     * Basically applies validateGlobPath() on each item of given array.
     *
     * @param mixed $value
     * @return Result
     * @see Validator::validateGlobPath()
     */
    public function validateGlobPathArray(mixed $value): Result
    {
        if (($value === null) || ($value === [])) {
            return Result::none();
        }

        if (!is_array($value)) {
            return Result::errored('Expected an array of glob paths, given value is not an array.');
        }

        $validated = [];
        foreach ($value as $maybePath) {
            $validatedPath = $this->validateGlobPath($maybePath);
            if ($validatedPath->notEmpty()) {
                $validated[] = $validatedPath->unwrap();
            }
        }

        if ($validated === []) {
            return Result::errored(
                'None of the items of provided array represent a valid glob path.'
            );
        }

        return Result::ok($validated);
    }

    /**
     * Validate given value to be a valid URL.
     *
     * @param mixed $value
     * @return Result
     */
    public function validateUrl(mixed $value): Result
    {
        if ($this->isFalsy($value)) {
            return Result::none();
        }

        if (!is_string($value)) {
            return Result::errored('URL must be in a string.');
        }

        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            return Result::errored("{$value} is not a valid URL.");
        }

        return Result::ok($value);
    }

    /**
     * Validate given value to be a boolean-like value.
     *
     * Beside of actual booleans, strings "true" / "false", "yes" / "no", "on" / "off" and
     * integers 0 / 1 are all valid input and returned result will return a values cast to bool.
     *
     * @param mixed $value
     * @return Result
     */
    public function validateBool(mixed $value): Result
    {
        if (in_array($value, [null, ''], true)) {
            return Result::errored('Given value does not represent a boolean.');
        }

        $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($bool === null) {
            return Result::errored('Given value does not represent a boolean.');
        }

        return Result::ok($bool);
    }

    /**
     * Validate given value to be either and integer, a float or a string representing them.
     *
     * In case of success the returned result will return a values cast to int.
     *
     * @param mixed $value
     * @return Result
     */
    public function validateInt(mixed $value): Result
    {
        return is_numeric($value)
            ? Result::ok((int) $value)
            : Result::errored('Given value does not represent an integer.');
    }

    /**
     * Checks given value is an array.
     *
     * Because associative array are accepted, and because "raw" values comes form JSON, instances
     * of `stdClass` are accepted and items extracted from there.
     *
     * @param mixed $value
     * @return Result
     */
    public function validateArray(mixed $value): Result
    {
        if ($value instanceof \stdClass) {
            $value = get_object_vars($value);
        }

        return is_array($value)
            ? Result::ok($value)
            : Result::errored('Given value is not, nor can be converted to, an array.');
    }

    /**
     * @param mixed $script
     * @return bool
     */
    private function isCallback(mixed $script): bool
    {
        if (!is_callable($script, true)) {
            return false;
        }

        if (is_callable($script)) { // @phpstan-ignore-line
            return true;
        }

        /** @var string|array{string|object, string}|object $script */

        if (is_array($script)) { // @phpstan-ignore-line
            return is_string($script[0])
                && $this->isValidEntityName($script[0])
                && $this->isValidEntityName($script[1], false);
        }

        if (!is_string($script)) {
            return false;
        }

        if (preg_match('/^([^:]+)::([^:]+)$/', $script, $matches)) {
            return $this->isValidEntityName($matches[1])
                && $this->isValidEntityName($matches[2], false);
        }

        return $this->isValidEntityName($script);
    }

    /**
     * @param string $value
     * @param bool $namespace
     * @return bool
     */
    private function isValidEntityName(string $value, bool $namespace = true): bool
    {
        $parts = $namespace ? explode('\\', ltrim($value, '\\')) : [$value];
        foreach ($parts as $part) {
            if (preg_match('/^[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*$/', $part) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * Validate the operation to apply for "content dev".
     *
     * WP Starter allows to have plugins, themes and mu-plugins in the same folder of the project
     * itself. For WordPress to be able to recognize those, it is needed they are placed in the
     * wp-content folder, which will also contains 3rd party plugins, themes and mu-plugins pulled
     * via Composer. To keep things separated, and easily managed via Git, WP Starter allows
     * "1st hand" content to be placed in a separate folder of the project and then either
     * symlinked or copied into wp-content folder.
     *
     * This setting tells WP starter what to do: symlink (default) or copy the files.
     * It is accepted:
     * - the word "auto"
     * - the word "symlink"
     * - the word "copy"
     * - the word "none", which means do nothing
     * - boolean true, which means default operation, i.e. "auto"
     * - boolean false, which means do nothing
     *
     * @param string $label
     * @param mixed $value
     * @return Result
     */
    private function validateOperation(string $label, mixed $value): Result
    {
        if ($value === null) {
            return Result::none();
        }

        if ($value === OptionalStep::ASK) {
            return Result::ok($value);
        }

        if (is_string($value)) {
            $value = trim(strtolower($value));
        }

        if (in_array($value, Filesystem::OPERATIONS, true)) {
            return Result::ok($value);
        }

        $bool = $this->validateBool($value);
        if (!$bool->either(true, false)) {
            return Result::errored(
                sprintf(
                    '"%s" configuration must be either: "%s", "%s", true or false.',
                    $label,
                    implode('", "', Filesystem::OPERATIONS),
                    OptionalStep::ASK
                )
            );
        }

        return $bool->is(true)
            ? Result::ok(Filesystem::OP_AUTO)
            : Result::ok(Filesystem::OP_NONE);
    }

    /**
     * @param mixed $value
     * @return bool
     */
    private function isFalsy(mixed $value): bool
    {
        return !((bool) $value);
    }
}
