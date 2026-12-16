<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Env;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Env\Filters;
use WeCodeMore\WpStarter\Env\FilterType;
use WeCodeMore\WpStarter\Tests\TestCase;

#[CoversClass(Filters::class)]
class FiltersTest extends TestCase
{
    #[Test]
    #[DataProvider('boolProvider')]
    public function filterBool(mixed $input, ?bool $expected): void
    {
        static::assertSame($expected, (new Filters())->filter(FilterType::Bool, $input));
    }

    #[Test]
    #[DataProvider('intProvider')]
    public function filterInt(mixed $input, ?int $expected): void
    {
        static::assertSame($expected, (new Filters())->filter(FilterType::Int, $input));
    }

    #[Test]
    #[DataProvider('floatProvider')]
    public function filterFloat(mixed $input, ?float $expected): void
    {
        static::assertSame($expected, (new Filters())->filter(FilterType::Float, $input));
    }

    public static function stringProvider(): iterable
    {
        yield 'plain' => ['hello!', 'hello!'];
        yield 'url with ampersand' => ['https://example.com/?a&b', 'https://example.com/?a&b'];
        yield 'quotes and backslashes' => ['it\'s "C:\\path\\"', 'it\'s "C:\\path\\"'];
        yield 'tags are stripped' => ['<b>bold</b> text', 'bold text'];
        yield 'int' => [1, '1'];
        yield 'float' => [123.456, '123.456'];
        yield 'zero' => [0, '0'];
        yield 'bool true' => [true, '1'];
        yield 'bool false' => [false, ''];
        yield 'empty string' => ['', ''];
        yield 'array' => [[], null];
        yield 'object' => [new \ArrayObject(), null];
    }

    #[Test]
    #[DataProvider('stringProvider')]
    public function filterString(mixed $input, ?string $expected): void
    {
        static::assertSame($expected, (new Filters())->filter(FilterType::String, $input));
    }

    #[Test]
    #[DataProvider('rawStringProvider')]
    public function filterRawString(mixed $input, ?string $expected): void
    {
        static::assertSame($expected, (new Filters())->filter(FilterType::RawString, $input));
    }

    #[Test]
    #[DataProvider('intOrBoolProvider')]
    public function filterIntOrBool(mixed $input, int|bool|null $expected): void
    {
        static::assertSame($expected, (new Filters())->filter(FilterType::IntOrBool, $input));
    }

    public static function stringOrBoolProvider(): iterable
    {
        yield 'string true' => ['true', true];
        yield 'string no' => ['no', false];
        yield 'one' => ['1', true];
        yield 'plain string' => ['minor', 'minor'];
        yield 'path' => ['/var/log/wp.log', '/var/log/wp.log'];
        yield 'string with ampersand' => ['a&b', 'a&b'];
        yield 'array' => [[], null];
    }

    #[Test]
    #[DataProvider('stringOrBoolProvider')]
    public function filterStringOrBool(mixed $input, string|bool|null $expected): void
    {
        $actual = (new Filters())->filter(FilterType::StringOrBool, $input);

        static::assertSame($expected, $actual);
    }

    #[Test]
    #[DataProvider('octalModProvider')]
    public function filterOctalMod(mixed $input, ?int $expected): void
    {
        static::assertSame($expected, (new Filters())->filter(FilterType::OctalMod, $input));
    }

    #[Test]
    #[DataProvider('tablePrefixProvider')]
    public function filterTablePrefix(mixed $input, string $expected): void
    {
        static::assertSame($expected, (new Filters())->filter(FilterType::TablePrefix, $input));
    }

    #[Test]
    #[DataProvider('pathProvider')]
    public function filterPath(mixed $input, ?string $expected): void
    {
        static::assertSame($expected, (new Filters())->filter(FilterType::Path, $input));
    }

    #[Test]
    #[DataProvider('urlProvider')]
    public function filterUrl(mixed $input, ?string $expected): void
    {
        static::assertSame($expected, (new Filters())->filter(FilterType::Url, $input));
    }

    #[Test]
    public function urlAndPathFiltersAreDistinct(): void
    {
        $filters = new Filters();
        $value = 'https://example.com/a b';

        static::assertSame($value, $filters->filter(FilterType::Path, $value));
        $url = $filters->filter(FilterType::Url, $value);
        static::assertSame('https://example.com/ab', $url);
    }

    #[Test]
    #[DataProvider('hostProvider')]
    public function filterHost(mixed $input, ?string $expected): void
    {
        static::assertSame($expected, (new Filters())->filter(FilterType::Host, $input));
    }

    #[Test]
    #[DataProvider('filterNameProvider')]
    public function resolveFilterName(string $name, ?FilterType $expected): void
    {
        static::assertSame($expected, Filters::resolveFilterName($name));
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function boolProvider(): iterable
    {
        yield 'int one' => [1, true];
        yield 'string true' => ['true', true];
        yield 'string yes' => ['yes', true];
        yield 'string on' => ['on', true];
        yield 'uppercase TRUE' => ['TRUE', true];
        yield 'int zero' => [0, false];
        yield 'string false' => ['false', false];
        yield 'string no' => ['no', false];
        yield 'string off' => ['off', false];
        yield 'string zero' => ['0', false];
        yield 'bool true' => [true, true];
        yield 'not a bool' => ['foo bar', null];
        yield 'null' => [null, null];
        yield 'empty string' => ['', null];
        yield 'array' => [[], null];
        yield 'object' => [new \ArrayObject(), null];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function intProvider(): iterable
    {
        yield 'int' => [1, 1];
        yield 'octal int literal' => [0777, 511];
        yield 'numeric string' => ['123', 123];
        yield 'float string is truncated' => ['123.123', 123];
        yield 'float is truncated' => [123.456, 123];
        yield 'negative' => ['-5', -5];
        yield 'bool true' => [true, 1];
        yield 'bool false' => [false, 0];
        yield 'not numeric' => ['foo', null];
        yield 'empty string' => ['', null];
        yield 'array' => [[], null];
        yield 'object' => [new \ArrayObject(), null];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function floatProvider(): iterable
    {
        yield 'float string' => ['0.5', 0.5];
        yield 'int string' => ['3', 3.0];
        yield 'int' => [2, 2.0];
        yield 'not numeric' => ['half', null];
        yield 'bool' => [true, null];
        yield 'array' => [[], null];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function rawStringProvider(): iterable
    {
        yield 'plain' => ['hello!', 'hello!'];
        yield 'html chars' => ['foo&bar<baz>', 'foo&bar<baz>'];
        yield 'quotes, backslashes, dollars' => ['a\'b"c\\d<e>&f\\d$1', 'a\'b"c\\d<e>&f\\d$1'];
        yield 'int' => [1, '1'];
        yield 'float' => [123.456, '123.456'];
        yield 'bool false' => [false, ''];
        yield 'empty string' => ['', ''];
        yield 'array' => [[], null];
        yield 'object' => [new \ArrayObject(), null];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function intOrBoolProvider(): iterable
    {
        yield 'int' => [1, 1];
        yield 'numeric string' => ['5', 5];
        yield 'zero string is int' => ['0', 0];
        yield 'float string' => ['123.123', 123];
        yield 'string true' => ['true', true];
        yield 'string on' => ['on', true];
        yield 'string false' => ['false', false];
        yield 'string off' => ['off', false];
        yield 'neither' => ['foo bar', null];
        yield 'empty string' => ['', null];
        yield 'null' => [null, null];
        yield 'array' => [[], null];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function octalModProvider(): iterable
    {
        yield 'int in range' => [0444, 0444];
        yield 'int zero' => [0, 0];
        yield 'int max' => [511, 0777];
        yield 'string with leading zero' => ['0744', 0744];
        yield 'string without leading zero' => ['744', 0744];
        yield 'two digits' => ['74', 074];
        yield 'surrounding spaces' => [' 0755 ', 0755];
        yield 'int over max' => [999, null];
        yield 'negative int' => [-1, null];
        yield 'non octal digits' => ['999', null];
        yield 'octal string over max' => ['1777', null];
        yield 'too many digits' => ['00644', null];
        yield 'not numeric' => ['foo', null];
        yield 'empty string' => ['', null];
        yield 'bool' => [true, null];
        yield 'object' => [new \ArrayObject(), null];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function tablePrefixProvider(): iterable
    {
        yield 'valid' => ['wp_custom_', 'wp_custom_'];
        yield 'non word chars removed' => ['my-pre.fix$_', 'myprefix_'];
        yield 'empty string' => ['', 'wp_'];
        yield 'not a string' => [123, 'wp_'];
        yield 'null' => [null, 'wp_'];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function pathProvider(): iterable
    {
        yield 'unix path' => ['/var/www/html', '/var/www/html'];
        yield 'windows path' => ['C:\\www\\html', 'C:\\www\\html'];
        yield 'url-like' => ['https://example.com/a?b=c&d', 'https://example.com/a?b=c&d'];
        yield 'empty string' => ['', ''];
        yield 'new line' => ["/var/www\n", null];
        yield 'null byte' => ["/var/www\0/x", null];
        yield 'not a string' => [123, null];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function urlProvider(): iterable
    {
        yield 'url' => ['https://example.com/a?b=c&d#e', 'https://example.com/a?b=c&d#e'];
        yield 'url with port' => ['http://localhost:8080/wp', 'http://localhost:8080/wp'];
        yield 'not allowed chars are removed' => [
            "https://example.com/a b\tc",
            'https://example.com/abc',
        ];
        yield 'empty string' => ['', null];
        yield 'only not allowed chars' => [' ', null];
        yield 'not a string' => [123, null];
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function hostProvider(): iterable
    {
        yield 'localhost' => ['localhost', 'localhost'];
        yield 'domain' => ['db.example.com', 'db.example.com'];
        yield 'ipv4 loopback' => ['127.0.0.1', '127.0.0.1'];
        yield 'ipv4 private' => ['10.0.0.1', '10.0.0.1'];
        yield 'ipv4 single digits' => ['1.2.3.4', '1.2.3.4'];
        yield 'ipv4 out of range' => ['256.1.1.1', null];
        yield 'ipv4 incomplete' => ['1.2.3', null];
        yield 'ipv6 in brackets' => ['[::1]', '[::1]'];
        yield 'invalid ipv6' => ['[not-an-ip]', null];
        yield 'space in name' => ['local host', null];
        yield 'not a string' => [123, null];
        yield 'host and port' => ['db.example.com:3306', 'db.example.com:3306'];
        yield 'ipv4 and port' => ['127.0.0.1:3306', '127.0.0.1:3306'];
        yield 'ipv6 and port' => ['[::1]:3306', '[::1]:3306'];
        yield 'host and socket' => ['localhost:/tmp/mysql.sock', 'localhost:/tmp/mysql.sock'];
        yield 'socket only' => [':/tmp/mysql.sock', ':/tmp/mysql.sock'];
        yield 'port out of range' => ['localhost:70000', null];
        yield 'port zero' => ['localhost:0', null];
        yield 'not numeric port' => ['localhost:abc', null];
        yield 'port only' => [':3306', null];
        yield 'invalid host and port' => ['local host:3306', null];
        yield 'invalid ipv4 and port' => ['256.1.1.1:3306', null];
        yield 'invalid ipv6 and port' => ['[nope]:3306', null];
        yield 'bare ipv6' => ['::1', null];
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function filterNameProvider(): iterable
    {
        yield 'bool' => ['bool', FilterType::Bool];
        yield 'uppercase' => ['INT', FilterType::Int];
        yield 'surrounding spaces' => [' Float ', FilterType::Float];
        yield 'string' => ['string', FilterType::String];
        yield 'raw string' => ['RAW_STRING', FilterType::RawString];
        yield 'int or bool' => ['int_or_bool', FilterType::IntOrBool];
        yield 'string or bool' => ['STRING_OR_BOOL', FilterType::StringOrBool];
        yield 'octal mod' => ['octal_mod', FilterType::OctalMod];
        yield 'path' => ['path', FilterType::Path];
        yield 'url' => ['URL', FilterType::Url];
        yield 'host' => ['host', FilterType::Host];
        yield 'table prefix is excluded' => ['table_prefix', null];
        yield 'PHP type instead of name' => ['int|bool', null];
        yield 'unknown' => ['boolean', null];
        yield 'empty' => ['', null];
        yield 'blank' => ['  ', null];
    }
}
