<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Internal\Command\Channel;
use Lexlegis\Internal\Command\Recorder;
use PHPUnit\Framework\TestCase;

/** What the recorder sends to the command, without a PHPUnit run. */
final class RecorderTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/lexlegis-recorder-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        putenv(Channel::VARIABLE . '=' . $this->dir);
    }

    protected function tearDown(): void
    {
        putenv(Channel::VARIABLE);
        foreach (array_diff(scandir($this->dir), ['.', '..']) as $name) {
            unlink("{$this->dir}/$name");
        }
        rmdir($this->dir);
    }

    public function testEachProblemIsSentAsAnErrorEvent(): void
    {
        Recorder::reportProblems(['one', 'two']);

        [$events] = Channel::read($this->dir);

        $this->assertSame(
            [['e' => 'error', 'message' => 'one'], ['e' => 'error', 'message' => 'two']],
            $events,
        );
    }

    public function testTestClassesMapsAnIdToItsClassOrItself(): void
    {
        $plain = new class () {
            public function id(): string
            {
                return 'plain-id';
            }
        };

        $this->assertSame(['plain-id' => 'plain-id'], Recorder::testClasses([$plain]));
    }
}
