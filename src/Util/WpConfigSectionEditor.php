<?php

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Util;

use Composer\Util\Filesystem as ComposerFilesystem;
use WeCodeMore\WpStarter\Config\Config;

class WpConfigSectionEditor
{
    private string|null $wpPath = null;

    /**
     * @param Paths $paths
     * @param ComposerFilesystem $filesystem
     * @param Config|null $config Used to locate wp-config.php (it might not be in root).
     */
    public function __construct(
        private readonly Paths $paths,
        private readonly ComposerFilesystem $filesystem,
        private readonly ?Config $config = null
    ) {
    }

    /**
     * @param string $section
     * @param string $newContent
     * @return void
     */
    public function append(string $section, string $newContent): void
    {
        $this->edit($section, $newContent, WpConfigEditMode::Append);
    }

    /**
     * @param string $section
     * @param string $newContent
     * @return void
     */
    public function prepend(string $section, string $newContent): void
    {
        $this->edit($section, $newContent, WpConfigEditMode::Prepend);
    }

    /**
     * @param string $section
     * @param string $newContent
     * @return void
     */
    public function replace(string $section, string $newContent): void
    {
        $this->edit($section, $newContent, WpConfigEditMode::Replace);
    }

    /**
     * @param string $section
     * @return void
     */
    public function delete(string $section): void
    {
        $this->replace($section, '');
    }

    /**
     * @param string $section
     * @return string
     */
    public function sectionContent(string $section): string
    {
        preg_match(
            self::sectionRegex(strtoupper(trim($section))),
            $this->currentContent(),
            $matches
        );

        $content = is_string($matches[2] ?? null) ? $matches[2] : '';
        if ($content === '') {
            return '';
        }

        $lines = array_map('trim', explode("\n", trim($content)));

        return implode("\n", $lines);
    }

    /**
     * @param string $section
     * @param string $newContent
     * @param WpConfigEditMode $mode
     * @return void
     */
    private function edit(string $section, string $newContent, WpConfigEditMode $mode): void
    {
        // Same normalization as `sectionContent()`: labels in wp-config.php are uppercase.
        $section = strtoupper(trim($section));
        $content = $this->currentContent();

        $newContentLines = array_map('rtrim', explode("\n", $newContent));
        $newContent = implode("\n    ", $newContentLines);

        $newSection = "    " . trim($newContent);
        if (trim($newContent) === '') {
            $newSection = '';
        }

        $isReplace = $mode === WpConfigEditMode::Replace;
        // Nothing to append or prepend. Replacing with nothing empties the section.
        if (($newSection === '') && !$isReplace) {
            return;
        }

        $editing = ($newSection === '')
            ? PHP_EOL
            : $this->wrapSectionInEditHash($newSection, $mode);
        if (!$isReplace && str_contains($content, $editing)) {
            return;
        }

        $original = $content;
        // A callback, so that "$n" or "\n" in the new content are not read as backreferences.
        $replaced = preg_replace_callback(
            self::sectionRegex($section),
            static fn (array $matches): string => self::editedSection(
                $matches,
                $editing,
                $mode
            ),
            $content
        );

        if ($replaced === null) {
            throw new \Exception("Failed replacing section {$section} in wp-config.php.");
        }

        if ($original === $replaced) {
            return;
        }

        $pathToFile = $this->wpConfigPath();
        if (file_put_contents($pathToFile, $replaced) === false) {
            throw new \Exception("Error writing {$pathToFile} with edited {$section} section.");
        }
    }

    /**
     * @param array<array-key, string> $matches
     * @param string $editing
     * @param WpConfigEditMode $mode
     * @return string
     */
    private static function editedSection(
        array $matches,
        string $editing,
        WpConfigEditMode $mode
    ): string {

        $newBody = match ($mode) {
            WpConfigEditMode::Append => $matches[2] . "{$editing}\n",
            WpConfigEditMode::Prepend => "\n{$editing}" . $matches[2],
            WpConfigEditMode::Replace => $editing,
        };

        return $matches[1] . $newBody . $matches[3];
    }

    /**
     * @return string
     */
    private function wpConfigPath(): string
    {
        if (($this->wpPath ?? '') !== '') {
            return $this->wpPath;
        }

        $dir = $this->config?->get(Config::WP_CONFIG_PATH)->unwrapOrFallback();
        $pathToFile = (is_string($dir) && ($dir !== ''))
            ? $this->filesystem->normalizePath("{$dir}/wp-config.php")
            : $this->paths->root('wp-config.php');
        if (!file_exists($pathToFile)) {
            throw new \Exception("Could not find {$pathToFile}.");
        }

        $this->wpPath = $pathToFile;

        return $pathToFile;
    }

    /**
     * @return string
     */
    private function currentContent(): string
    {
        $pathToFile = $this->wpConfigPath();
        $content = file_get_contents($pathToFile) ?: '';
        if ($content === '') {
            throw new \Exception("Could not read {$pathToFile} content.");
        }

        return $content;
    }

    /**
     * @param string $section
     * @param WpConfigEditMode $mode
     * @return string
     */
    private function wrapSectionInEditHash(string $section, WpConfigEditMode $mode): string
    {
        if ($mode === WpConfigEditMode::Replace) {
            return "\n{$section}\n";
        }
        // Only the code is hashed (whitespace-insensitive), so the same append/prepend is a no-op
        // whoever calls it and wherever WP Starter is installed.
        $hash = md5((string) preg_replace('~\s+~', '', $section));
        $id = "{$mode->value}-{$hash}";

        return "# <{$id}>\n{$section}\n# </{$id}>";
    }

    /**
     * The label must not be part of a longer label, e.g. "CACHE" must not match "ENV_CACHE".
     *
     * @param string $section
     * @return non-empty-string
     */
    private static function sectionRegex(string $section): string
    {
        $label = preg_quote($section, '~');

        return "~((?<!\\w){$label}\\s*:\\s*\\{)(.*?)(\\}\\s*#@@/{$label}(?!\\w))~s";
    }
}
