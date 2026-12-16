<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Util;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Util\FileContentBuilder;

#[CoversClass(FileContentBuilder::class)]
class FileContentBuilderTest extends TestCase
{
    #[Test]
    #[DataProvider('provideRenderCases')]
    public function rendersPlaceholders(string $content, array $vars, string $expected): void
    {
        static::assertSame($expected, (new FileContentBuilder())->render($content, $vars));
    }

    #[Test]
    public function buildsFromTemplateInCustomDir(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, ['tpl.txt' => "Hello {{{ NAME }}}!\n"]);

        $paths = $this->factoryPaths();
        $paths->useCustomTemplatesDir($dir);

        $built = (new FileContentBuilder())->build($paths, 'tpl.txt', ['NAME' => 'World']);

        static::assertSame("Hello World!\n", $built);
    }

    #[Test]
    public function buildFailsForMissingTemplate(): void
    {
        $this->expectExceptionMessageMatches('/template.+not found/i');

        (new FileContentBuilder())->build($this->factoryPaths(), 'missing-template.txt');
    }

    #[Test]
    public function buildFailsForEmptyTemplate(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, ['empty.txt' => '']);

        $paths = $this->factoryPaths();
        $paths->useCustomTemplatesDir($dir);

        $this->expectExceptionMessageMatches('/empty template/i');

        (new FileContentBuilder())->build($paths, 'empty.txt');
    }

    /**
     * @return iterable<string, array{string, array<mixed>, string}>
     */
    public static function provideRenderCases(): iterable
    {
        yield 'single' => ['a {{{FOO}}} b', ['FOO' => 'x'], 'a x b'];
        yield 'repeated' => ['{{{FOO}}}-{{{FOO}}}', ['FOO' => 'x'], 'x-x'];
        yield 'many' => ['{{{FOO}}}{{{BAR}}}', ['FOO' => 'x', 'BAR' => 'y'], 'xy'];
        yield 'spaces in braces' => ['{{{ FOO  }}}', ['FOO' => 'x'], 'x'];
        yield 'case insensitive' => ['{{{foo}}}', ['FOO' => 'x'], 'x'];
        yield 'unknown placeholder kept' => ['{{{BAR}}}', ['FOO' => 'x'], '{{{BAR}}}'];
        yield 'two braces ignored' => ['{{FOO}}', ['FOO' => 'x'], '{{FOO}}'];
        yield 'int cast' => ['{{{FOO}}}', ['FOO' => 1], '1'];
        yield 'float cast' => ['{{{FOO}}}', ['FOO' => 0.5], '0.5'];
        yield 'bool cast' => ['{{{FOO}}}', ['FOO' => true], '1'];
        yield 'non-scalar skipped' => ['{{{FOO}}}', ['FOO' => ['x']], '{{{FOO}}}'];
        yield 'null skipped' => ['{{{FOO}}}', ['FOO' => null], '{{{FOO}}}'];
        yield 'numeric key skipped' => ['{{{0}}}', ['x'], '{{{0}}}'];
        yield 'regex chars in key' => ['{{{A.B}}}{{{AxB}}}', ['A.B' => 'x'], 'x{{{AxB}}}'];
        yield 'backreferences literal' => ['{{{FOO}}}', ['FOO' => '$1\\1${1}$0'], '$1\\1${1}$0'];
    }
}
