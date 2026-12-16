<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Util;

/**
 * Helper to build files content from a template name and a series of variables that get replaced
 * in the template.
 */
class FileContentBuilder
{
    /**
     * @param Paths $paths
     * @param string $template
     * @param array<mixed> $vars
     * @return string
     */
    public function build(Paths $paths, string $template, array $vars = []): string
    {
        $template = $paths->template($template);

        if (($template === '') || !is_file($template) || !is_readable($template)) {
            throw new \Exception("Can't build file from template {$template}: file not found.");
        }

        $templateContent = @file_get_contents($template);
        if (($templateContent === false) || ($templateContent === '')) {
            throw new \Exception("Can't build file from empty template {$template}.");
        }

        return $this->render($templateContent, $vars);
    }

    /**
     * @param string $content
     * @param array<mixed> $vars
     * @return string
     */
    public function render(string $content, array $vars): string
    {
        foreach ($vars as $key => $value) {
            if (!is_string($key) || !is_scalar($value)) {
                continue;
            }

            $replacement = (string) $value;
            $safeKey = preg_quote($key, '~');
            // A callback, so that "$1" or "\1" in values are not backreferences.
            $replaced = preg_replace_callback(
                "~\{{3}\s*{$safeKey}\s*\}{3}~i",
                static fn (): string => $replacement,
                $content
            );
            if ($replaced !== null) {
                $content = $replaced;
            }
        }

        return $content;
    }
}
