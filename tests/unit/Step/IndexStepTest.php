<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Step;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Step\IndexStep;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Tests\TestCase;

#[CoversClass(IndexStep::class)]
class IndexStepTest extends TestCase
{
    #[Test]
    #[DataProvider('provideLayouts')]
    public function runWritesIndexInWpParentRequiringWpIndex(array $extra, string $wpParent): void
    {
        /** @var array<string, string> $extra */

        $dir = $this->createTempDir();
        $wpIndex = ltrim("{$wpParent}/", '/') . basename($extra['wordpress-install-dir']);
        $this->createFiles($dir, ["{$wpIndex}/index.php" => '<?php']);
        $paths = $this->factoryPaths($dir, $extra);
        $step = new IndexStep($this->factoryLocator($paths));

        $result = $step->run($this->factoryConfig([], $paths), $paths);

        $target = $step->targetPath($paths);
        static::assertSame(Step::SUCCESS, $result);
        static::assertSame(rtrim("{$dir}/{$wpParent}", '/') . '/index.php', $target);
        $required = realpath(dirname($target) . $this->requiredPath($target));
        static::assertIsString($required);
        static::assertSame(realpath("{$dir}/{$wpIndex}/index.php"), $required);
    }

    #[Test]
    public function runFailsWhenTargetIsNotWritable(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, ['public/index.php/file' => '']);
        $paths = $this->factoryPaths($dir);
        $step = new IndexStep($this->factoryLocator($paths));

        static::assertSame(Step::ERROR, $step->run($this->factoryConfig([], $paths), $paths));
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function provideLayouts(): iterable
    {
        yield 'wp in subfolder of webroot' => [
            [
                'wordpress-install-dir' => 'public/wp',
                'wordpress-content-dir' => 'public/wp-content',
            ],
            'public',
        ];
        yield 'wp in subfolder of root' => [
            ['wordpress-install-dir' => 'wp', 'wordpress-content-dir' => 'wp-content'],
            '',
        ];
        yield 'deeply nested wp' => [
            ['wordpress-install-dir' => 'web/cms/wp', 'wordpress-content-dir' => 'web/cms/content'],
            'web/cms',
        ];
    }

    /**
     * @param string $file
     * @return string
     */
    private function requiredPath(string $file): string
    {
        $content = (string) file_get_contents($file);
        static::assertMatchesRegularExpression("~require.+?__DIR__\s*\.\s*'([^']+)'~", $content);
        preg_match("~__DIR__\s*\.\s*'([^']+)'~", $content, $matches);

        return $matches[1] ?? '';
    }
}
