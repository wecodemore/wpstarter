<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter;

use Composer\Command\BaseCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use WeCodeMore\WpStarter\Util\SelectedStepsFactory;

final class WpStarterCommand extends BaseCommand
{
    /**
     * @return void
     */
    protected function configure(): void
    {
        $this
            ->setName('wpstarter')
            ->setDescription('Run WP Starter workflow.')
            ->addUsage('wpstarter config [<key>]')
            ->addOption(
                'skip',
                null,
                InputOption::VALUE_NONE,
                'Enable opt-out mode: provided step names are those to skip, not those to run.'
            )
            ->addOption(
                'skip-custom',
                null,
                InputOption::VALUE_NONE,
                'Skip any step defined in "custom-steps" setting.'
            )
            ->addOption(
                'ignore-skip-config',
                null,
                InputOption::VALUE_NONE,
                'Ignore "skip-steps" config.'
            )
            ->addOption(
                'list',
                null,
                InputOption::VALUE_NONE,
                'List available commands.'
            )
            ->addArgument(
                'steps',
                InputArgument::IS_ARRAY | InputArgument::OPTIONAL,
                'Which steps to run (or to skip). Separate step names with a space.'
            );
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $composer = $this->requireComposer(false, false);

        if ($composer->getPackage()->getType() === ComposerPlugin::EXTENSIONS_TYPE) {
            $this->writeError(
                $output,
                'WP Starter command does not work when root package is of type'
                . ' "wpstarter-extension".'
            );

            return 1;
        }

        try {
            $plugin = new ComposerPlugin();
            $plugin->setupAutoload();
            $plugin->activate($composer, $this->getIO());

            [$flags, $selected, $isConfig] = $this->parseInput($input);
            if ($isConfig) {
                $plugin->readConfig(...$selected);

                return 0;
            }

            $plugin->run(new SelectedStepsFactory($flags, ...$selected));

            return 0;
        } catch (\Throwable $throwable) {
            $this->writeError($output, $throwable->getMessage());

            return 1;
        }
    }

    /**
     * @param InputInterface $input
     * @return array{int, list<string>, bool}
     */
    private function parseInput(InputInterface $input): array
    {
        /** @var list<string> $selected */
        $selected = (array) ($input->getArgument('steps') ?: []);

        if (($selected !== []) && in_array('config', array_map('strtolower', $selected), true)) {
            return $this->parseConfigInput($input, $selected);
        }

        return $this->parseCommandInput($input, $selected);
    }

    /**
     * @param InputInterface $input
     * @param list<string> $selected
     * @return array{int, list<string>, bool}
     */
    private function parseCommandInput(InputInterface $input, array $selected): array
    {
        $options = $this->readOptions($input);

        $flags = $options['list']
            ? SelectedStepsFactory::MODE_LIST
            : SelectedStepsFactory::MODE_COMMAND;
        if ($options['skip']) {
            $flags |= SelectedStepsFactory::MODE_OPT_OUT;
        }
        if ($options['skip-custom']) {
            $flags |= SelectedStepsFactory::SKIP_CUSTOM_STEPS;
        }
        if ($options['ignore-skip-config']) {
            $flags |= SelectedStepsFactory::IGNORE_SKIP_STEPS_CONFIG;
        }

        if ((($selected !== []) && !$options['skip']) && $options['list']) {
            throw new \Error('The `--list` flag can not be combined step names.');
        }

        if ($options['list'] && $options['skip'] && ($selected === [])) {
            throw new \Error('The `--skip` flag requires one or more step names.');
        }

        return [$flags, $selected, false];
    }

    /**
     * @param InputInterface $input
     * @param list<string> $selected
     * @return array{int, list<string>, bool}
     */
    private function parseConfigInput(InputInterface $input, array $selected): array
    {
        if (array_filter($this->readOptions($input), 'boolval') !== []) {
            throw new \Error(
                "The `config` sub-command can not be combined with any wpstarter flag."
            );
        }

        if (count($selected) > 2) {
            throw new \Error("The `config` sub-command only accepts zero or one argument.");
        }

        if (strtolower($selected[0]) !== 'config') {
            throw new \Error("The `config` sub-command must be provided before its argument.");
        }

        array_shift($selected);

        return [-1, $selected, true];
    }

    /**
     * @param InputInterface $input
     * @return array{"skip":bool, "skip-custom":bool, "ignore-skip-config":bool, "list": bool}
     */
    private function readOptions(InputInterface $input): array
    {
        $names = [
            'skip',
            'skip-custom',
            'ignore-skip-config',
            'list',
        ];

        $options = [];
        foreach ($names as $name) {
            $options[$name] = $input->hasOption($name) && (bool) $input->getOption($name);
        }

        return $options;
    }

    /**
     * @param OutputInterface $output
     * @param string $message
     * @return void
     */
    private function writeError(OutputInterface $output, string $message): void
    {
        if (trim($message) === '') {
            return;
        }
        $words = explode(' ', $message);
        $lines = [];
        $line = '';
        foreach ($words as $word) {
            if (strlen($line . $word) < 60) {
                $line .= ($line !== '') ? " {$word}" : $word;
                continue;
            }

            $lines[] = "  {$line}  ";
            $line = $word;
        }

        /** @var list<non-falsy-string> $lines */
        if ($line !== '') {
            $lines[] = "  {$line}  ";
        }
        $lenMax = ($lines === []) ? 0 : max(array_map('strlen', $lines));
        $empty = '<error>' . str_repeat(' ', $lenMax) . '</error>';
        $errors = ['', $empty];
        foreach ($lines as $line) {
            $lineLen = strlen($line);
            if ($lineLen < $lenMax) {
                $line .= str_repeat(' ', $lenMax - $lineLen);
            }
            $errors[] = "<error>{$line}</error>";
        }

        $errors[] = $empty;
        $errors[] = '';

        if ($output instanceof ConsoleOutputInterface) {
            $output = $output->getErrorOutput();
        }

        $output->writeln($errors);
    }
}
