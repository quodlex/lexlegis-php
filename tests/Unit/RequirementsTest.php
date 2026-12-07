<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** The installed vendor/ holds one release, so only composer.json can show what is allowed. */
final class RequirementsTest extends TestCase
{
    public function testPhpunitStartsAtTheFirstReleaseThatHasTheMockMethodTheLawCalls(): void
    {
        $this->assertSame('^12.5.11', $this->required()['phpunit/phpunit']);
    }

    public function testComposerRuntimeApiIsDeclaredForInstalledVersions(): void
    {
        $this->assertArrayHasKey('composer-runtime-api', $this->required());
    }

    /** @return array<string, string> */
    private function required(): array
    {
        return json_decode(file_get_contents(__DIR__ . '/../../composer.json'), true, flags: JSON_THROW_ON_ERROR)['require'];
    }
}
