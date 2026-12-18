<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Integration\Step;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Step\VcsIgnoreCheckStep;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\Paths;
use WeCodeMore\WpStarter\Util\SystemProcess;

#[BackupGlobals(true)]
#[CoversClass(VcsIgnoreCheckStep::class)]
class VcsIgnoreCheckStepTest extends TestCase
{
    private const PROJECT_FILES = [
        'vendor/autoload.php' => '<?php',
        'public/wp/index.php' => '<?php',
        'public/wp-content/index.php' => '<?php',
        'public/index.php' => '<?php',
        'public/wp-config.php' => '<?php',
        'wp-config.php' => '<?php',
        '.env' => 'FOO=bar',
    ];

    /** Variables that make Git work on a repository that is not the one in the current folder. */
    private const GIT_ENV_VARS = [
        'GIT_ALTERNATE_OBJECT_DIRECTORIES',
        'GIT_COMMON_DIR',
        'GIT_DIR',
        'GIT_INDEX_FILE',
        'GIT_OBJECT_DIRECTORY',
        'GIT_PREFIX',
        'GIT_WORK_TREE',
    ];

    private string $git = '';

    /** @var array<string, string> */
    private array $gitEnvVars = [];

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        // These are set, for example, when tests run in a Git hook. Without removing them, the Git
        // commands executed here would change the repository they point to.
        foreach (self::GIT_ENV_VARS as $name) {
            $value = getenv($name);
            if ($value !== false) {
                $this->gitEnvVars[$name] = $value;
                putenv($name);
            }
            unset($_ENV[$name], $_SERVER[$name]);
        }

        $git = (new ExecutableFinder())->find('git');
        if ($git === null) {
            static::markTestSkipped('Git is not available.');
        }
        $this->git = $git;
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        foreach ($this->gitEnvVars as $name => $value) {
            putenv("{$name}={$value}");
        }
        $this->gitEnvVars = [];

        parent::tearDown();
    }

    #[Test]
    public function runReportsPathsNotGitIgnored(): void
    {
        $dir = $this->createGitProject("vendor/\n.env\npublic/wp/\n");
        $io = new TestIo();
        [$step, $config, $paths] = $this->factoryStep($dir, $io);

        $result = $step->run($config, $paths);

        static::assertSame(Step::NONE, $result);
        static::assertSame('', $step->success());
        $output = $io->allOutput();
        static::assertMatchesRegularExpression('~not Git-ignored~i', $output);
        static::assertMatchesRegularExpression('~- public/wp-content/~', $output);
        static::assertMatchesRegularExpression('~- wp-config\.php~', $output);
        static::assertMatchesRegularExpression('~- public/wp-config\.php~', $output);
        static::assertMatchesRegularExpression('~- public/index\.php~', $output);
        static::assertDoesNotMatchRegularExpression('~- vendor/~', $output);
        static::assertDoesNotMatchRegularExpression('~- \.env~', $output);
        static::assertDoesNotMatchRegularExpression('~- public/wp/~', $output);
    }

    #[Test]
    public function runSucceedsWhenAllPathsAreGitIgnored(): void
    {
        $dir = $this->createGitProject("vendor/\n.env\n/wp-config.php\npublic/*\n");
        $io = new TestIo();
        [$step, $config, $paths] = $this->factoryStep($dir, $io);

        $result = $step->run($config, $paths);

        static::assertSame(Step::SUCCESS, $result);
        static::assertMatchesRegularExpression('~all.+?Git-ignored~i', $step->success());
        static::assertSame([], $io->errors());
    }

    #[Test]
    #[DataProvider('gitLocaleProvider')]
    public function runWarnsWhenRepositoryHasNoCommitsWhateverGitLanguage(array $gitEnv): void
    {
        $dir = $this->createGitProject("vendor/\n", commit: false);
        $io = new TestIo();
        /** @var array<string, string> $gitEnv */
        [$step, $config, $paths] = $this->factoryStep($dir, $io, $gitEnv);

        static::assertSame(Step::NONE, $step->run($config, $paths));
        static::assertMatchesRegularExpression('~no commits~i', $io->allOutput());
        static::assertSame([], $io->errors());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function gitLocaleProvider(): iterable
    {
        yield 'default locale' => [[]];
        yield 'non-English locale' => [
            ['LANG' => 'de_DE.UTF-8', 'LC_ALL' => 'de_DE.UTF-8', 'LANGUAGE' => 'de'],
        ];
    }

    /**
     * @param string $gitignore
     * @param bool $commit
     * @return string
     */
    private function createGitProject(string $gitignore, bool $commit = true): string
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::PROJECT_FILES);
        $this->createFiles($dir, ['.gitignore' => $gitignore]);

        $this->git($dir, 'init', '-q');
        if ($commit) {
            $this->git($dir, 'add', '.gitignore');
            $this->git(
                $dir,
                '-c',
                'user.name=WP Starter Tests',
                '-c',
                'user.email=tests@example.com',
                '-c',
                'commit.gpgsign=false',
                'commit',
                '-q',
                '-m',
                'Init'
            );
        }

        return $dir;
    }

    /**
     * @param string $dir
     * @param string ...$args
     * @return void
     */
    private function git(string $dir, string ...$args): void
    {
        $process = new Process([$this->git, ...$args], $dir);
        $process->run();
        if (!$process->isSuccessful()) {
            static::markTestSkipped('Git setup failed: ' . $process->getErrorOutput());
        }
    }

    /**
     * @param array<string, string> $gitEnv
     * @return array{VcsIgnoreCheckStep, Config, Paths}
     */
    private function factoryStep(string $dir, TestIo $io, array $gitEnv = []): array
    {
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig([Config::IS_WPSTARTER_SELECTED_COMMAND => true], $paths);
        $wpIo = new Io($io);
        $process = (new SystemProcess($paths, $wpIo))->withEnvironment($gitEnv);
        $locator = $this->factoryLocator($paths, $config, $io, $wpIo, $process);

        return [new VcsIgnoreCheckStep($locator), $config, $paths];
    }
}
