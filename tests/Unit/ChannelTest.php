<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Unit;

use Lexlegis\Internal\Command\Channel;
use Lexlegis\Internal\Failure;
use PHPUnit\Framework\TestCase;

final class ChannelTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/lexlegis-channel-' . bin2hex(random_bytes(8));
        mkdir($this->dir);
        putenv(Channel::VARIABLE . '=' . $this->dir);
    }

    protected function tearDown(): void
    {
        putenv(Channel::VARIABLE);
        array_map('unlink', glob($this->dir . '/*'));
        rmdir($this->dir);
    }

    public function testWithoutTheVariableNothingIsWrittenOrRead(): void
    {
        putenv(Channel::VARIABLE);

        Channel::result('WalletLaw', 1, 2, null);
        Channel::stop('x');
        Channel::event(['e' => 'finished']);

        $this->assertSame([], glob($this->dir . '/*'));
        $this->assertNull(Channel::stopped());
    }

    public function testTheFirstStopCauseIsKept(): void
    {
        $this->assertNull(Channel::stopped());

        Channel::stop('first');
        Channel::stop('second');

        $this->assertSame('first', Channel::stopped());
    }

    public function testResultsAndEventsAreReadBack(): void
    {
        Channel::result('A\\OneLaw', 5, 3, null);
        Channel::result('A\\TwoLaw', 6, 4, new Failure('check', 'bad', [], [], null, 'f.php:1'));
        Channel::event(['e' => 'started', 'tests' => []]);
        Channel::event(['e' => 'finished']);

        [$events, $results] = Channel::read($this->dir);

        $this->assertSame([['e' => 'started', 'tests' => []], ['e' => 'finished']], $events);
        $this->assertSame(['status' => 'passed', 'seed' => 5, 'runs' => 3], array_intersect_key($results['A\\OneLaw'], ['status' => 1, 'seed' => 1, 'runs' => 1]));
        $this->assertSame(['failed', 'check', 'bad', 'f.php:1'], [$results['A\\TwoLaw']['status'], $results['A\\TwoLaw']['reason'], $results['A\\TwoLaw']['message'], $results['A\\TwoLaw']['at']]);
    }

    public function testAnIncompleteFailedResultIsIgnored(): void
    {
        file_put_contents($this->dir . '/result-x', json_encode(['class' => 'XLaw', 'status' => 'failed', 'seed' => 1, 'runs' => 1]));

        $this->assertSame([[], []], Channel::read($this->dir));
    }
}
