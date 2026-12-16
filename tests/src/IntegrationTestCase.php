<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests;

use Composer;
use Composer\Factory;
use Composer\Util\Filesystem as ComposerFilesystem;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\HelperSet;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\TestOutput;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Util\Paths;
use WeCodeMore\WpStarter\Util\SystemProcess;
use WeCodeMore\WpStarter\Util\UrlDownloader;

abstract class IntegrationTestCase extends \PHPUnit\Framework\TestCase
{
    /** @var array<int, TestOutput> */
    private array $outputs = [];

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->outputs = [];
    }

    /**
     * @param int $verbosity
     * @return string
     */
    protected function collectOutput(int $verbosity = OutputInterface::VERBOSITY_NORMAL): string
    {
        if (isset($this->outputs[$verbosity])) {
            $output = $this->outputs[$verbosity]->getOutputContents();
            unset($this->outputs[$verbosity]);

            return $output;
        }

        return '';
    }

    /**
     * @param OutputInterface::VERBOSITY_* $verbosity
     * @return TestOutput
     */
    protected function factoryConsoleOutput(
        int $verbosity = OutputInterface::VERBOSITY_NORMAL
    ): TestOutput {

        if (isset($this->outputs[$verbosity])) {
            return $this->outputs[$verbosity];
        }

        $formatter = new OutputFormatter(false, Composer\Factory::createAdditionalStyles());
        $this->outputs[$verbosity] = new TestOutput(false, $verbosity, $formatter);

        return $this->outputs[$verbosity];
    }

    /**
     * @param string $input
     * @param OutputInterface::VERBOSITY_* $verbosity
     * @return Composer\IO\IOInterface
     */
    protected function factoryComposerIo(
        string $input = '',
        int $verbosity = OutputInterface::VERBOSITY_NORMAL
    ): Composer\IO\IOInterface {

        return new Composer\IO\ConsoleIO(
            new StringInput($input),
            $this->factoryConsoleOutput($verbosity),
            new HelperSet()
        );
    }

    /**
     * @param string|null $cwd
     * @param OutputInterface::VERBOSITY_* $verbosity
     * @param string $input
     * @param array $extra
     * @return Paths
     */
    protected function factoryPaths(
        ?string $cwd = null,
        int $verbosity = OutputInterface::VERBOSITY_NORMAL,
        string $input = '',
        array $extra = []
    ): Paths {

        $config = $this->factoryComposerConfig($input, $verbosity, $cwd);
        $filesystem = new Composer\Util\Filesystem();

        return (($cwd ?? '') !== '')
            ? Paths::withRoot($cwd, $config, $extra, $filesystem)
            : new Paths($config, $extra, $filesystem);
    }

    /**
     * @param string $input
     * @param OutputInterface::VERBOSITY_* $verbosity
     * @param string|null $cwd
     * @return Composer\Config
     */
    protected function factoryComposerConfig(
        string $input = '',
        int $verbosity = OutputInterface::VERBOSITY_NORMAL,
        ?string $cwd = null
    ): Composer\Config {

        $path = $cwd;
        if (($path ?? '') === '') {
            $path = getenv('PACKAGE_PATH');
            if ($path === false) {
                $path = null;
            }
        }

        return Composer\Factory::createConfig($this->factoryComposerIo($input, $verbosity), $path);
    }

    /**
     * @return Composer\Composer
     */
    protected function factoryComposer(): Composer\Composer
    {
        $path = ((string) getenv('PACKAGE_PATH')) . '/composer.json';

        return Composer\Factory::create($this->factoryComposerIo(), $path, true);
    }

    /**
     * @param string $cwd
     * @return SystemProcess
     */
    protected function factorySystemProcess(?string $cwd = null): SystemProcess
    {
        return new SystemProcess(
            $this->factoryPaths($cwd),
            new Io($this->factoryComposerIo())
        );
    }

    /**
     * @return UrlDownloader
     */
    protected function factoryUrlDownloader(): UrlDownloader
    {
        return new UrlDownloader(
            Factory::createHttpDownloader(
                $this->factoryComposerIo(),
                $this->factoryComposerConfig()
            ),
            new ComposerFilesystem(),
        );
    }
}
