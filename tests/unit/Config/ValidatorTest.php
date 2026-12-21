<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Config;

use Composer\Util\Filesystem as ComposerFilesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Result;
use WeCodeMore\WpStarter\Config\Validator;
use WeCodeMore\WpStarter\Step\OptionalStep;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Util\DbChecker;
use WeCodeMore\WpStarter\Util\Filesystem;

#[CoversClass(Validator::class)]
class ValidatorTest extends TestCase
{
    private const INVALID = '__invalid__';

    #[Test]
    #[DataProvider('boolProvider')]
    public function validateBoolAcceptsBoolLikeValues(mixed $value, mixed $expected): void
    {
        $this->assertResult($expected, $this->factoryValidator()->validateBool($value));
    }

    #[Test]
    #[DataProvider('boolOrAskProvider')]
    public function validateBoolOrAskAcceptsAskOrBool(mixed $value, mixed $expected): void
    {
        $this->assertResult($expected, $this->factoryValidator()->validateBoolOrAsk($value));
    }

    #[Test]
    #[DataProvider('operationProvider')]
    public function validateOperationsAcceptsKnownOperationsOrBool(
        mixed $value,
        string $expected
    ): void {

        $validator = $this->factoryValidator();

        $this->assertResult($expected, $validator->validateContentDevOperation($value));
        $this->assertResult($expected, $validator->validateDropinsOperation($value));
    }

    #[Test]
    public function validateOperationsWithNullIsEmpty(): void
    {
        $validator = $this->factoryValidator();

        $this->assertEmptyResult($validator->validateContentDevOperation(null));
        $this->assertEmptyResult($validator->validateDropinsOperation(null));
    }

    #[Test]
    #[DataProvider('dbCheckProvider')]
    public function validateDbCheckAcceptsHealthOrBool(mixed $value, mixed $expected): void
    {
        $this->assertResult($expected, $this->factoryValidator()->validateDbCheck($value));
    }

    #[Test]
    #[DataProvider('wpVersionProvider')]
    public function validateWpVersionNormalizesVersions(mixed $value, string $expected): void
    {
        $this->assertResult($expected, $this->factoryValidator()->validateWpVersion($value));
    }

    #[Test]
    public function validateWpVersionWithNullIsEmpty(): void
    {
        $this->assertEmptyResult($this->factoryValidator()->validateWpVersion(null));
    }

    #[Test]
    #[DataProvider('urlProvider')]
    public function validateUrlAcceptsOnlyValidUrls(mixed $value, string $expected): void
    {
        $this->assertResult($expected, $this->factoryValidator()->validateUrl($value));
    }

    #[Test]
    public function validateUrlWithEmptyValueIsEmpty(): void
    {
        $this->assertEmptyResult($this->factoryValidator()->validateUrl(''));
        $this->assertEmptyResult($this->factoryValidator()->validateUrl(null));
    }

    #[Test]
    public function validateBoolOrAskOrUrlKeepsUrlCase(): void
    {
        $result = $this->factoryValidator()->validateBoolOrAskOrUrl(' https://Example.com/Env ');

        static::assertTrue($result->is('https://Example.com/Env'));
    }

    #[Test]
    #[DataProvider('fileNameProvider')]
    public function validateFileNameRejectsUnsafeNames(mixed $value, string $expected): void
    {
        $this->assertResult($expected, $this->factoryValidator()->validateFileName($value));
    }

    #[Test]
    #[DataProvider('dirNameProvider')]
    public function validateDirNameNormalizesValidNames(mixed $value, string $expected): void
    {
        $this->assertResult($expected, $this->factoryValidator()->validateDirName($value));
    }

    #[Test]
    public function validatePathResolvesExistingPathsToAbsolute(): void
    {
        $root = $this->createTempDir();
        $this->createFiles($root, ['wps-validator-dir/wps-validator-file.txt' => 'x']);
        $validator = $this->factoryValidator($root);

        $relativeDir = $validator->validatePath('wps-validator-dir');
        $relativeFile = $validator->validatePath('./wps-validator-dir/wps-validator-file.txt');
        $absoluteFile = $validator->validatePath("{$root}/wps-validator-dir/wps-validator-file.txt");

        static::assertTrue($relativeDir->is("{$root}/wps-validator-dir"));
        static::assertTrue($relativeFile->is("{$root}/wps-validator-dir/wps-validator-file.txt"));
        static::assertTrue($absoluteFile->is("{$root}/wps-validator-dir/wps-validator-file.txt"));
    }

    #[Test]
    public function validatePathRejectsMissingOrInvalidPaths(): void
    {
        $root = $this->createTempDir();
        $validator = $this->factoryValidator($root);

        $this->assertResult(self::INVALID, $validator->validatePath('wps-validator-missing'));
        $this->assertResult(self::INVALID, $validator->validatePath("{$root}/missing.txt"));
        $this->assertResult(self::INVALID, $validator->validatePath(['foo']));
        $this->assertResult(self::INVALID, $validator->validatePath(''));
    }

    #[Test]
    public function validatePathWithNullIsEmpty(): void
    {
        $this->assertEmptyResult($this->factoryValidator()->validatePath(null));
    }

    #[Test]
    public function validatePathResolvesRelativePathsAgainstRootNotCwd(): void
    {
        $root = $this->createTempDir();
        $cwd = $this->createTempDir();
        $this->createFiles($cwd, ['only-in-cwd/file.txt' => 'x']);
        $validator = $this->factoryValidator($root);

        $currentCwd = (string) getcwd();
        chdir($cwd);
        try {
            $dir = $validator->validatePath('only-in-cwd');
            $file = $validator->validatePath('only-in-cwd/file.txt');
        } finally {
            chdir($currentCwd);
        }

        $this->assertResult(self::INVALID, $dir);
        $this->assertResult(self::INVALID, $file);
    }

    #[Test]
    public function validateUrlOrPathAcceptsBoth(): void
    {
        $root = $this->createTempDir();
        $this->createFiles($root, ['file.txt' => 'x']);
        $validator = $this->factoryValidator($root);

        $url = 'https://example.com/x';
        $this->assertResult($url, $validator->validateUrlOrPath($url));
        $this->assertResult("{$root}/file.txt", $validator->validateUrlOrPath("{$root}/file.txt"));
        $this->assertResult(self::INVALID, $validator->validateUrlOrPath('wps-validator-missing'));
        $this->assertResult(self::INVALID, $validator->validateUrlOrPath(123));
    }

    #[Test]
    public function validateBoolOrAskOrUrlOrPathAcceptsAllFour(): void
    {
        $root = $this->createTempDir();
        $this->createFiles($root, ['.env.example' => 'X=1']);
        $validator = $this->factoryValidator($root);

        $this->assertResult(true, $validator->validateBoolOrAskOrUrlOrPath('yes'));
        $this->assertResult(OptionalStep::ASK, $validator->validateBoolOrAskOrUrlOrPath(OptionalStep::ASK));
        $this->assertResult(
            'https://example.com/.env',
            $validator->validateBoolOrAskOrUrlOrPath('https://example.com/.env')
        );
        $this->assertResult(
            "{$root}/.env.example",
            $validator->validateBoolOrAskOrUrlOrPath('.env.example')
        );
        $this->assertResult(self::INVALID, $validator->validateBoolOrAskOrUrlOrPath('wps-missing'));
        $this->assertResult(self::INVALID, $validator->validateBoolOrAskOrUrlOrPath(12));
    }

    #[Test]
    #[DataProvider('globPathProvider')]
    public function validateGlobPathAcceptsGlobPatterns(mixed $value, string $expected): void
    {
        $this->assertResult($expected, $this->factoryValidator()->validateGlobPath($value));
    }

    #[Test]
    public function validateGlobPathArrayKeepsOnlyValidPaths(): void
    {
        $validator = $this->factoryValidator();

        $this->assertResult(
            ['foo', '../bar', 'baz/*.php'],
            $validator->validateGlobPathArray(['foo', 'f!oo', '../bar', 'baz/*.php'])
        );
        $this->assertResult(self::INVALID, $validator->validateGlobPathArray(['f!oo', 1]));
        $this->assertResult(self::INVALID, $validator->validateGlobPathArray('*.php'));
        $this->assertEmptyResult($validator->validateGlobPathArray([]));
        $this->assertEmptyResult($validator->validateGlobPathArray(null));
    }

    #[Test]
    #[DataProvider('overwriteProvider')]
    public function validateOverwriteAcceptsBoolAskOrGlobPaths(mixed $value, mixed $expected): void
    {
        $this->assertResult($expected, $this->factoryValidator()->validateOverwrite($value));
    }

    #[Test]
    public function validateOverwriteWithNullIsEmpty(): void
    {
        $this->assertEmptyResult($this->factoryValidator()->validateOverwrite(null));
    }

    #[Test]
    #[DataProvider('stepsProvider')]
    public function validateStepsReturnsStepClassesByName(mixed $value, mixed $expected): void
    {
        $this->assertResult($expected, $this->factoryValidator()->validateSteps($value));
    }

    #[Test]
    public function validateStepsWithEmptyValueIsEmpty(): void
    {
        $this->assertEmptyResult($this->factoryValidator()->validateSteps([]));
        $this->assertEmptyResult($this->factoryValidator()->validateSteps(null));
    }

    #[Test]
    #[DataProvider('scriptsProvider')]
    public function validateScriptsReturnsCallbacksByScriptName(mixed $value, mixed $expected): void
    {
        $this->assertResult($expected, $this->factoryValidator()->validateScripts($value));
    }

    #[Test]
    public function validateScriptsWithEmptyValueIsEmptyArray(): void
    {
        $this->assertResult([], $this->factoryValidator()->validateScripts(null));
        $this->assertResult([], $this->factoryValidator()->validateScripts([]));
    }

    #[Test]
    public function validateDropinsKeysDropinsByBasename(): void
    {
        $root = $this->createTempDir();
        $this->createFiles($root, ['src/db.php' => '<?php', 'src/custom.php' => '<?php']);
        $validator = $this->factoryValidator($root);

        $result = $validator->validateDropins(
            [
                "{$root}/src/db.php",
                'object-cache.php' => 'https://example.com/dropins/cache.php',
                'https://example.com/advanced-cache.php',
                'https://example.com/dropins/maintenance.php?ver=2',
                'sunrise.php' => 'src/custom.php',
                'https://example.com',
                'missing.php',
                'f"oo',
            ]
        );

        $this->assertResult(
            [
                'db.php' => "{$root}/src/db.php",
                'object-cache.php' => 'https://example.com/dropins/cache.php',
                'advanced-cache.php' => 'https://example.com/advanced-cache.php',
                'maintenance.php' => 'https://example.com/dropins/maintenance.php?ver=2',
                'sunrise.php' => "{$root}/src/custom.php",
            ],
            $result
        );
    }

    #[Test]
    public function validateDropinsAcceptsSingleString(): void
    {
        $result = $this->factoryValidator()->validateDropins('https://example.com/db.php');

        $this->assertResult(['db.php' => 'https://example.com/db.php'], $result);
    }

    #[Test]
    public function validateDropinsSkipsInvalidDropinsBeforeValidOnes(): void
    {
        $url = 'https://example.com/db.php';

        $result = $this->factoryValidator()->validateDropins(['missing.php', $url]);

        $this->assertResult(['db.php' => $url], $result);
    }

    #[Test]
    public function validateDropinsExplainsWrongType(): void
    {
        $this->expectExceptionMessageMatches('/array/i');

        $this->factoryValidator()->validateDropins(42)->unwrap();
    }

    #[Test]
    public function validateBoolOrAskOrUrlOrPathExplainsWrongType(): void
    {
        $this->expectExceptionMessageMatches('/url.+?path.+?bool.+?ask/i');

        $this->factoryValidator()->validateBoolOrAskOrUrlOrPath(12)->unwrap();
    }

    #[Test]
    public function validateDropinsErrorsWithoutValidDropins(): void
    {
        $validator = $this->factoryValidator();

        $this->assertResult(self::INVALID, $validator->validateDropins(['missing.php', 'f"oo']));
        $this->assertResult(self::INVALID, $validator->validateDropins(42));
        $this->assertEmptyResult($validator->validateDropins([]));
        $this->assertEmptyResult($validator->validateDropins(null));
    }

    #[Test]
    #[DataProvider('arrayProvider')]
    public function validateArrayAcceptsArraysAndObjects(mixed $value, mixed $expected): void
    {
        $this->assertResult($expected, $this->factoryValidator()->validateArray($value));
    }

    #[Test]
    #[DataProvider('intProvider')]
    public function validateIntCastsNumericValues(mixed $value, mixed $expected): void
    {
        $this->assertResult($expected, $this->factoryValidator()->validateInt($value));
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function boolProvider(): iterable
    {
        yield 'true' => [true, true];
        yield 'false' => [false, false];
        yield 'int 1' => [1, true];
        yield 'int 0' => [0, false];
        yield 'string "yes"' => ['yes', true];
        yield 'string "No"' => ['No', false];
        yield 'string "on"' => ['on', true];
        yield 'string "off"' => ['off', false];
        yield 'string "true"' => ['true', true];
        yield 'string "0"' => ['0', false];
        yield 'null' => [null, self::INVALID];
        yield 'empty string' => ['', self::INVALID];
        yield 'random string' => ['maybe', self::INVALID];
        yield 'int 2' => [2, self::INVALID];
        yield 'array' => [[], self::INVALID];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function boolOrAskProvider(): iterable
    {
        yield 'ask' => [OptionalStep::ASK, OptionalStep::ASK];
        yield 'bool-like' => ['yes', true];
        yield 'false' => [false, false];
        yield 'other string' => ['sometimes', self::INVALID];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function operationProvider(): iterable
    {
        yield 'auto' => [Filesystem::OP_AUTO, Filesystem::OP_AUTO];
        yield 'copy' => [Filesystem::OP_COPY, Filesystem::OP_COPY];
        yield 'symlink' => [Filesystem::OP_SYMLINK, Filesystem::OP_SYMLINK];
        yield 'none' => [Filesystem::OP_NONE, Filesystem::OP_NONE];
        yield 'case and spaces' => [' Copy ', Filesystem::OP_COPY];
        yield 'ask' => [OptionalStep::ASK, OptionalStep::ASK];
        yield 'true means auto' => [true, Filesystem::OP_AUTO];
        yield 'bool-like true means auto' => ['yes', Filesystem::OP_AUTO];
        yield 'false means none' => [false, Filesystem::OP_NONE];
        yield 'unknown operation' => ['move', self::INVALID];
        yield 'empty string' => ['', self::INVALID];
        yield 'array' => [[], self::INVALID];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function dbCheckProvider(): iterable
    {
        yield 'health' => [DbChecker::CHECK_MYSQLCHECK, DbChecker::CHECK_MYSQLCHECK];
        yield 'health uppercase' => [
            strtoupper(DbChecker::CHECK_MYSQLCHECK),
            DbChecker::CHECK_MYSQLCHECK,
        ];
        yield 'mysqli' => [DbChecker::CHECK_MYSQLI, DbChecker::CHECK_MYSQLI];
        yield 'mysqli uppercase' => [
            strtoupper(DbChecker::CHECK_MYSQLI),
            DbChecker::CHECK_MYSQLI,
        ];
        yield 'true' => [true, true];
        yield 'truish true' => ['true', true];
        yield 'truish on' => ['on', true];
        yield 'truish 1' => ['1', true];
        yield 'false' => [false, false];
        yield 'falseish false' => ['false', false];
        yield 'falseish off' => ['off', false];
        yield 'falseish 0' => ['0', false];
        yield 'auto' => [DbChecker::CHECK_AUTO, DbChecker::CHECK_AUTO];
        yield 'auto uppercase' => [
            strtoupper(DbChecker::CHECK_AUTO),
            DbChecker::CHECK_AUTO,
        ];
        yield 'other string' => ['full', self::INVALID];
        yield 'empty string' => ['', self::INVALID];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function wpVersionProvider(): iterable
    {
        yield 'major only' => ['6', '6.0.0'];
        yield 'major and minor' => ['6.4', '6.4.0'];
        yield 'full' => ['6.4.2', '6.4.2'];
        yield 'more than three parts' => ['6.4.2.1', '6.4.2'];
        yield 'pre-release' => ['6.5-beta1', '6.5.0'];
        yield 'integer' => [5, '5.0.0'];
        yield 'not numeric' => ['latest', self::INVALID];
        yield 'float' => [6.4, self::INVALID];
        yield 'bool' => [true, self::INVALID];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function urlProvider(): iterable
    {
        yield 'https' => ['https://example.com/a/b?c=d', 'https://example.com/a/b?c=d'];
        $withAuth = 'https://user:pass@127.0.0.1:8080';
        yield 'with credentials' => [$withAuth, $withAuth];
        yield 'no scheme' => ['example.com', self::INVALID];
        yield 'not a url' => ['foo bar', self::INVALID];
        yield 'not a string' => [123, self::INVALID];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function fileNameProvider(): iterable
    {
        yield 'with extension' => ['foo.php', 'foo.php'];
        yield 'dot file' => ['.env', '.env'];
        yield 'dashes and underscores' => ['my-file_1.txt', 'my-file_1.txt'];
        yield 'with spaces' => ['my file.txt', 'my file.txt'];
        yield 'with slash' => ['foo/bar', self::INVALID];
        yield 'with backslash' => ['foo\\bar', self::INVALID];
        yield 'with question mark' => ['foo?', self::INVALID];
        yield 'with asterisk' => ['foo*', self::INVALID];
        yield 'with colon' => ['foo:bar', self::INVALID];
        yield 'with quote' => ['fo"o', self::INVALID];
        yield 'only dots' => ['...', self::INVALID];
        yield 'only dots and spaces' => ['. .', self::INVALID];
        yield 'double dot inside' => ['foo..bar', self::INVALID];
        yield 'empty' => ['', self::INVALID];
        yield 'not a string' => [1, self::INVALID];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function dirNameProvider(): iterable
    {
        yield 'single' => ['foo', 'foo'];
        yield 'nested' => ['foo/bar', 'foo/bar'];
        yield 'backslashes' => ['foo\\bar', 'foo/bar'];
        yield 'dot relative' => ['./foo', 'foo'];
        yield 'parent relative' => ['../foo/bar', '../foo/bar'];
        yield 'absolute' => ['/var/www', '/var/www'];
        yield 'windows drive' => ['C:\\foo\\bar', 'C:/foo/bar'];
        yield 'current dir' => ['.', '.'];
        yield 'filesystem root' => ['/', '/'];
        yield 'invalid char in part' => ['foo/b?r', self::INVALID];
        yield 'invalid char' => ['fo*o', self::INVALID];
        yield 'invalid first char in absolute' => ['/*foo', self::INVALID];
        yield 'invalid part ending with dot' => ['f?o./bar', self::INVALID];
        yield 'empty' => ['', self::INVALID];
        yield 'not a string' => [true, self::INVALID];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function globPathProvider(): iterable
    {
        yield 'wildcard only' => ['*', '*'];
        yield 'extension' => ['*.php', '*.php'];
        yield 'in folder' => ['some/*.php', 'some/*.php'];
        yield 'recursive' => ['**/*.txt', '**/*.txt'];
        yield 'parent folder' => ['../foo/*', '../foo/*'];
        yield 'char class' => ['file[0-9].txt', 'file[0-9].txt'];
        yield 'invalid char' => ['f!oo', self::INVALID];
        yield 'invalid char in folder' => ['fo"o/*', self::INVALID];
        yield 'double slash' => ['//', self::INVALID];
        yield 'only double dot' => ['..', self::INVALID];
        yield 'double dot in name and double slash' => ['foo..//bar', self::INVALID];
        yield 'empty' => ['', self::INVALID];
        yield 'not a string' => [123, self::INVALID];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function overwriteProvider(): iterable
    {
        yield 'ask' => [OptionalStep::ASK, OptionalStep::ASK];
        yield 'bool' => [true, true];
        yield 'bool-like' => ['no', false];
        yield 'glob paths' => [['*.php', 'f!oo', 'dir/*'], ['*.php', 'dir/*']];
        yield 'random string' => ['sometimes', self::INVALID];
        yield 'no valid glob path' => [['f!oo'], self::INVALID];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function stepsProvider(): iterable
    {
        yield 'list uses class basename as name' => [
            ['Foo\\Bar\\FirstStep', '\\Foo\\SecondStep'],
            ['FirstStep' => 'Foo\\Bar\\FirstStep', 'SecondStep' => 'Foo\\SecondStep'],
        ];
        yield 'map keeps names' => [
            [' first ' => 'Foo\\FirstStep', 'second' => '\\Foo\\SecondStep'],
            ['first' => 'Foo\\FirstStep', 'second' => 'Foo\\SecondStep'],
        ];
        yield 'invalid class names are skipped' => [
            ['ok' => 'Foo\\Step', 'bad' => 'Foo\\Not-A-Class', 'num' => 42, 'ok2' => 'Foo\\Two'],
            ['ok' => 'Foo\\Step', 'ok2' => 'Foo\\Two'],
        ];
        yield 'trailing new line is removed' => [["Foo\\Step\n"], ['Step' => 'Foo\\Step']];
        yield 'no valid class name' => [['Foo\\1Step', 'Foo Bar'], self::INVALID];
        yield 'reserved name' => [['config' => 'Foo\\Step'], self::INVALID];
        yield 'reserved name, not normalized' => [[' Config ' => 'Foo\\Step'], self::INVALID];
        yield 'reserved name from class basename' => [['Foo\\Config'], self::INVALID];
        yield 'not an array' => ['Foo\\Step', self::INVALID];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function scriptsProvider(): iterable
    {
        yield 'single callback' => [
            ['pre-wpconfig' => 'strtolower'],
            ['pre-wpconfig' => ['strtolower']],
        ];
        yield 'not existing function and static method' => [
            ['post-dropins' => ['Foo\\my_function', 'Foo\\Bar::baz']],
            ['post-dropins' => ['Foo\\my_function', 'Foo\\Bar::baz']],
        ];
        yield 'array callback' => [
            ['pre-dropins' => [['Foo\\Bar', 'baz']]],
            ['pre-dropins' => [['Foo\\Bar', 'baz']]],
        ];
        yield 'names are lowercased' => [
            ['PRE-WpConfig' => ['strtolower']],
            ['pre-wpconfig' => ['strtolower']],
        ];
        yield 'invalid callbacks are skipped' => [
            [
                'pre-a' => ['a_func', 'not valid', 'Foo::b-ar', ['Foo', 'b ar'], 'b_func'],
                'post-b' => ['1nvalid'],
            ],
            ['pre-a' => ['a_func', 'b_func']],
        ];
        yield 'single callback followed by list' => [
            ['pre-a' => 'strtolower', 'post-b' => ['strtoupper']],
            ['pre-a' => ['strtolower'], 'post-b' => ['strtoupper']],
        ];
        yield 'not existing array callbacks are skipped when invalid' => [
            [
                'pre-a' => [
                    [new \stdClass(), 'notExisting'],
                    ['1nvalid', 'bar'],
                    ['Foo', 'b\\ar'],
                    ['Foo', 'bar'],
                ],
            ],
            ['pre-a' => [['Foo', 'bar']]],
        ];
        yield 'not existing static methods are skipped when invalid' => [
            ['pre-a' => ['1nvalid::bar', 'Foo::b\\ar', 'Foo::bar:baz', 'Foo::bar']],
            ['pre-a' => ['Foo::bar']],
        ];
        yield 'name with something before prefix' => [['xpre-a' => 'strtolower'], self::INVALID];
        yield 'name with new line' => [["pre-a\nb" => 'strtolower'], self::INVALID];
        yield 'no valid callback' => [['pre-a' => ['Foo::b-ar']], self::INVALID];
        yield 'name without pre or post' => [['wpconfig' => 'strtolower'], self::INVALID];
        yield 'name with nothing after prefix' => [['pre-' => 'strtolower'], self::INVALID];
        yield 'list without names' => [['strtolower'], self::INVALID];
        yield 'invalid single callback' => [['pre-a' => 'not valid'], self::INVALID];
        yield 'not an array' => ['strtolower', self::INVALID];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function arrayProvider(): iterable
    {
        yield 'list' => [['a', 'b'], ['a', 'b']];
        yield 'map' => [['a' => 1], ['a' => 1]];
        yield 'stdClass' => [(object) ['a' => 1], ['a' => 1]];
        yield 'string' => ['a', self::INVALID];
        yield 'null' => [null, self::INVALID];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function intProvider(): iterable
    {
        yield 'int' => [12, 12];
        yield 'numeric string' => ['12', 12];
        yield 'float' => [12.7, 12];
        yield 'not numeric' => ['?12', self::INVALID];
        yield 'bool' => [true, self::INVALID];
        yield 'null' => [null, self::INVALID];
    }

    /**
     * @param string|null $root
     * @return Validator
     */
    private function factoryValidator(?string $root = null): Validator
    {
        $paths = ($root === null) ? $this->factoryPaths() : $this->factoryPaths($root);

        return new Validator($paths, new ComposerFilesystem());
    }

    /**
     * @param mixed $expected
     * @param Result $result
     * @return void
     */
    private function assertResult(mixed $expected, Result $result): void
    {
        if ($expected === self::INVALID) {
            $thrown = null;
            try {
                $result->unwrap();
            } catch (\Throwable $error) {
                $thrown = $error;
            }
            static::assertFalse($result->notEmpty());
            static::assertInstanceOf(\Throwable::class, $thrown);

            return;
        }

        static::assertSame($expected, $result->unwrap());
    }

    /**
     * @param Result $result
     * @return void
     */
    private function assertEmptyResult(Result $result): void
    {
        static::assertFalse($result->notEmpty());
        static::assertNull($result->unwrap());
    }
}
