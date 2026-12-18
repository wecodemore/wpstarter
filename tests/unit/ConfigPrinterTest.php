<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\ConfigPrinter;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\Paths;

#[CoversClass(ConfigPrinter::class)]
class ConfigPrinterTest extends TestCase
{
    private const VALID_PATHS = [
        Paths::ROOT,
        Paths::VENDOR,
        Paths::BIN,
        Paths::WP,
        Paths::WP_PARENT,
        Paths::WP_CONTENT,
        Paths::WP_STARTER,
        Paths::TEMPLATES,
    ];

    #[Test]
    public function printsWholeConfigAsJson(): void
    {
        $config = $this->factoryConfig(['env-file' => '.env.local', 'cache-env' => false]);

        $printed = $this->printAndDecode($config, null);

        static::assertIsArray($printed);
        static::assertSame(array_keys($config->toArray()), array_keys($printed));
        static::assertSame('.env.local', $printed[Config::ENV_FILE]);
        static::assertFalse($printed[Config::CACHE_ENV]);
    }

    #[Test]
    #[DataProvider('provideConfigValues')]
    public function printsConfigValueAsJson(array $settings, string $param, mixed $expected): void
    {
        /** @var array<string, mixed> $settings */
        $config = $this->factoryConfig($settings);

        static::assertSame($expected, $this->printAndDecode($config, $param));
    }

    #[Test]
    public function printsNestedConfigValues(): void
    {
        $config = $this->factoryConfig(['acme' => ['one' => ['two' => 'deep'], 'two' => 'x']]);
        $config->appendValidator('acme', static fn (mixed $value): mixed => $value);

        static::assertSame(['two' => 'deep'], $this->printAndDecode($config, 'acme.one'));
        static::assertSame('deep', $this->printAndDecode($config, 'acme.one.two'));
    }

    #[Test]
    public function failOnInvalidNestedConfig(): void
    {
        $config = $this->factoryConfig(['acme' => ['one' => ['two' => 'deep'], 'two' => 'x']]);
        $config->appendValidator('acme', static fn (mixed $value): mixed => $value);

        $this->expectExceptionMessageMatches('/invalid.+three.+acme\.one\.two/i');
        $this->printAndDecode($config, 'acme.one.three');
    }

    #[Test]
    #[DataProvider('provideInvalidConfigNames')]
    public function failsForUnknownConfig(string $param): void
    {
        $io = new TestIo();
        $printer = new ConfigPrinter($this->factoryLocator($io, $this->factoryConfig()));

        try {
            $printer->printConfig($param);
            static::fail('Expected an error for an unknown config.');
        } catch (\Error $error) {
            static::assertMatchesRegularExpression('/invalid config/i', $error->getMessage());
        }

        static::assertSame([], $io->outputs());
    }

    #[Test]
    public function failsForNotJsonEncodableConfig(): void
    {
        $config = $this->factoryConfig(['acme-object' => 'x']);
        $config->appendValidator('acme-object', static fn (): object => new \ArrayObject());

        $this->expectException(\Error::class);
        $this->expectExceptionMessageMatches('/acme-object.+not.+encodable/i');

        (new ConfigPrinter($this->factoryLocator($config)))->printConfig('acme-object');
    }

    #[Test]
    public function printsAllPathsAsJson(): void
    {
        $paths = $this->factoryPaths();

        $printed = $this->printAndDecode($this->factoryConfig([], $paths), 'paths', $paths);

        static::assertIsArray($printed);
        static::assertEqualsCanonicalizing(self::VALID_PATHS, array_keys($printed));
        static::assertSame($paths->toArray(), $printed);
    }

    #[Test]
    #[DataProvider('providePathNames')]
    public function printsSinglePathAsJson(string $name): void
    {
        $paths = $this->factoryPaths();
        $config = $this->factoryConfig([], $paths);

        $printed = $this->printAndDecode($config, "paths.{$name}", $paths);

        static::assertSame($paths->toArray()[$name], $printed);
    }

    #[Test]
    #[DataProvider('provideInvalidPaths')]
    public function failsForUnknownPath(string $param): void
    {
        $io = new TestIo();
        $printer = new ConfigPrinter($this->factoryLocator($io));

        try {
            $printer->printConfig($param);
            static::fail('Expected an error for an unknown path.');
        } catch (\Error $error) {
            static::assertMatchesRegularExpression('/invalid.+path/i', $error->getMessage());
        }

        static::assertSame([], $io->outputs());
    }

    #[Test]
    public function pathsPrefixIsCaseInsensitive(): void
    {
        $paths = $this->factoryPaths();
        $config = $this->factoryConfig([], $paths);

        static::assertSame($paths->root(), $this->printAndDecode($config, 'PATHS.root', $paths));
    }

    #[Test]
    public function printedJsonIsReadable(): void
    {
        $value = "https://example.com/caff\u{E8}/\u{2028}";
        $config = $this->factoryConfig(['acme' => $value]);
        $config->appendValidator('acme', static fn (mixed $value): mixed => $value);
        $io = new TestIo();

        (new ConfigPrinter($this->factoryLocator($io, $config)))->printConfig('acme');

        static::assertSame("\"{$value}\"", trim(implode('', $io->outputs())));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, mixed}>
     */
    public static function provideConfigValues(): iterable
    {
        yield 'string' => [['env-file' => '.env.local'], Config::ENV_FILE, '.env.local'];
        yield 'bool' => [['cache-env' => false], Config::CACHE_ENV, false];
        yield 'default' => [[], Config::ENV_FILE, '.env'];
        yield 'null' => [[], Config::WP_VERSION, null];
        yield 'array' => [
            ['custom-steps' => ['foo' => 'Acme\\FooStep']],
            Config::CUSTOM_STEPS,
            ['foo' => 'Acme\\FooStep'],
        ];
        yield 'array item' => [
            ['custom-steps' => ['foo' => 'Acme\\FooStep', 'bar' => 'Acme\\BarStep']],
            Config::CUSTOM_STEPS . '.bar',
            'Acme\\BarStep',
        ];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidConfigNames(): iterable
    {
        yield 'unknown' => ['not-a-config'];
        yield 'empty' => [''];
        yield 'unknown nested' => [Config::CUSTOM_STEPS . '.foo'];
        yield 'nested in scalar' => [Config::ENV_FILE . '.foo'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function providePathNames(): iterable
    {
        foreach (self::VALID_PATHS as $name) {
            yield $name => [$name];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidPaths(): iterable
    {
        yield 'unknown' => ['paths.not-a-path'];
        yield 'too deep' => ['paths.' . Paths::WP . '.foo'];
    }

    /**
     * @param Config $config
     * @param string|null $param
     * @param Paths|null $paths
     * @return mixed
     */
    private function printAndDecode(Config $config, ?string $param, ?Paths $paths = null): mixed
    {
        $io = new TestIo();
        $objects = ($paths === null) ? [$io, $config] : [$io, $config, $paths];
        (new ConfigPrinter($this->factoryLocator(...$objects)))->printConfig($param);

        $outputs = $io->outputs();
        static::assertCount(1, $outputs);

        return json_decode($outputs[0], associative: true, flags: JSON_THROW_ON_ERROR);
    }
}
