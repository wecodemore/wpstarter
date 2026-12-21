<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Integration\Util;

use Composer\Package\PackageInterface;
use Composer\Util\Filesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Tests\IntegrationTestCase;
use WeCodeMore\WpStarter\Util\PackageFinder;

#[CoversClass(PackageFinder::class)]
class PackageFinderTest extends IntegrationTestCase
{
    #[Test]
    public function testFindByType(): void
    {
        $finder = $this->factoryFinder();

        $plugins = $finder->findByType('composer-plugin');
        $names = [];

        foreach ($plugins as $plugin) {
            static::assertInstanceOf(PackageInterface::class, $plugin);
            $names[] = $plugin->getName();
        }

        static::assertContains('composer/installers', $names);
    }

    #[Test]
    public function testFindPathOf(): void
    {
        $finder = $this->factoryFinder();

        $composerInstallers = $finder->findByName('composer/installers');

        static::assertInstanceOf(PackageInterface::class, $composerInstallers);

        $path = $finder->findPathOf($composerInstallers);
        $paths = explode('/vendor/', $path);
        /** @var string $vendorDir */
        $vendorDir = $this->factoryComposerConfig()->get('vendor-dir');

        $expectedVendor = str_replace('\\', '/', $vendorDir);

        static::assertCount(2, $paths);
        static::assertSame("{$paths[0]}/vendor", $expectedVendor);
    }

    #[Test]
    public function testFindByVendor(): void
    {
        $finder = $this->factoryFinder();

        $composerPackages = $finder->findByVendor('composer');

        $names = [];
        foreach ($composerPackages as $package) {
            static::assertInstanceOf(PackageInterface::class, $package);
            $names[] = $package->getName();
        }

        static::assertContains('composer/composer', $names);
        static::assertContains('composer/installers', $names);
    }

    #[Test]
    public function testFindByName(): void
    {
        $finder = $this->factoryFinder();

        $dotenv = $finder->findByName('*/dot*');

        static::assertInstanceOf(PackageInterface::class, $dotenv);
        static::assertSame('symfony/dotenv', $dotenv->getName());
    }

    #[Test]
    public function testSearch(): void
    {
        $finder = $this->factoryFinder();

        $phpcsPackages = $finder->search('c*er/*er*');
        $names = [];
        foreach ($phpcsPackages as $package) {
            static::assertInstanceOf(PackageInterface::class, $package);
            $names[] = $package->getName();
        }

        static::assertTrue(in_array('composer/composer', $names, true));
        static::assertTrue(in_array('composer/installers', $names, true));
    }

    /**
     * @return PackageFinder
     */
    private function factoryFinder(): PackageFinder
    {
        $composer = $this->factoryComposer();

        return new PackageFinder(
            $composer->getRepositoryManager()->getLocalRepository(),
            $composer->getInstallationManager(),
            new Filesystem()
        );
    }
}
