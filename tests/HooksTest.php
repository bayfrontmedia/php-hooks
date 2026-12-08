<?php

namespace Bayfront\Hooks\Tests;

use Bayfront\Hooks\Hooks;
use PHPUnit\Framework\TestCase;
use RuntimeException;

function hooks_test_b(): void
{
    HooksTestStatic::$calls[] = ['b'];
}

function hooks_test_a(): void
{
    HooksTestStatic::$calls[] = ['a'];
}

function hooks_test_upper(string $value): string
{
    return strtoupper($value);
}

class HooksTestStatic
{

    /** @var list<array<mixed>> */
    public static array $calls = [];

    public static function record(mixed ...$args): void
    {
        self::$calls[] = $args;
    }

    public static function exclaim(string $value): string
    {
        return $value . '!';
    }

}

class HooksTestInstance
{

    /** @var list<array<mixed>> */
    public array $calls = [];

    public function record(mixed ...$args): void
    {
        $this->calls[] = $args;
    }

    public function exclaim(string $value): string
    {
        return $value . '!';
    }

}

class HooksTest extends TestCase
{

    private ?Hooks $hooks;

    protected function setUp(): void
    {
        HooksTestStatic::$calls = [];
        $this->hooks = new Hooks();
    }

    /**
     * Hooks are stored statically, so remove all of them between tests.
     */
    protected function tearDown(): void
    {

        $hooks = new Hooks();

        foreach (array_keys($hooks->getEvents()) as $name) {
            $hooks->removeEvents((string)$name);
        }

        foreach (array_keys($hooks->getFilters()) as $name) {
            $hooks->removeFilters((string)$name);
        }

        $this->hooks = null;

    }

    private function hooks(): Hooks
    {

        if ($this->hooks === null) {
            $this->fail('Hooks instance does not exist');
        }

        return $this->hooks;

    }

    public function testConstants(): void
    {
        $this->assertSame('always', Hooks::EVENT_ALWAYS);
        $this->assertSame('destruct', Hooks::EVENT_DESTRUCT);
    }

    // -------------------- Events --------------------

    public function testEventReceivesSpreadArguments(): void
    {

        $received = null;

        $this->hooks()->addEvent('test', function (...$args) use (&$received) {
            $received = $args;
        });

        $this->hooks()->doEvent('test', 'a', 'b');

        $this->assertSame(['a', 'b'], $received);

    }

    public function testEventPriorityOrder(): void
    {

        $order = [];

        $this->hooks()->addEvent('test', function () use (&$order) {
            $order[] = 20;
        }, 20);

        $this->hooks()->addEvent('test', function () use (&$order) {
            $order[] = 5;
        }, 5);

        $this->hooks()->addEvent('test', function () use (&$order) {
            $order[] = 10;
        });

        $this->hooks()->doEvent('test');

        $this->assertSame([5, 10, 20], $order);

    }

    public function testEventEqualPriorityRunsInOrderAdded(): void
    {

        $this->hooks()->addEvent('test', 'Bayfront\Hooks\Tests\hooks_test_b');
        $this->hooks()->addEvent('test', 'Bayfront\Hooks\Tests\hooks_test_a');

        $this->hooks()->doEvent('test');

        $this->assertSame([['b'], ['a']], HooksTestStatic::$calls);

    }

    public function testEventOrderUpdatesAfterHooksChange(): void
    {

        $this->hooks()->addEvent('test', 'Bayfront\Hooks\Tests\hooks_test_a', 20);
        $this->hooks()->doEvent('test');

        // Added after the event was executed, with a lower priority
        $this->hooks()->addEvent('test', 'Bayfront\Hooks\Tests\hooks_test_b', 5);
        $this->hooks()->doEvent('test');

        $this->hooks()->removeEvent('test', 'Bayfront\Hooks\Tests\hooks_test_a');
        $this->hooks()->doEvent('test');

        $this->hooks()->removeEvents('test');
        $this->hooks()->doEvent('test');

        $this->assertSame([['a'], ['b'], ['a'], ['b']], HooksTestStatic::$calls);

    }

    public function testEventWithoutHooksDoesNothing(): void
    {
        $this->hooks()->doEvent('missing');
        $this->assertFalse($this->hooks()->hasEvent('missing'));
    }

    public function testAlwaysEventRunsBeforeNamedEventAndReceivesArgumentsArray(): void
    {

        $order = [];

        $this->hooks()->addEvent('test', function () use (&$order) {
            $order[] = 'test';
        });

        $this->hooks()->addEvent(Hooks::EVENT_ALWAYS, function ($args) use (&$order) {
            $order[] = $args;
        });

        $this->hooks()->doEvent('test', 'a', 'b');

        $this->assertSame([['a', 'b'], 'test'], $order);

    }

    public function testAlwaysEventRunsOnceWhenExecutedDirectly(): void
    {

        $count = 0;

        $this->hooks()->addEvent(Hooks::EVENT_ALWAYS, function () use (&$count) {
            $count++;
        });

        $this->hooks()->doEvent(Hooks::EVENT_ALWAYS);

        $this->assertSame(1, $count);

    }

    public function testHooksAreSharedBetweenInstances(): void
    {

        $this->hooks()->addEvent('test', 'Bayfront\Hooks\Tests\hooks_test_a');

        $other = new Hooks();

        $this->assertTrue($other->hasEvent('test'));

    }

    public function testReAddingSameCallableReplacesHook(): void
    {

        $this->hooks()->addEvent('test', 'Bayfront\Hooks\Tests\hooks_test_a');
        $this->hooks()->addEvent('test', 'Bayfront\Hooks\Tests\hooks_test_a', 20);

        $events = $this->hooks()->getEvents('test');

        $this->assertCount(1, $events);
        $this->assertSame([[
            'function' => 'Bayfront\Hooks\Tests\hooks_test_a',
            'priority' => 20
        ]], $events);

    }

    public function testGetEvents(): void
    {

        $this->hooks()->addEvent('one', 'Bayfront\Hooks\Tests\hooks_test_a');
        $this->hooks()->addEvent('two', 'Bayfront\Hooks\Tests\hooks_test_a');
        $this->hooks()->addEvent('two', 'Bayfront\Hooks\Tests\hooks_test_b');

        $all = $this->hooks()->getEvents();

        $this->assertSame(['one', 'two'], array_keys($all));
        $this->assertCount(2, $this->hooks()->getEvents('two'));
        $this->assertSame([], $this->hooks()->getEvents('missing'));

    }

    public function testRemoveEventByFunctionName(): void
    {

        $this->hooks()->addEvent('test', 'Bayfront\Hooks\Tests\hooks_test_a');

        $this->assertTrue($this->hooks()->removeEvent('test', 'Bayfront\Hooks\Tests\hooks_test_a'));
        $this->assertFalse($this->hooks()->removeEvent('test', 'Bayfront\Hooks\Tests\hooks_test_a'));

    }

    public function testRemoveEventIgnoresLeadingBackslash(): void
    {

        $this->hooks()->addEvent('test', '\Bayfront\Hooks\Tests\hooks_test_a');

        $this->assertTrue($this->hooks()->removeEvent('test', 'Bayfront\Hooks\Tests\hooks_test_a'));

    }

    public function testRemoveEventByClosureInstance(): void
    {

        $closure = function () {
        };

        $this->hooks()->addEvent('test', $closure);

        $this->assertFalse($this->hooks()->removeEvent('test', function () {
        }));

        $this->assertTrue($this->hooks()->removeEvent('test', $closure));

    }

    public function testRemoveEventByObjectMethod(): void
    {

        $instance = new HooksTestInstance();

        $this->hooks()->addEvent('test', [$instance, 'record']);

        $this->assertFalse($this->hooks()->removeEvent('test', [new HooksTestInstance(), 'record']));
        $this->assertTrue($this->hooks()->removeEvent('test', [$instance, 'record']));

    }

    public function testStaticMethodCallables(): void
    {

        $this->hooks()->addEvent('test', [HooksTestStatic::class, 'record']);

        $this->hooks()->doEvent('test', 'a');

        $this->assertSame([['a']], HooksTestStatic::$calls);

        // Array and string forms of the same static method are the same hook

        $this->hooks()->addEvent('test', HooksTestStatic::class . '::record');
        $this->assertCount(1, $this->hooks()->getEvents('test'));

        $this->assertTrue($this->hooks()->removeEvent('test', HooksTestStatic::class . '::record'));
        $this->assertFalse($this->hooks()->removeEvent('test', [HooksTestStatic::class, 'record']));

    }

    public function testHasEventIsFalseAfterLastHookRemoved(): void
    {

        $this->hooks()->addEvent('test', 'Bayfront\Hooks\Tests\hooks_test_a');
        $this->assertTrue($this->hooks()->hasEvent('test'));

        $this->hooks()->removeEvent('test', 'Bayfront\Hooks\Tests\hooks_test_a');
        $this->assertFalse($this->hooks()->hasEvent('test'));

    }

    public function testRemoveEvents(): void
    {

        $this->hooks()->addEvent('test', 'Bayfront\Hooks\Tests\hooks_test_a');
        $this->hooks()->addEvent('test', 'Bayfront\Hooks\Tests\hooks_test_b');

        $this->assertTrue($this->hooks()->removeEvents('test'));
        $this->assertFalse($this->hooks()->hasEvent('test'));
        $this->assertFalse($this->hooks()->removeEvents('test'));

    }

    public function testEventHookExceptionIsPassedToCaller(): void
    {

        $this->hooks()->addEvent('test', function () {
            throw new RuntimeException('Hook failed');
        });

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Hook failed');

        $this->hooks()->doEvent('test');

    }

    // -------------------- Destruct --------------------

    public function testDestructEventRunsWhenLastInstanceIsDestroyed(): void
    {

        $count = 0;

        $this->hooks()->addEvent(Hooks::EVENT_DESTRUCT, function () use (&$count) {
            $count++;
        });

        $other = new Hooks();
        $clone = clone $other;

        unset($other, $clone);

        $this->assertSame(0, $count);

        $this->hooks = null;

        $this->assertSame(1, $count);

    }

    // -------------------- Filters --------------------

    public function testFilterPriorityOrder(): void
    {

        $this->hooks()->addFilter('test', function (string $value): string {
            return $value . '-20';
        }, 20);

        $this->hooks()->addFilter('test', function (string $value): string {
            return $value . '-5';
        }, 5);

        $this->hooks()->addFilter('test', function (string $value): string {
            return $value . '-10';
        });

        $this->assertSame('x-5-10-20', $this->hooks()->doFilter('test', 'x'));

    }

    public function testFilterEqualPriorityRunsInOrderAdded(): void
    {

        $this->hooks()->addFilter('test', [HooksTestStatic::class, 'exclaim']);
        $this->hooks()->addFilter('test', 'Bayfront\Hooks\Tests\hooks_test_upper');

        $this->assertSame('ABC!', $this->hooks()->doFilter('test', 'abc'));

    }

    public function testFilterOrderUpdatesAfterHooksChange(): void
    {

        $this->hooks()->addFilter('test', [HooksTestStatic::class, 'exclaim'], 20);
        $this->assertSame('abc!', $this->hooks()->doFilter('test', 'abc'));

        // Added after the filter was executed, with a lower priority
        $this->hooks()->addFilter('test', function (string $value): string {
            return $value . '?';
        }, 5);
        $this->assertSame('abc?!', $this->hooks()->doFilter('test', 'abc'));

        // Re-added with a new priority
        $this->hooks()->addFilter('test', [HooksTestStatic::class, 'exclaim'], 1);
        $this->assertSame('abc!?', $this->hooks()->doFilter('test', 'abc'));

        $this->hooks()->removeFilter('test', [HooksTestStatic::class, 'exclaim']);
        $this->assertSame('abc?', $this->hooks()->doFilter('test', 'abc'));

        $this->hooks()->removeFilters('test');
        $this->assertSame('abc', $this->hooks()->doFilter('test', 'abc'));

    }

    public function testFilterWithoutHooksReturnsValue(): void
    {
        $this->assertSame('abc', $this->hooks()->doFilter('missing', 'abc'));
    }

    public function testGetFilters(): void
    {

        $this->hooks()->addFilter('one', 'Bayfront\Hooks\Tests\hooks_test_upper');
        $this->hooks()->addFilter('two', 'Bayfront\Hooks\Tests\hooks_test_upper');

        $this->assertSame(['one', 'two'], array_keys($this->hooks()->getFilters()));
        $this->assertSame([[
            'function' => 'Bayfront\Hooks\Tests\hooks_test_upper',
            'priority' => 10
        ]], $this->hooks()->getFilters('one'));
        $this->assertSame([], $this->hooks()->getFilters('missing'));

    }

    public function testRemoveFilter(): void
    {

        $instance = new HooksTestInstance();

        $this->hooks()->addFilter('test', [$instance, 'exclaim']);
        $this->hooks()->addFilter('test', [HooksTestStatic::class, 'exclaim']);

        $this->assertTrue($this->hooks()->removeFilter('test', [$instance, 'exclaim']));
        $this->assertTrue($this->hooks()->removeFilter('test', HooksTestStatic::class . '::exclaim'));
        $this->assertFalse($this->hooks()->removeFilter('test', [HooksTestStatic::class, 'exclaim']));

    }

    public function testHasFilterIsFalseAfterLastHookRemoved(): void
    {

        $this->hooks()->addFilter('test', 'Bayfront\Hooks\Tests\hooks_test_upper');
        $this->assertTrue($this->hooks()->hasFilter('test'));

        $this->hooks()->removeFilter('test', 'Bayfront\Hooks\Tests\hooks_test_upper');
        $this->assertFalse($this->hooks()->hasFilter('test'));

    }

    public function testRemoveFilters(): void
    {

        $this->hooks()->addFilter('test', 'Bayfront\Hooks\Tests\hooks_test_upper');

        $this->assertTrue($this->hooks()->removeFilters('test'));
        $this->assertFalse($this->hooks()->hasFilter('test'));
        $this->assertFalse($this->hooks()->removeFilters('test'));

    }

    public function testFilterHookExceptionIsPassedToCaller(): void
    {

        $this->hooks()->addFilter('test', function () {
            throw new RuntimeException('Filter failed');
        });

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Filter failed');

        $this->hooks()->doFilter('test', 'abc');

    }

}
