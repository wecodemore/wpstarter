<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Util;

use Composer\Installer\InstallationManager;
use Composer\Package\Package;
use Composer\Package\PackageInterface;
use Composer\Repository\InstalledArrayRepository;
use Composer\Util\Filesystem as ComposerFilesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Util\PackageFinder;

#[CoversClass(PackageFinder::class)]
class PackageFinderTest extends TestCase
{
    #[Test]
    public function findByTypeReturnsPackagesOfGivenType(): void
    {
        $finder = $this->factoryFinder();

        static::assertSame(
            ['acme/plugin-one', 'acme-corp/plugin-two'],
            $this->names($finder->findByType('wordpress-plugin'))
        );
        static::assertSame([], $finder->findByType('wordpress-theme'));
        static::assertSame([], $finder->findByType(''));
    }

    #[Test]
    #[DataProvider('provideVendors')]
    public function findByVendorMatchesWholeVendorName(string $vendor, array $expected): void
    {
        /** @var list<string> $expected */
        static::assertSame($expected, $this->names($this->factoryFinder()->findByVendor($vendor)));
    }

    #[Test]
    #[DataProvider('provideNames')]
    public function findByNameReturnsFirstMatch(string $name, ?string $expected): void
    {
        $package = $this->factoryFinder()->findByName($name);

        static::assertSame($expected, $package?->getName());
    }

    #[Test]
    #[DataProvider('provideSearches')]
    public function searchReturnsAllMatches(string $name, array $expected): void
    {
        /** @var list<string> $expected */
        static::assertSame($expected, $this->names($this->factoryFinder()->search($name)));
    }

    #[Test]
    public function findPathOfNormalizesInstallPath(): void
    {
        $package = new Package('acme/library', '1.0.0.0', '1.0.0');
        $manager = \Mockery::mock(InstallationManager::class);
        $manager->allows('getInstallPath')
            ->with($package)
            ->andReturn('C:\\project\\vendor\\acme\\..\\acme\\library');

        $finder = new PackageFinder(
            new InstalledArrayRepository(),
            $manager,
            new ComposerFilesystem()
        );

        static::assertSame('C:/project/vendor/acme/library', $finder->findPathOf($package));
    }

    #[Test]
    public function findPathOfReturnsEmptyStringWhenPackageHasNoPath(): void
    {
        $package = new Package('acme/meta', '1.0.0.0', '1.0.0');
        $manager = \Mockery::mock(InstallationManager::class);
        $manager->allows('getInstallPath')->with($package)->andReturnNull();

        $finder = new PackageFinder(new InstalledArrayRepository(), $manager, new ComposerFilesystem());

        static::assertSame('', $finder->findPathOf($package));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideVendors(): iterable
    {
        yield 'vendor' => ['acme', ['acme/plugin-one', 'acme/library', 'acme/mu-plugin']];
        yield 'trailing slash' => ['acme/', ['acme/plugin-one', 'acme/library', 'acme/mu-plugin']];
        yield 'case insensitive' => ['ACME-Corp', ['acme-corp/plugin-two']];
        yield 'unknown' => ['nobody', []];
        yield 'empty' => ['', []];
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function provideNames(): iterable
    {
        yield 'name' => ['acme/library', 'acme/library'];
        yield 'pretty name' => ['Acme/Library', 'acme/library'];
        yield 'glob' => ['acme/*plugin*', 'acme/plugin-one'];
        yield 'glob case insensitive' => ['ACME-CORP/*', 'acme-corp/plugin-two'];
        yield 'glob does not cross slash' => ['acme*', null];
        yield 'unknown' => ['acme/nothing', null];
        yield 'empty' => ['', null];
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideSearches(): iterable
    {
        $all = [
            'acme/plugin-one',
            'acme/library',
            'acme-corp/plugin-two',
            'acme/mu-plugin',
        ];

        yield 'star' => ['*', $all];
        yield 'star slash star' => ['*/*', $all];
        yield 'name' => ['acme/library', ['acme/library']];
        yield 'pretty name' => ['Acme/Library', ['acme/library']];
        yield 'glob' => [
            'acme*/*plugin*',
            ['acme/plugin-one', 'acme-corp/plugin-two', 'acme/mu-plugin'],
        ];
        yield 'unknown' => ['foo/*', []];
        yield 'empty' => ['', []];
    }

    /**
     * @return PackageFinder
     */
    private function factoryFinder(): PackageFinder
    {
        $repository = new InstalledArrayRepository();
        $packages = [
            'Acme/Plugin-One' => 'wordpress-plugin',
            'Acme/Library' => 'library',
            'Acme-Corp/Plugin-Two' => 'wordpress-plugin',
            'acme/mu-plugin' => 'wordpress-muplugin',
        ];
        foreach ($packages as $name => $type) {
            $package = new Package($name, '1.0.0.0', '1.0.0');
            $package->setType($type);
            $repository->addPackage($package);
        }

        return new PackageFinder(
            $repository,
            \Mockery::mock(InstallationManager::class),
            new ComposerFilesystem()
        );
    }

    /**
     * @param list<PackageInterface> $packages
     * @return list<string>
     */
    private function names(array $packages): array
    {
        return array_map(static fn (PackageInterface $package): string => $package->getName(), $packages);
    }
}
