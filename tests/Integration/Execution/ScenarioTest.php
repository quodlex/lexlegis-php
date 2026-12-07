<?php

declare(strict_types=1);

namespace Lexlegis\Tests\Integration\Execution;

use Lexlegis\Tests\Integration\LawProcess;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** LA-1 to LA-6 and SE-1 to SE-6, one fixture scenario per rule. */
final class ScenarioTest extends TestCase
{
    public static function passing(): array
    {
        return array_map(static fn (string $s) => [$s], array_combine(
            $names = ['limits', 'defaults', 'orders', 'rejection', 'availability', 'inputs', 'once', 'met-mock', 'stub-mock', 'from-setup'],
            $names,
        ));
    }

    #[DataProvider('passing')]
    public function testTheLawPasses(string $scenario): void
    {
        [$code, $output] = LawProcess::run('ScenarioLaw', ['SCENARIO' => $scenario, 'LEXLEGIS_SEED' => '1']);

        $this->assertSame(0, $code, $output);
    }

    public function testTheSearchStopsAtTheFirstFailure(): void
    {
        [, $output] = LawProcess::run('ScenarioLaw', ['SCENARIO' => 'stops', 'LEXLEGIS_SEED' => '1']);

        // The failing run, then the one repeat before shrinking.
        $this->assertSame(2, substr_count($output, 'CALL;'), $output);
    }

    public function testAFailedLawDoesNotKeepALaterLawFromRunning(): void
    {
        [$code, $output] = LawProcess::run('two/', ['LEXLEGIS_SEED' => '7']);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('Law a_two failed', $output);
        $this->assertStringContainsString('Law b_two failed', $output);
    }

    public function testTheGuideStatesTheLimitsOfTheSearch(): void
    {
        $page = file_get_contents(dirname(__DIR__, 3) . '/doc/guide/laws.md');

        foreach (['must not change state', 'cheap', 'can be selected', 'equally often', 'low limit', 'vacuous', 'runs()', 'maxActions()', 'when('] as $fact) {
            $this->assertStringContainsString($fact, $page, $fact);
        }
    }

    public static function failing(): array
    {
        return [
            'empty actions' => ['empty', 'returned no action'],
            'duplicate' => ['duplicate', 'Two actions have the name a'],
            'parameter count' => ['parameters', 'does not accept 1 arguments'],
            'not a generator' => ['not-generator', 'must map an input name'],
            'reversed range' => ['reversed-range', 'greater than the maximum'],
            'bad limit' => ['bad-limit', 'runs() must return 1 or more'],
            'bad rejection' => ['bad-rejection', 'NoSuchClass is not a Throwable type'],
            'setup throws' => ['given-throws', '(reason: error): RuntimeException: setup broke'],
            'check after setup' => ['check-after-setup', '(reason: check): broken from the start'],
            'action error' => ['action-error', '(reason: error): TypeError: broken call'],
            'assertion in action' => ['assertion-in-action', '(reason: error): PHPUnit\\Framework\\AssertionFailedError: inside action'],
            'when not bool' => ['when-not-bool', 'must return bool'],
            'expected error log' => ['expect-error-log', 'do not work in a law'],
            'expected deprecation' => ['expect-deprecation', 'do not work in a law'],
            'rejection not a string' => ['rejection-not-string', 'int is not a Throwable type'],
            'when twice' => ['when-twice', 'when() was called twice'],
            'newline in input' => ['newline', 'a(x: "one\ntwo")'],
            'unmet mock' => ['unmet-mock', '(reason: check): Expectation failed'],
            'mockery mismatch is no rejection' => ['mockery-mismatch', '(reason: error)'],
            'unmet mockery' => ['unmet-mockery', '(reason: check)'],
            'exhausted stub is no rejection' => ['stub-exhausted', '(reason: error)'],
            'objects inside an array' => ['object-array', 'a(x: ["object(stdClass)"])'],
            'always rejected' => ['always-rejected', '(reason: vacuous): no call was accepted: a was always rejected, for example by RuntimeException'],
            'never selected' => ['never-selected', 'was never selected'],
            'nothing available' => ['nothing-available', 'a was never available'],
            'each vacuous action' => ['mixed-vacuous', 'refused was always rejected, for example by RuntimeException; hidden was never available; empty was never available'],
            'empty and false never call' => ['unavailable-values', 'never was never available; nothing was never available'],
            'failure beats vacuous' => ['failure-beats-vacuous', '(reason: error): LogicException: boom'],
            'when throws' => ['when-throws', '(reason: error): LogicException: condition broke'],
            'names change' => ['names-change', 'other action names'],
            'int range changes' => ['range-change', 'other inputs'],
            'choice list length changes' => ['choice-change', 'other inputs'],
            'configuration error is no rejection' => ['config-in-action', 'greater than the maximum'],
            'unmet spy in check' => ['spy-check', '(reason: check)'],
            'mock expectation outside check' => ['mock-only-check', '(reason: vacuous): check() made no assertion'],
            'mockery expectation outside check' => ['met-mockery', '(reason: vacuous): check() made no assertion'],
            'expected exception' => ['expect-exception', 'do not work in a law'],
            'expected exception that is thrown' => ['expect-then-throw', 'do not work in a law'],
            'expect in afterRun()' => ['expect-after-run', 'do not work in a law'],
            'expected output' => ['expect-output', 'do not work in a law'],
            'check throws' => ['check-throws', '(reason: error): RuntimeException: check broke'],
            'choice not an array' => ['choice-not-array', 'must return an array'],
            'choice throws' => ['choice-throws', '(reason: error): LogicException: list broke'],
            'error without a message' => ['silent-error', '(reason: error): LogicException'],
            'resource input' => ['resource-input', 'a(x: "resource(stream)")'],
            'hook failure keeps what the run threw' => ['config-and-hook', 'The run had also thrown Lexlegis\\Internal\\ConfigurationError: Gen::int(2, 1)'],
            'fixed empty choice' => ['empty-choice', 'the list is empty'],
        ];
    }

    #[DataProvider('failing')]
    public function testTheLawFailsWithTheCause(string $scenario, string $message): void
    {
        [$code, $output] = LawProcess::run('ScenarioLaw', ['SCENARIO' => $scenario, 'LEXLEGIS_SEED' => '1']);

        $this->assertNotSame(0, $code, $output);
        $this->assertStringContainsString($message, $output);
    }
}
