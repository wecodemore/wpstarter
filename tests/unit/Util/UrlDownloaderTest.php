<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Util;

use Composer\Downloader\TransportException;
use Composer\Util\Filesystem as ComposerFilesystem;
use Composer\Util\Http\Response;
use Composer\Util\HttpDownloader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Util\UrlDownloader;

#[CoversClass(UrlDownloader::class)]
class UrlDownloaderTest extends TestCase
{
    private const URL = 'https://example.com/file.txt';

    #[Test]
    #[DataProvider('provideStatusCodes')]
    public function fetchReturnsBodyOnlyForSuccessfulResponses(int $status, bool $success): void
    {
        $http = \Mockery::mock(HttpDownloader::class);
        $http->expects('get')->with(self::URL)->andReturn($this->response($status, 'Hello'));

        $downloader = new UrlDownloader($http, new ComposerFilesystem());
        $result = $downloader->fetch(self::URL);

        static::assertSame($success ? 'Hello' : '', $result);
        static::assertSame($success, $downloader->error() === '');
    }

    #[Test]
    public function fetchFailsOnEmptyBody(): void
    {
        $http = \Mockery::mock(HttpDownloader::class);
        $http->expects('get')->with(self::URL)->andReturn($this->response(200, ''));

        $downloader = new UrlDownloader($http, new ComposerFilesystem());

        static::assertSame('', $downloader->fetch(self::URL));
        static::assertMatchesRegularExpression('/response/i', $downloader->error());
    }

    #[Test]
    public function fetchCapturesTransportErrors(): void
    {
        $http = \Mockery::mock(HttpDownloader::class);
        $http->expects('get')->andThrow(new TransportException('Connection refused'));

        $downloader = new UrlDownloader($http, new ComposerFilesystem());

        static::assertSame('', $downloader->fetch(self::URL));
        static::assertStringContainsString('Connection refused', $downloader->error());
    }

    #[Test]
    public function fetchRejectsInvalidUrlWithoutRequest(): void
    {
        $http = \Mockery::mock(HttpDownloader::class);
        $http->shouldNotReceive('get');

        $downloader = new UrlDownloader($http, new ComposerFilesystem());

        static::assertSame('', $downloader->fetch('not a url'));
        static::assertMatchesRegularExpression('/invalid.+url/i', $downloader->error());
    }

    #[Test]
    #[DataProvider('provideStatusCodes')]
    public function saveCreatesTargetDirAndReportsStatus(int $status, bool $success): void
    {
        $target = $this->createTempDir() . '/sub/dir/file.txt';

        $http = \Mockery::mock(HttpDownloader::class);
        $http->expects('copy')->with(self::URL, $target)->andReturn($this->response($status, null));

        $downloader = new UrlDownloader($http, new ComposerFilesystem());

        static::assertSame($success, $downloader->save(self::URL, $target));
        static::assertDirectoryExists(dirname($target));
    }

    #[Test]
    public function saveCapturesTransportErrors(): void
    {
        $http = \Mockery::mock(HttpDownloader::class);
        $http->expects('copy')->andThrow(new TransportException('Connection refused'));

        $downloader = new UrlDownloader($http, new ComposerFilesystem());

        static::assertFalse($downloader->save(self::URL, $this->createTempDir() . '/file.txt'));
        static::assertStringContainsString('Connection refused', $downloader->error());
    }

    #[Test]
    public function saveRejectsInvalidUrlWithoutRequest(): void
    {
        $http = \Mockery::mock(HttpDownloader::class);
        $http->shouldNotReceive('copy');

        $downloader = new UrlDownloader($http, new ComposerFilesystem());

        static::assertFalse($downloader->save('not a url', $this->createTempDir() . '/file.txt'));
        static::assertMatchesRegularExpression('/invalid.+url/i', $downloader->error());
    }

    #[Test]
    public function errorIsResetOnEachCall(): void
    {
        $http = \Mockery::mock(HttpDownloader::class);
        $http->expects('get')->with(self::URL)->andReturn($this->response(200, 'Hello'));

        $downloader = new UrlDownloader($http, new ComposerFilesystem());
        $downloader->fetch('not a url');
        static::assertNotSame('', $downloader->error());

        $downloader->fetch(self::URL);
        static::assertSame('', $downloader->error());
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function provideStatusCodes(): iterable
    {
        yield '199' => [199, false];
        yield '200' => [200, true];
        yield '204' => [204, true];
        yield '299' => [299, true];
        yield '301' => [301, false];
        yield '404' => [404, false];
        yield '500' => [500, false];
    }

    /**
     * @param int $status
     * @param string|null $body
     * @return Response
     */
    private function response(int $status, ?string $body): Response
    {
        return new Response(['url' => self::URL], $status, [], $body);
    }
}
