<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Util;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Util\Salter;

#[CoversClass(Salter::class)]
class SalterTest extends TestCase
{
    #[Test]
    public function generatesAllKeysWith64AllowedChars(): void
    {
        $keys = (new Salter())->keys();
        $allowed = '~^[' . preg_quote(Salter::CHARS_1 . Salter::CHARS_2, '~') . ']{64}$~';

        static::assertSame(Salter::KEYS, array_keys($keys));
        foreach ($keys as $value) {
            static::assertMatchesRegularExpression($allowed, $value);
        }
    }

    #[Test]
    public function keysAreDistinct(): void
    {
        $keys = (new Salter())->keys();

        static::assertCount(count(Salter::KEYS), array_unique($keys));
    }

    #[Test]
    public function sameInstanceReturnsSameKeys(): void
    {
        $salter = new Salter();

        static::assertSame($salter->keys(), $salter->keys());
    }

    #[Test]
    public function differentInstancesReturnDifferentKeys(): void
    {
        static::assertNotSame((new Salter())->keys(), (new Salter())->keys());
    }
}
