<?php

declare(strict_types=1);

namespace Lexlegis\Internal\Command;

use Lexlegis\Internal\LawScan;
use PHPUnit\Event\Code\Test;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Test as TestEvent;
use PHPUnit\Event\TestRunner;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * @internal The PHPUnit extension that the command adds. It records events as they happen.
 * shortcut: the events differ between PHPUnit releases. Test each supported PHPUnit version.
 */
final class Recorder implements Extension
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $suites = [];
        foreach ($configuration->testSuite() as $suite) {
            $suites[] = $suite->name();

            if ($suite->name() !== 'laws') {
                continue;
            }
            // The scan reads laws/ only, so a group exclude elsewhere would drop a law without a cause.
            foreach ([...$suite->directories(), ...$suite->files()] as $entry) {
                if (! self::isUnderLaws($entry->path())) {
                    Channel::event(['e' => 'error', 'message' => "the laws suite reads outside the laws/ directory at the Composer root: {$entry->path()}"]);
                }
            }
        }
        Channel::event(['e' => 'suites', 'names' => $suites]);

        $facade->registerSubscribers(
            new class implements TestRunner\WarningTriggeredSubscriber {
                public function notify(TestRunner\WarningTriggered $event): void
                {
                    Channel::event(['e' => 'warning', 'message' => $event->message()]);
                }
            },
            new class implements TestRunner\ExecutionStartedSubscriber {
                public function notify(TestRunner\ExecutionStarted $event): void
                {
                    $tests = [];
                    foreach ($event->testSuite()->tests() as $test) {
                        $tests[$test->id()] = $test instanceof TestMethod ? $test->className() : $test->id();
                    }
                    Channel::event(['e' => 'started', 'tests' => $tests]);

                    // Here, after PHPUnit loaded the suite. PHPUnit would turn an error into a warning.
                    try {
                        Channel::event(['e' => 'scanned', 'classes' => LawScan::classes(LawScan::directory())]);
                        // Here too, because a file without a law gives PHPUnit no test that could report it.
                        foreach (LawScan::problems(LawScan::directory()) as $problem) {
                            Channel::event(['e' => 'error', 'message' => $problem]);
                        }
                    } catch (\Throwable $e) {
                        Channel::event(['e' => 'error', 'message' => "cannot load laws/: {$e->getMessage()} in {$e->getFile()}:{$e->getLine()}"]);
                    }
                }
            },
            new class implements TestRunner\ExecutionFinishedSubscriber {
                public function notify(TestRunner\ExecutionFinished $event): void
                {
                    Channel::event(['e' => 'finished']);
                }
            },
            new class implements TestEvent\PreparationStartedSubscriber {
                public function notify(TestEvent\PreparationStarted $event): void
                {
                    Channel::event(['e' => 'preparing', 'test' => $event->test()->id()]);
                }
            },
            new class implements TestEvent\PassedSubscriber {
                public function notify(TestEvent\Passed $event): void
                {
                    Recorder::outcome($event->test(), 'passed');
                }
            },
            new class implements TestEvent\FailedSubscriber {
                public function notify(TestEvent\Failed $event): void
                {
                    Recorder::outcome($event->test(), 'failed', $event->throwable()->message());
                }
            },
            new class implements TestEvent\ErroredSubscriber {
                public function notify(TestEvent\Errored $event): void
                {
                    Recorder::outcome($event->test(), 'errored', $event->throwable()->message());
                }
            },
            new class implements TestEvent\SkippedSubscriber {
                public function notify(TestEvent\Skipped $event): void
                {
                    Recorder::outcome($event->test(), 'skipped', $event->message());
                }
            },
            new class implements TestEvent\MarkedIncompleteSubscriber {
                public function notify(TestEvent\MarkedIncomplete $event): void
                {
                    Recorder::outcome($event->test(), 'incomplete', $event->throwable()->message());
                }
            },
            new class implements TestEvent\BeforeFirstTestMethodErroredSubscriber {
                public function notify(TestEvent\BeforeFirstTestMethodErrored $event): void
                {
                    Channel::event(['e' => 'error', 'message' => "{$event->testClassName()}: {$event->throwable()->message()}"]);
                }
            },
            new class implements TestEvent\AfterLastTestMethodErroredSubscriber {
                public function notify(TestEvent\AfterLastTestMethodErrored $event): void
                {
                    Channel::event(['e' => 'error', 'message' => "{$event->testClassName()}: {$event->throwable()->message()}"]);
                }
            },
            new class implements TestEvent\BeforeFirstTestMethodFailedSubscriber {
                public function notify(TestEvent\BeforeFirstTestMethodFailed $event): void
                {
                    Channel::event(['e' => 'error', 'message' => "{$event->testClassName()}: {$event->throwable()->message()}"]);
                }
            },
            new class implements TestEvent\AfterLastTestMethodFailedSubscriber {
                public function notify(TestEvent\AfterLastTestMethodFailed $event): void
                {
                    Channel::event(['e' => 'error', 'message' => "{$event->testClassName()}: {$event->throwable()->message()}"]);
                }
            },
        );
    }

    private static function isUnderLaws(string $path): bool
    {
        $laws = LawScan::directory();
        $real = realpath($path);

        // A wildcard path has no real path. Then only a plain prefix counts.
        if ($real === false) {
            $real = $path;
            $laws = str_contains($path, '..') ? false : (realpath($laws) ?: false);
        } else {
            $laws = realpath($laws);
        }

        return $laws !== false && str_starts_with("$real/", "$laws/");
    }

    public static function outcome(Test $test, string $outcome, string $message = ''): void
    {
        Channel::event(['e' => 'outcome', 'test' => $test->id(), 'outcome' => $outcome, 'message' => $message]);
    }
}
