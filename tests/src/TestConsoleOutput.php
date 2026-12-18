<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests;

use Symfony\Component\Console\Exception\LogicException;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatterInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\ConsoleSectionOutput;
use Symfony\Component\Console\Output\Output;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\StreamOutput;

final class TestConsoleOutput extends Output implements ConsoleOutputInterface
{
    /** @var resource */
    private $stream;

    private StreamOutput $errorOutput;

    /** @var array<ConsoleSectionOutput> */
    private array $sections = [];

    /**
     * @return resource
     *
     * phpcs:disable Syde.Functions.ReturnTypeDeclaration
     */
    private static function openStream()
    {
        // phpcs:enable Syde.Functions.ReturnTypeDeclaration
        $stream = fopen('php://memory', 'w+');
        if ($stream === false) {
            throw new RuntimeException('Failed to open stream.');
        }

        return $stream;
    }

    /**
     * @param resource $stream
     * @return string
     *
     * phpcs:disable Syde.Functions.ArgumentTypeDeclaration
     */
    private static function readStream($stream): string
    {
        // phpcs:enable Syde.Functions.ArgumentTypeDeclaration
        $contents = stream_get_contents($stream, -1, 0);
        if ($contents === false) {
            throw new RuntimeException('Failed to read stream contents.');
        }

        return $contents;
    }

    /**
     * @param OutputInterface::VERBOSITY_* $verbosity
     * @param bool $decorated
     * @param OutputFormatterInterface|null $formatter
     */
    public function __construct(
        int $verbosity = self::VERBOSITY_NORMAL,
        bool $decorated = false,
        ?OutputFormatterInterface $formatter = null
    ) {

        parent::__construct($verbosity, $decorated, $formatter);
        $this->stream = self::openStream();
        $this->errorOutput = new StreamOutput(
            self::openStream(),
            $verbosity,
            $decorated,
            $this->getFormatter()
        );
    }

    /**
     * @return string
     */
    public function getOutputContents(): string
    {
        return self::readStream($this->stream);
    }

    /**
     * @return string
     */
    public function getErrorOutputContents(): string
    {
        return self::readStream($this->errorOutput->getStream());
    }

    /**
     * @return OutputInterface
     */
    public function getErrorOutput(): OutputInterface
    {
        return $this->errorOutput;
    }

    /**
     * @param OutputInterface $error
     * @return void
     */
    public function setErrorOutput(OutputInterface $error): void
    {
        throw new LogicException(__CLASS__ . ' does not support modifying the error output.');
    }

    /**
     * @return ConsoleSectionOutput
     */
    public function section(): ConsoleSectionOutput
    {
        return new ConsoleSectionOutput(
            $this->stream,
            $this->sections,
            $this->getVerbosity(),
            $this->isDecorated(),
            $this->getFormatter()
        );
    }

    /**
     * @param OutputInterface::VERBOSITY_* $level
     * @return void
     */
    public function setVerbosity(int $level): void
    {
        parent::setVerbosity($level);
        $this->errorOutput->setVerbosity($level);
    }

    /**
     * @param bool $decorated
     * @return void
     */
    public function setDecorated(bool $decorated): void
    {
        parent::setDecorated($decorated);
        $this->errorOutput->setDecorated($decorated);
    }

    /**
     * @param OutputFormatterInterface $formatter
     * @return void
     */
    public function setFormatter(OutputFormatterInterface $formatter): void
    {
        parent::setFormatter($formatter);
        $this->errorOutput->setFormatter($formatter);
    }

    /**
     * @param string $message
     * @param bool $newline
     * @return void
     */
    protected function doWrite(string $message, bool $newline): void
    {
        if ($newline) {
            $message .= \PHP_EOL;
        }

        fwrite($this->stream, $message);
    }
}
