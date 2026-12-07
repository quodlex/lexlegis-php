<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Closure;
use Lexlegis\Action;
use Lexlegis\Gen;
use Lexlegis\Internal\ConfigurationError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeclarationTest extends TestCase
{
    public function testGeneratorsKeepWhatTheyDeclare(): void
    {
        $int = Gen::int(3, 3);
        $closure = static fn () => [];

        $this->assertSame(['int', 3, 3], [$int->type, $int->min, $int->max]);
        $this->assertSame('bool', Gen::bool()->type);
        $this->assertSame('string', Gen::string()->type);
        $this->assertSame([1, 2], Gen::choice(['a' => 1, 'b' => 2])->values);
        $this->assertSame($closure, Gen::choice($closure)->values);
    }

    public static function invalid(): array
    {
        return [
            'reversed range' => [static fn () => Gen::int(2, 1), 'greater than the maximum'],
            'empty list' => [static fn () => Gen::choice([]), 'the list is empty'],
            'two conditions' => [static fn () => (new Action('a', [], static fn () => null))->when(static fn () => true)->when(static fn () => true), 'called twice'],
        ];
    }

    #[DataProvider('invalid')]
    public function testAnInvalidDeclarationIsAConfigurationError(Closure $declare, string $message): void
    {
        $this->expectException(ConfigurationError::class);
        $this->expectExceptionMessage($message);

        $declare();
    }

    public function testWhenReturnsACopy(): void
    {
        $action = new Action('a', [], static fn () => null);
        $conditional = $action->when($condition = static fn () => true);

        $this->assertNull($action->condition);
        $this->assertSame([$condition, 'a', $action->call], [$conditional->condition, $conditional->name, $conditional->call]);
    }
}
