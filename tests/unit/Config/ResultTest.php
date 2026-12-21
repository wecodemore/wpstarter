<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Config;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Result;
use WeCodeMore\WpStarter\Tests\TestCase;

#[CoversClass(Result::class)]
class ResultTest extends TestCase
{
    #[Test]
    public function okWrapsValue(): void
    {
        $result = Result::ok('foo');

        static::assertTrue($result->notEmpty());
        static::assertTrue($result->is('foo'));
        static::assertTrue($result->not('bar'));
        static::assertTrue($result->either('bar', 'foo'));
        static::assertFalse($result->either('bar', 'baz'));
        static::assertSame('foo', $result->unwrap());
        static::assertSame('foo', $result->unwrapOrFallback('fallback'));
    }

    #[Test]
    public function comparisonsAreStrict(): void
    {
        $result = Result::ok(1);

        static::assertFalse($result->is('1'));
        static::assertFalse($result->is(true));
        static::assertFalse($result->either('1', true, 1.0));
    }

    #[Test]
    public function okWithNullIsEmptyButNotAnError(): void
    {
        $result = Result::ok(null);

        static::assertFalse($result->notEmpty());
        static::assertTrue($result->is(null));
        static::assertNull($result->unwrap());
        static::assertSame('fallback', $result->unwrapOrFallback('fallback'));
    }

    #[Test]
    public function noneIsEmptyButNotAnError(): void
    {
        $result = Result::none();

        static::assertFalse($result->notEmpty());
        static::assertNull($result->unwrap());
        static::assertSame('fallback', $result->unwrapOrFallback('fallback'));
    }

    #[Test]
    public function errorUnwrapThrowsGivenError(): void
    {
        $error = new \RuntimeException('Something broke.');
        $result = Result::error($error);

        static::assertFalse($result->notEmpty());
        static::assertFalse($result->is(null));
        static::assertTrue($result->not(null));
        static::assertFalse($result->either(null, false));
        static::assertSame('fallback', $result->unwrapOrFallback('fallback'));

        try {
            $result->unwrap();
            static::fail('Errored result did not throw on unwrap.');
        } catch (\RuntimeException $thrown) {
            static::assertSame($error, $thrown);
        }
    }

    #[Test]
    public function errorWithoutThrowableStillThrowsOnUnwrap(): void
    {
        $this->expectException(\Error::class);

        Result::error()->unwrap();
    }

    #[Test]
    public function erroredThrowsErrorWithGivenMessage(): void
    {
        $this->expectException(\Error::class);
        $this->expectExceptionMessageMatches('/value.+?invalid/i');

        Result::errored('The value is invalid.')->unwrap();
    }

    #[Test]
    public function okWithThrowableIsAnError(): void
    {
        $result = Result::ok(new \LogicException());

        static::assertFalse($result->notEmpty());

        $this->expectException(\LogicException::class);
        $result->unwrap();
    }

    #[Test]
    public function okWithResultCopiesWrappedState(): void
    {
        static::assertSame('foo', Result::ok(Result::ok('foo'))->unwrap());
        static::assertFalse(Result::ok(Result::none())->notEmpty());

        $this->expectException(\Error::class);
        Result::ok(Result::errored('Inner error.'))->unwrap();
    }

    #[Test]
    public function promiseIsResolvedLazilyAndOnlyOnce(): void
    {
        $calls = 0;
        $result = Result::promise(
            static function () use (&$calls): string {
                $calls++;

                return 'resolved';
            }
        );

        static::assertSame(0, $calls);
        static::assertTrue($result->is('resolved'));
        static::assertTrue($result->notEmpty());
        static::assertSame('resolved', $result->unwrap());
        static::assertSame(1, $calls);
    }

    #[Test]
    public function wrappedPromiseIsStillResolvedLazily(): void
    {
        $calls = 0;
        $result = Result::ok(
            Result::promise(
                static function () use (&$calls): string {
                    $calls++;

                    return 'resolved';
                }
            )
        );

        static::assertSame(0, $calls);
        static::assertTrue($result->is('resolved'));
        static::assertSame('resolved', $result->unwrap());
        static::assertSame(1, $calls);
    }

    #[Test]
    public function wrappedPromiseResolvingToErrorIsAnError(): void
    {
        $result = Result::ok(Result::promise(static fn (): Result => Result::errored('Failure.')));

        static::assertFalse($result->notEmpty());

        $this->expectException(\Error::class);
        $result->unwrap();
    }

    #[Test]
    public function promiseResolvingToResultsIsFlattened(): void
    {
        $result = Result::promise(
            static fn (): Result => Result::promise(static fn (): Result => Result::ok('deep'))
        );

        static::assertSame('deep', $result->unwrap());
    }

    #[Test]
    public function promiseResolvingToErrorResultIsAnError(): void
    {
        $result = Result::promise(static fn (): Result => Result::errored('Inner failure.'));

        static::assertFalse($result->notEmpty());
        static::assertSame('fallback', $result->unwrapOrFallback('fallback'));

        $this->expectExceptionMessageMatches('/inner/i');
        $result->unwrap();
    }

    #[Test]
    public function promiseThatThrowsIsAnError(): void
    {
        $result = Result::promise(
            static function (): never {
                throw new \DomainException('Resolver failed.');
            }
        );

        static::assertSame('fallback', $result->unwrapOrFallback('fallback'));

        $this->expectException(\DomainException::class);
        $result->unwrap();
    }
}
