<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Reset;

use PHPUnit\Framework\TestCase;

/** HR-7 and LV-8: the page lists what a reset leaves behind. */
final class DocumentationTest extends TestCase
{
    public function testTheResetPageListsTheEffects(): void
    {
        $page = file_get_contents(dirname(__DIR__, 3) . '/doc/guide/reset.md');

        foreach (['setUp()', 'parent', 'stopped part way', 'disposable', 'same PHP process', 'HTTP', 'queue', 'Files',
            'Static properties', 'connections()', 'Auto-increment', 'commit implicitly', 'another process', 'clock', 'fatal error', 'After-commit', 'mt_srand', 'a slow hook costs more'] as $fact) {
            $this->assertStringContainsString($fact, $page, $fact);
        }
    }
}
