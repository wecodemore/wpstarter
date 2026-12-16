<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Integration\Util;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Tests\IntegrationTestCase;
use WeCodeMore\WpStarter\Util\UrlDownloader;

#[CoversClass(UrlDownloader::class)]
class UrlDownloaderTest extends IntegrationTestCase
{
    #[Test]
    public function testFetchFailsForWrongUrl(): void
    {
        $downloader = $this->factoryUrlDownloader();

        static::assertSame('', $downloader->fetch('-https://example.com'));
    }

    #[Test]
    public function testFetch(): void
    {
        $downloader = $this->factoryUrlDownloader();

        $html = $downloader->fetch('https://www.w3.org/');

        static::assertStringContainsString('<html', $html);
        static::assertStringContainsString('World Wide Web', $html);
    }

    #[Test]
    public function testSave(): void
    {
        $downloader = $this->factoryUrlDownloader();

        $targetFile = getenv('TESTS_FIXTURES_PATH') . '/w3c.html';
        if (file_exists($targetFile)) {
            @unlink($targetFile);
            if (file_exists($targetFile)) {
                static::markTestSkipped("Could not delete {$targetFile}.");
            }
        }

        static::assertTrue($downloader->save('https://www.w3.org/', $targetFile));
        static::assertTrue(file_exists($targetFile));

        $html = file_get_contents($targetFile) ?: '';
        @unlink($targetFile);

        static::assertStringContainsString('<html', $html);
        static::assertStringContainsString('World Wide Web', $html);
    }
}
