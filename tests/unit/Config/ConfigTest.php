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
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Config\Result;
use WeCodeMore\WpStarter\Config\Validator;
use WeCodeMore\WpStarter\Tests\TestCase;

#[CoversClass(Config::class)]
class ConfigTest extends TestCase
{
    #[Test]
    public function validationMapPointsToPublicValidatorMethods(): void
    {
        foreach (Config::VALIDATION_MAP as $key => $method) {
            $reflection = new \ReflectionMethod(Validator::class, $method);

            static::assertTrue($reflection->isPublic(), "{$key} validator must be public");
            static::assertSame(Result::class, (string) $reflection->getReturnType());
        }
    }

    #[Test]
    public function defaultsAreUsedForMissingKeys(): void
    {
        $config = $this->factoryConfig();

        static::assertTrue($config->get(Config::ENV_FILE)->is('.env'));
        static::assertTrue($config->get(Config::CACHE_ENV)->is(true));
        static::assertTrue($config->get(Config::SCRIPTS)->is([]));
        static::assertFalse($config->get(Config::COMMAND_STEPS)->notEmpty());
    }

    #[Test]
    public function rawValuesAreValidatedOnRead(): void
    {
        $config = $this->factoryConfig(
            [
                Config::CACHE_ENV => 'no',
                Config::WP_VERSION => '6.4',
                Config::ENV_DIR => 'config\\env',
            ]
        );

        static::assertTrue($config->get(Config::CACHE_ENV)->is(false));
        static::assertTrue($config->get(Config::WP_VERSION)->is('6.4.0'));
        static::assertTrue($config->get(Config::ENV_DIR)->is('config/env'));
    }

    #[Test]
    public function invalidValuesResultInErrors(): void
    {
        $config = $this->factoryConfig([Config::CACHE_ENV => 'maybe']);

        static::assertTrue($config->has(Config::CACHE_ENV));
        static::assertFalse($config->get(Config::CACHE_ENV)->notEmpty());

        $this->expectException(\Throwable::class);
        $config->get(Config::CACHE_ENV)->unwrap();
    }

    #[Test]
    public function valuesAreValidatedOnlyOnce(): void
    {
        $calls = 0;
        $config = $this->factoryConfig(['custom' => 'value']);
        $config->appendValidator(
            'custom',
            static function (mixed $value) use (&$calls): mixed {
                $calls++;

                return $value;
            }
        );

        $config->get('custom')->unwrap();
        $config->get('custom')->unwrap();

        static::assertSame(1, $calls);
    }

    #[Test]
    public function unknownKeysAreReturnedUnvalidated(): void
    {
        $object = new \stdClass();
        $config = $this->factoryConfig(['custom' => $object]);

        static::assertTrue($config->has('custom'));
        static::assertSame($object, $config->get('custom')->unwrap());
    }

    #[Test]
    public function missingKeysAreEmpty(): void
    {
        $config = $this->factoryConfig();

        static::assertFalse($config->has('not-there'));
        static::assertFalse($config->get('not-there')->notEmpty());
        static::assertNull($config->get('not-there')->unwrap());
    }

    #[Test]
    public function newKeysCanBeSet(): void
    {
        $config = $this->factoryConfig();
        $config->set('custom', 'value');

        static::assertTrue($config->get('custom')->is('value'));
    }

    #[Test]
    public function assignedValuesAreValidated(): void
    {
        $config = $this->factoryConfig();
        $config->set(Config::WP_VERSION, '6');

        static::assertTrue($config->get(Config::WP_VERSION)->is('6.0.0'));
    }

    #[Test]
    public function keysWithDefaultValueCanBeOverwrittenOnce(): void
    {
        $config = $this->factoryConfig();
        $config->set(Config::CACHE_ENV, false);

        static::assertTrue($config->get(Config::CACHE_ENV)->is(false));

        $this->expectException(\BadMethodCallException::class);
        $config->set(Config::CACHE_ENV, true);
    }

    #[Test]
    public function keysWithEmptyOrInvalidValueCanBeOverwritten(): void
    {
        $config = $this->factoryConfig([Config::WP_VERSION => 'not a version']);
        $config->set(Config::WP_VERSION, '6.1');
        $config->set(Config::COMMAND_STEPS, ['foo' => 'Foo\\Step']);

        static::assertTrue($config->get(Config::WP_VERSION)->is('6.1.0'));
        static::assertTrue($config->get(Config::COMMAND_STEPS)->is(['foo' => 'Foo\\Step']));
    }

    #[Test]
    public function keysWithNonDefaultValueCannotBeOverwritten(): void
    {
        $config = $this->factoryConfig([Config::CACHE_ENV => false]);

        $this->expectException(\BadMethodCallException::class);
        $config->set(Config::CACHE_ENV, true);
    }

    #[Test]
    public function customKeysAssignedAtRuntimeCannotBeOverwritten(): void
    {
        $config = $this->factoryConfig();
        $config->set('custom', 'one');

        $this->expectException(\BadMethodCallException::class);
        $config->set('custom', 'two');
    }

    #[Test]
    public function appendedValidatorTransformsValue(): void
    {
        $config = $this->factoryConfig(['custom' => 'value']);
        $config->appendValidator('custom', 'strtoupper');
        $config->appendValidator('later', 'strrev');
        $config->set('later', 'abc');

        static::assertTrue($config->get('custom')->is('VALUE'));
        static::assertTrue($config->get('later')->is('cba'));
    }

    #[Test]
    public function appendedValidatorCanReturnPromise(): void
    {
        $config = $this->factoryConfig(['custom' => 'value']);
        $config->appendValidator(
            'custom',
            static function (string $value): Result {
                return Result::promise(static fn (): string => "{$value}!");
            }
        );

        static::assertSame('value!', $config->get('custom')->unwrap());
    }

    #[Test]
    public function appendedValidatorThrowingMakesAnError(): void
    {
        $config = $this->factoryConfig(['custom' => 'value']);
        $config->appendValidator(
            'custom',
            static function (): never {
                throw new \DomainException('Invalid custom value.');
            }
        );

        static::assertFalse($config->get('custom')->notEmpty());

        $this->expectException(\DomainException::class);
        $config->get('custom')->unwrap();
    }

    #[Test]
    public function defaultValidatorsCannotBeReplaced(): void
    {
        $config = $this->factoryConfig();

        $this->expectException(\InvalidArgumentException::class);
        $config->appendValidator(Config::CACHE_ENV, 'boolval');
    }
}
