<?php

declare(strict_types=1);

namespace Lexlegis\Internal;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\TestCase;

/** @internal Checks of a law object that read the state of PHPUnit and Mockery. */
final class Guards
{
    /**
     * Assertions made, and mock expectations that are judged at the end of the run.
     * shortcut: reads a private PHPUnit property. Check it for each supported PHPUnit version.
     */
    public static function verifications(TestCase $law): int
    {
        $count = Assert::getCount() + $law->numberOfAssertionsPerformed();

        foreach ((new \ReflectionProperty(TestCase::class, 'mockObjects'))->getValue($law) as $mock) { // NOSONAR(S3011): PHPUnit keeps its mock list private and offers no reader for a run object
            $count += (int) $mock['mockObject']->__phpunit_hasInvocationCountRule();
        }

        return class_exists(\Mockery::class) ? $count + \Mockery::getContainer()->mockery_getExpectationCount() : $count;
    }

    /** PHPUnit judges these only on the test it runs, so on a run object they would pass without a check. */
    public static function refuseExpectMethods(TestCase $law): void
    {
        foreach (['expectedException', 'expectedExceptionMessage', 'expectedExceptionMessageRegExp', 'expectedExceptionCode', 'outputExpectedString', 'outputExpectedRegex',
            'expectErrorLog', 'expectedUserDeprecationMessage', 'expectedUserDeprecationMessageRegularExpression'] as $property) {
            if (! in_array((new \ReflectionProperty(TestCase::class, $property))->getValue($law), [null, false, []], true)) { // NOSONAR(S3011): PHPUnit keeps these expectation fields private and offers no reader
                throw new ConfigurationError($law::class . ': PHPUnit expect*() methods for exceptions, output, error log and deprecations do not work in a law. Assert in check(), or use rejections().');
            }
        }
    }

    /**
     * @param array<mixed> $rejections
     * @param class-string $law
     * @return list<class-string<\Throwable>>
     */
    public static function rejections(array $rejections, string $law): array
    {
        foreach ($rejections as $class) {
            if (! is_string($class) || ! (class_exists($class) || interface_exists($class)) || ! is_a($class, \Throwable::class, true)) {
                $name = is_string($class) ? $class : get_debug_type($class);
                throw new ConfigurationError($law . "::rejections(): {$name} is not a Throwable type. Return class or interface names of Throwable types.");
            }
        }

        return $rejections;
    }
}
