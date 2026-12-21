<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Util;

use Composer\Util\Filesystem as ComposerFilesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Util\WpConfigSectionEditor;

#[CoversClass(WpConfigSectionEditor::class)]
class WpConfigSectionEditorTest extends TestCase
{
    private const CONTENT = <<<'PHP'
        <?php

        ONE : {
            /** Section one */
        } #@@/ONE

        TWO : {
            /** Section two */
            $two = 2;
        } #@@/TWO

        THREE : {
            /** Section three */
        } #@@/THREE

        PHP;

    private string $root = '';

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->root = $this->createTempDir();
        $this->createFiles($this->root, ['wp-config.php' => self::CONTENT]);
    }

    #[Test]
    #[DataProvider('provideLabels')]
    public function sectionContentIgnoresLabelCaseAndSpaces(string $label): void
    {
        $content = $this->factoryEditor()->sectionContent($label);

        static::assertSame("/** Section two */\n\$two = 2;", $content);
    }

    #[Test]
    public function sectionContentIsEmptyForUnknownSection(): void
    {
        static::assertSame('', $this->factoryEditor()->sectionContent('FOUR'));
    }

    #[Test]
    public function appendAndPrependWrapContentAroundSection(): void
    {
        $editor = $this->factoryEditor();
        $editor->append('one', "appended 1\nappended 2");
        $editor->prepend('ONE', 'prepended');

        $lines = explode("\n", $editor->sectionContent('ONE'));

        static::assertCount(8, $lines);
        static::assertMatchesRegularExpression('~^# <(P-[a-f0-9]+)>$~', $lines[0]);
        static::assertSame('prepended', $lines[1]);
        static::assertSame('# </' . substr($lines[0], 3), $lines[2]);
        static::assertSame('/** Section one */', $lines[3]);
        static::assertMatchesRegularExpression('~^# <(A-[a-f0-9]+)>$~', $lines[4]);
        static::assertSame(['appended 1', 'appended 2'], [$lines[5], $lines[6]]);
        static::assertSame('# </' . substr($lines[4], 3), $lines[7]);
    }

    #[Test]
    public function appendingSameContentTwiceIsNoop(): void
    {
        $editor = $this->factoryEditor();
        foreach (['same', ' same ', "same\n", 'other', 'same'] as $content) {
            $editor->append('THREE', $content);
        }

        $content = $editor->sectionContent('THREE');

        static::assertSame(1, substr_count($content, 'same'));
        static::assertSame(1, substr_count($content, 'other'));
        static::assertLessThan(strpos($content, 'other'), strpos($content, 'same'));
    }

    #[Test]
    public function prependingSameContentTwiceIsNoop(): void
    {
        $editor = $this->factoryEditor();
        $editor->prepend('THREE', 'same');
        $editor->prepend('THREE', 'same');

        static::assertSame(1, substr_count($editor->sectionContent('THREE'), 'same'));
    }

    #[Test]
    public function sameContentFromDifferentCallersIsAddedOnce(): void
    {
        $this->factoryEditor()->append('ONE', 'same');
        (fn () => $this->factoryEditor()->append('ONE', ' same '))();
        $this->factoryEditor()->prepend('ONE', 'same');
        (fn () => $this->factoryEditor()->prepend('ONE', "same\n"))();

        $content = $this->factoryEditor()->sectionContent('ONE');

        static::assertSame(2, substr_count($content, 'same'));
        static::assertSame(1, preg_match_all('~^# <A-~m', $content));
        static::assertSame(1, preg_match_all('~^# <P-~m', $content));
    }

    #[Test]
    #[DataProvider('provideBlankContent')]
    public function appendingOrPrependingBlankContentIsNoop(string $blank): void
    {
        $editor = $this->factoryEditor();
        $editor->append('ONE', $blank);
        $editor->prepend('TWO', $blank);

        static::assertSame(self::CONTENT, $this->currentContent());
    }

    #[Test]
    public function labelsDoNotMatchLongerLabels(): void
    {
        $this->createFiles(
            $this->root,
            [
                'wp-config.php' => <<<'PHP'
                    <?php
                    ENV_CACHE : {
                        $envCache = 1;
                    } #@@/ENV_CACHE
                    CACHE_X : {
                        $cacheX = 1;
                    } #@@/CACHE_X
                    CACHE : {
                        $cache = 1;
                    } #@@/CACHE
                    PHP,
            ]
        );

        $editor = $this->factoryEditor();
        static::assertSame('$cache = 1;', $editor->sectionContent('CACHE'));
        static::assertSame('', $editor->sectionContent('ENV'));

        $editor->replace('CACHE', 'replaced');
        $editor->append('ENV', 'appended');

        static::assertSame('replaced', $editor->sectionContent('CACHE'));
        static::assertSame('$envCache = 1;', $editor->sectionContent('ENV_CACHE'));
        static::assertSame('$cacheX = 1;', $editor->sectionContent('CACHE_X'));
        static::assertStringNotContainsString('appended', $this->currentContent());
    }

    #[Test]
    public function emptySectionCanBeEdited(): void
    {
        $this->createFiles($this->root, ['wp-config.php' => "<?php\nEMPTY : {} #@@/EMPTY\n"]);

        $editor = $this->factoryEditor();
        $editor->append('EMPTY', 'appended');
        $content = $editor->sectionContent('EMPTY');

        static::assertMatchesRegularExpression('~^# <A-.+\nappended\n# </A-~', $content);
    }

    #[Test]
    public function replaceReplacesSectionContent(): void
    {
        $editor = $this->factoryEditor();
        $editor->replace('two', "new 1\nnew 2");
        $editor->replace('two', "new 1\nnew 2");

        static::assertSame("new 1\nnew 2", $editor->sectionContent('TWO'));
    }

    #[Test]
    public function replacedSectionCanBeAppendedTo(): void
    {
        $editor = $this->factoryEditor();
        $editor->replace('TWO', 'replaced');
        $editor->append('TWO', 'appended');

        $lines = explode("\n", $editor->sectionContent('TWO'));

        static::assertSame('replaced', $lines[0]);
        static::assertSame('appended', $lines[2]);
        static::assertCount(4, $lines);
    }

    #[Test]
    public function deleteEmptiesSection(): void
    {
        $editor = $this->factoryEditor();
        $editor->delete('two');

        static::assertSame('', $editor->sectionContent('TWO'));
        static::assertMatchesRegularExpression('~TWO : \{\s+} #@@/TWO~', $this->currentContent());
    }

    #[Test]
    public function editingOneSectionLeavesOthersUntouched(): void
    {
        $editor = $this->factoryEditor();
        $editor->replace('TWO', 'replaced');

        static::assertSame('/** Section one */', $editor->sectionContent('ONE'));
        static::assertSame('/** Section three */', $editor->sectionContent('THREE'));
        static::assertStringStartsWith("<?php\n\nONE : {", $this->currentContent());
    }

    #[Test]
    public function editingUnknownSectionDoesNotChangeFile(): void
    {
        $editor = $this->factoryEditor();
        $editor->append('FOUR', 'appended');
        $editor->replace('FOUR', 'replaced');

        static::assertSame(self::CONTENT, $this->currentContent());
    }

    #[Test]
    public function contentIsNotTreatedAsRegexReplacement(): void
    {
        $editor = $this->factoryEditor();
        $editor->replace('ONE', '$a = "$1 \\1 ${1}";');

        static::assertSame('$a = "$1 \\1 ${1}";', $editor->sectionContent('ONE'));
    }

    #[Test]
    public function usesWpConfigPathFromConfig(): void
    {
        $this->createFiles($this->root, ['public/wp-config.php' => self::CONTENT]);
        $paths = $this->factoryPaths($this->root);
        $config = $this->factoryConfig([Config::WP_CONFIG_PATH => "{$this->root}/public"], $paths);

        $editor = new WpConfigSectionEditor($paths, new ComposerFilesystem(), $config);
        $editor->replace('ONE', 'replaced');

        static::assertSame('replaced', $editor->sectionContent('ONE'));
        static::assertStringContainsString('replaced', $this->currentContent('public/'));
        static::assertSame(self::CONTENT, $this->currentContent());
    }

    #[Test]
    public function failsWhenWpConfigIsMissing(): void
    {
        $editor = new WpConfigSectionEditor(
            $this->factoryPaths($this->createTempDir()),
            new ComposerFilesystem()
        );

        $this->expectExceptionMessageMatches('/wp-config\.php/');

        $editor->sectionContent('ONE');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideLabels(): iterable
    {
        yield 'upper' => ['TWO'];
        yield 'lower' => ['two'];
        yield 'spaces' => [' Two '];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideBlankContent(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => [" \n\t "];
    }

    /**
     * @return WpConfigSectionEditor
     */
    private function factoryEditor(): WpConfigSectionEditor
    {
        return new WpConfigSectionEditor($this->factoryPaths($this->root), new ComposerFilesystem());
    }

    /**
     * @param string $subdir
     * @return string
     */
    private function currentContent(string $subdir = ''): string
    {
        return (string) file_get_contents("{$this->root}/{$subdir}wp-config.php");
    }
}
