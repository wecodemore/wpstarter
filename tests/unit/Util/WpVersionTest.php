<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Util;

use Composer\Package\Package;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\PackageFinder;
use WeCodeMore\WpStarter\Util\WpVersion;

#[CoversClass(WpVersion::class)]
class WpVersionTest extends TestCase
{
    #[Test]
    #[DataProvider('provideVersions')]
    public function normalizesVersions(string $input, string $expected): void
    {
        static::assertSame($expected, WpVersion::normalize($input));
    }

    #[Test]
    public function discoverReturnsNormalizedVersionOfWordPressPackage(): void
    {
        $io = new TestIo();
        $wpVersion = $this->factoryWpVersion($io, null, '6.4.2.0');

        static::assertSame('6.4.2', $wpVersion->discover());
        static::assertSame('', $io->allOutput());
    }

    #[Test]
    public function discoverAcceptsMinimumVersion(): void
    {
        $wpVersion = $this->factoryWpVersion(new TestIo(), null, WpVersion::MIN_WP_VERSION);

        static::assertSame(WpVersion::MIN_WP_VERSION . '.0', $wpVersion->discover());
    }

    #[Test]
    public function discoverFailsWithoutWordPressPackage(): void
    {
        $io = new TestIo();
        $wpVersion = $this->factoryWpVersion($io, null);

        static::assertSame('', $wpVersion->discover());
        static::assertMatchesRegularExpression('/no wordpress.+found/is', $io->allOutput());
    }

    #[Test]
    public function discoverFailsWithMoreWordPressPackages(): void
    {
        $io = new TestIo();
        $wpVersion = $this->factoryWpVersion($io, null, '6.4.0.0', '6.3.0.0');

        static::assertSame('', $wpVersion->discover());
        static::assertMatchesRegularExpression('/more.+core packages/is', $io->allOutput());
    }

    #[Test]
    public function discoverUsesFallbackForNonNumericVersion(): void
    {
        $io = new TestIo();
        $wpVersion = $this->factoryWpVersion($io, '6.1', 'dev-master');

        static::assertSame('6.1.0', $wpVersion->discover());
        static::assertSame('', $io->allOutput());
    }

    #[Test]
    public function discoverIgnoresFallbackForNumericVersion(): void
    {
        $wpVersion = $this->factoryWpVersion(new TestIo(), '6.1', '6.4.0.0');

        static::assertSame('6.4.0', $wpVersion->discover());
    }

    #[Test]
    public function discoverFailsForNonNumericVersionWithoutFallback(): void
    {
        $io = new TestIo();
        $wpVersion = $this->factoryWpVersion($io, null, 'dev-master');

        static::assertSame('', $wpVersion->discover());
        static::assertMatchesRegularExpression('/no valid wp version/i', $io->allOutput());
    }

    #[Test]
    public function discoverFailsForTooOldVersion(): void
    {
        $io = new TestIo();
        $wpVersion = $this->factoryWpVersion($io, null, '4.7.9.0');

        static::assertSame('', $wpVersion->discover());
        static::assertMatchesRegularExpression('/4\.7\.9.+lower than/is', $io->allOutput());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideVersions(): iterable
    {
        yield 'zero' => ['0', '0.0.0'];
        yield 'zero two parts' => ['0.0', '0.0.0'];
        yield 'zero four parts' => ['0.0.0.0', '0.0.0'];
        yield 'major only' => ['1', '1.0.0'];
        yield 'major minor' => ['1.1', '1.1.0'];
        yield 'full' => ['1.2.3', '1.2.3'];
        yield 'four parts' => ['1.2.3.4', '1.2.3'];
        yield 'major with suffix' => ['1-alpha', '1.0.0'];
        yield 'minor with suffix' => ['1.1-beta', '1.1.0'];
        yield 'full with suffix' => ['1.2.3-alpha1', '1.2.3'];
        yield 'numeric suffix' => ['1.2.3-456', '1.2.3'];
        yield 'four parts numeric suffix' => ['1.2.3.4-789', '1.2.3'];
        yield 'leading zeros' => ['06.01', '6.1.0'];
        yield 'big numbers' => ['9.9.9999', '9.9.9999'];
        yield 'dev' => ['9999999-dev', '9999999.0.0'];
        yield 'empty' => ['', ''];
        yield 'leading letter' => ['a3.5', ''];
        yield 'dev branch' => ['dev-master', ''];
    }

    /**
     * @param TestIo $io
     * @param string|null $fallback
     * @param string ...$packageVersions
     * @return WpVersion
     */
    private function factoryWpVersion(
        TestIo $io,
        ?string $fallback,
        string ...$packageVersions
    ): WpVersion {

        $packages = [];
        foreach ($packageVersions as $i => $version) {
            $package = new Package("test/wordpress-{$i}", $version, $version);
            $package->setType(WpVersion::WP_PACKAGE_TYPE);
            $packages[] = $package;
        }

        $finder = \Mockery::mock(PackageFinder::class);
        $finder->allows('findByType')->with(WpVersion::WP_PACKAGE_TYPE)->andReturn($packages);

        return new WpVersion($finder, new Io($io), $fallback);
    }
}
