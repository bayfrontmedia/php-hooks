<?php

namespace Bayfront\Hooks\Tests;

use Bayfront\Hooks\HookRecursionException;
use Bayfront\Hooks\Hooks;
use Bayfront\Hooks\HooksInterface;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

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

class HooksTest extends TestCase
{

    protected function setUp(): void
    {
        HooksTestStatic::$calls = [];
    }

    public function testImplementsInterface(): void
    {
        $this->assertInstanceOf(HooksInterface::class, new Hooks());
    }

    public function testInvalidMaxDepth(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Hooks(0);
    }

    // -------------------- Events --------------------

    public function testEventReceivesSpreadArguments(): void
    {

        $hooks = new Hooks();
        $received = null;

        $hooks->addEvent('test', function (...$args) use (&$received) {
            $received = $args;
        });

        $hooks->doEvent('test', 'a', 'b');

        $this->assertSame(['a', 'b'], $received);

    }

    public function testEventPriorityAndInsertionOrder(): void
    {

        $hooks = new Hooks();
        $order = [];

        $hooks->addEvent('test', function () use (&$order) {
            $order[] = 'second-10';
        });
        $hooks->addEvent('test', function () use (&$order) {
            $order[] = 'first-5';
        }, 5);
        $hooks->addEvent('test', function () use (&$order) {
            $order[] = 'third-10';
        });
        $hooks->addEvent('test', function () use (&$order) {
            $order[] = 'last-20';
        }, 20);

        $hooks->doEvent('test');

        $this->assertSame(['first-5', 'second-10', 'third-10', 'last-20'], $order);

    }

    public function testManyEqualPrioritiesKeepInsertionOrder(): void
    {

        $hooks = new Hooks();
        $order = [];

        for ($i = 0; $i < 50; $i++) {
            $hooks->addEvent('test', function () use (&$order, $i) {
                $order[] = $i;
            });
        }

        $hooks->doEvent('test');

        $this->assertSame(range(0, 49), $order);

    }

    public function testHooksAddedAfterExecutionAreSorted(): void
    {

        $hooks = new Hooks();
        $order = [];

        $hooks->addEvent('test', function () use (&$order) {
            $order[] = 'b';
        });
        $hooks->doEvent('test');

        $order = [];
        $hooks->addEvent('test', function () use (&$order) {
            $order[] = 'a';
        }, 1);
        $hooks->doEvent('test');

        $this->assertSame(['a', 'b'], $order);

    }

    public function testAlwaysEventReceivesNameAndArguments(): void
    {

        $hooks = new Hooks();
        $calls = [];

        $hooks->addEvent(Hooks::EVENT_ALWAYS, function (...$args) use (&$calls) {
            $calls[] = $args;
        });

        $hooks->doEvent('first', 'a', 'b');
        $hooks->doEvent('second');

        $this->assertSame([['first', 'a', 'b'], ['second']], $calls);

    }

    public function testAlwaysEventRunsOnceWhenCalledDirectly(): void
    {

        $hooks = new Hooks();
        $count = 0;

        $hooks->addEvent(Hooks::EVENT_ALWAYS, function () use (&$count) {
            $count++;
        });

        $hooks->doEvent(Hooks::EVENT_ALWAYS);

        $this->assertSame(1, $count);

    }

    public function testAlwaysRunsBeforeNamedEvent(): void
    {

        $hooks = new Hooks();
        $order = [];

        $hooks->addEvent('test', function () use (&$order) {
            $order[] = 'named';
        }, 1);
        $hooks->addEvent(Hooks::EVENT_ALWAYS, function () use (&$order) {
            $order[] = 'always';
        }, 100);

        $hooks->doEvent('test');

        $this->assertSame(['always', 'named'], $order);

    }

    public function testDestructRunsOncePerInstance(): void
    {

        $count = 0;

        $first = new Hooks();
        $first->addEvent(Hooks::EVENT_DESTRUCT, function () use (&$count) {
            $count++;
        });

        // Other instances must not run the first instance's hooks
        $second = new Hooks();
        $third = new Hooks();
        unset($second, $third);

        $this->assertSame(0, $count);

        unset($first);

        $this->assertSame(1, $count);

    }

    public function testDestructExceptionBecomesWarning(): void
    {

        $warnings = [];

        set_error_handler(function (int $errno, string $message) use (&$warnings) {
            $warnings[] = [$errno, $message];
            return true;
        }, E_USER_WARNING);

        try {

            $hooks = new Hooks();
            $hooks->addEvent(Hooks::EVENT_DESTRUCT, function () {
                throw new RuntimeException('boom');
            });

            unset($hooks);

        } finally {
            restore_error_handler();
        }

        $this->assertCount(1, $warnings);
        $this->assertSame(E_USER_WARNING, $warnings[0][0]);
        $this->assertStringContainsString('boom', $warnings[0][1]);

    }

    public function testInstancesDoNotShareHooks(): void
    {

        $first = new Hooks();
        $second = new Hooks();

        $first->addEvent('test', 'strlen');

        $this->assertTrue($first->hasEvent('test'));
        $this->assertFalse($second->hasEvent('test'));

    }

    public function testHasEventFalseAfterLastHookRemoved(): void
    {

        $hooks = new Hooks();
        $hooks->addEvent('test', 'strlen');

        $this->assertTrue($hooks->hasEvent('test'));
        $this->assertTrue($hooks->removeEvent('test', 'strlen'));
        $this->assertFalse($hooks->hasEvent('test'));
        $this->assertSame([], $hooks->getEvents());

    }

    public function testRemoveStringCallable(): void
    {

        $hooks = new Hooks();
        $hooks->addEvent('test', 'strlen');

        $this->assertFalse($hooks->removeEvent('test', 'strtoupper'));
        $this->assertTrue($hooks->removeEvent('test', 'strlen'));
        $this->assertFalse($hooks->removeEvent('test', 'strlen'));

    }

    public function testStaticMethodCallables(): void
    {

        $hooks = new Hooks();

        $hooks->addEvent('test', [HooksTestStatic::class, 'record']);
        $hooks->doEvent('test', 'x');

        $this->assertSame([['x']], HooksTestStatic::$calls);

        // Array and "Class::method" forms identify the same hook
        $this->assertTrue($hooks->removeEvent('test', HooksTestStatic::class . '::record'));
        $this->assertFalse($hooks->hasEvent('test'));

        $hooks->addEvent('test', HooksTestStatic::class . '::record');
        $this->assertTrue($hooks->removeEvent('test', [HooksTestStatic::class, 'record']));

    }

    public function testObjectMethodCallables(): void
    {

        $hooks = new Hooks();
        $a = new HooksTestStatic();
        $b = new HooksTestStatic();

        $hooks->addEvent('test', [$a, 'record']);

        $this->assertFalse($hooks->removeEvent('test', [$b, 'record']));
        $this->assertTrue($hooks->removeEvent('test', [$a, 'record']));

    }

    public function testClosureRemovableByReferenceOrId(): void
    {

        $hooks = new Hooks();

        $first = function () {
        };
        $second = function () {
        };

        $hooks->addEvent('test', $first);
        $id = $hooks->addEvent('test', $second);

        $this->assertTrue($hooks->removeEvent('test', $first));
        $this->assertTrue($hooks->removeEvent('test', $id));
        $this->assertFalse($hooks->hasEvent('test'));

    }

    public function testInlineClosureRemovableById(): void
    {

        $hooks = new Hooks();

        $id = $hooks->addEvent('test', function () {
        });

        $this->assertTrue($hooks->removeEvent('test', $id));

    }

    public function testReAddingMovesHookToEnd(): void
    {

        $hooks = new Hooks();

        $hooks->addEvent('test', 'strlen');
        $hooks->addEvent('test', 'strtoupper');
        $hooks->addEvent('test', 'strlen', 10);

        $this->assertSame(['strtoupper', 'strlen'], array_column($hooks->getEvents('test'), 'id'));

    }

    public function testReAddingWithLowerPriorityReorders(): void
    {

        $hooks = new Hooks();

        $hooks->addEvent('test', 'strlen');
        $hooks->addEvent('test', 'strtoupper');
        $hooks->addEvent('test', 'strtoupper', 5);

        $this->assertSame(['strtoupper', 'strlen'], array_column($hooks->getEvents('test'), 'id'));

    }

    public function testHooksAddedInAndOutOfOrder(): void
    {

        $hooks = new Hooks();

        // In order: no sorting needed
        $hooks->addEvent('test', 'strlen', 1);
        $hooks->addEvent('test', 'strtoupper', 1);
        $hooks->addEvent('test', 'strtolower', 2);
        $this->assertSame(['strlen', 'strtoupper', 'strtolower'], array_column($hooks->getEvents('test'), 'id'));

        // Out of order, after the list was already sorted once
        $hooks->addEvent('test', 'trim', 0);
        $hooks->addEvent('test', 'ucfirst', 2);
        $hooks->addEvent('test', 'lcfirst', 1);
        $this->assertSame(['trim', 'strlen', 'strtoupper', 'lcfirst', 'strtolower', 'ucfirst'],
            array_column($hooks->getEvents('test'), 'id'));

    }

    public function testGetEventsShape(): void
    {

        $hooks = new Hooks();

        $id = $hooks->addEvent('one', 'strlen', 3);
        $hooks->addEvent('two', 'strtoupper');

        $this->assertSame([['id' => $id, 'function' => 'strlen', 'priority' => 3]], $hooks->getEvents('one'));
        $this->assertSame(['one', 'two'], array_keys($hooks->getEvents()));
        $this->assertSame([], $hooks->getEvents('missing'));

    }

    public function testRemoveEvents(): void
    {

        $hooks = new Hooks();
        $hooks->addEvent('test', 'strlen');

        $this->assertTrue($hooks->removeEvents('test'));
        $this->assertFalse($hooks->removeEvents('test'));
        $this->assertFalse($hooks->hasEvent('test'));

    }

    public function testExceptionStopsRemainingHooks(): void
    {

        $hooks = new Hooks();
        $ran = false;

        $hooks->addEvent('test', function () {
            throw new RuntimeException('stop');
        });
        $hooks->addEvent('test', function () use (&$ran) {
            $ran = true;
        });

        try {
            $hooks->doEvent('test');
            $this->fail('Expected exception');
        } catch (RuntimeException $e) {
            $this->assertSame('stop', $e->getMessage());
        }

        $this->assertFalse($ran);

        // Depth tracking is reset after an exception
        $hooks->removeEvents('test');
        $hooks->addEvent('test', function () use (&$ran) {
            $ran = true;
        });
        $hooks->doEvent('test');

        $this->assertTrue($ran);

    }

    public function testEventRecursionGuard(): void
    {

        $hooks = new Hooks(5);
        $calls = 0;

        $hooks->addEvent('loop', function () use ($hooks, &$calls) {
            $calls++;
            $hooks->doEvent('loop');
        });

        try {
            $hooks->doEvent('loop');
            $this->fail('Expected HookRecursionException');
        } catch (HookRecursionException $e) {
            $this->assertStringContainsString('event "loop"', $e->getMessage());
        }

        $this->assertSame(5, $calls);

    }

    public function testLimitedRecursionAllowed(): void
    {

        $hooks = new Hooks(5);
        $calls = 0;

        $hooks->addEvent('countdown', function (int $n) use ($hooks, &$calls) {
            $calls++;
            if ($n > 1) {
                $hooks->doEvent('countdown', $n - 1);
            }
        });

        $hooks->doEvent('countdown', 5);

        $this->assertSame(5, $calls);

    }

    // -------------------- Filters --------------------

    public function testFilterWithoutHooksReturnsValue(): void
    {
        $this->assertSame('value', (new Hooks())->doFilter('missing', 'value'));
    }

    public function testFiltersRunInPriorityOrder(): void
    {

        $hooks = new Hooks();

        $hooks->addFilter('name', [HooksTestStatic::class, 'exclaim']);
        $hooks->addFilter('name', __NAMESPACE__ . '\hooks_test_upper', 5);
        $hooks->addFilter('name', function (string $value): string {
            return 'Name: ' . $value;
        }, 20);

        $this->assertSame('Name: JOHN!', $hooks->doFilter('name', 'john'));

    }

    public function testFilterManagement(): void
    {

        $hooks = new Hooks();
        $function = __NAMESPACE__ . '\hooks_test_upper';

        $id = $hooks->addFilter('name', $function);

        $this->assertTrue($hooks->hasFilter('name'));
        $this->assertSame([['id' => $id, 'function' => $function, 'priority' => 10]], $hooks->getFilters('name'));
        $this->assertSame(['name'], array_keys($hooks->getFilters()));
        $this->assertTrue($hooks->removeFilter('name', '\\' . $function));
        $this->assertFalse($hooks->hasFilter('name'));

        $hooks->addFilter('name', $function);
        $this->assertTrue($hooks->removeFilters('name'));
        $this->assertFalse($hooks->removeFilters('name'));

    }

    public function testEventsAndFiltersAreSeparate(): void
    {

        $hooks = new Hooks();
        $hooks->addFilter('test', 'strlen');

        $this->assertFalse($hooks->hasEvent('test'));
        $this->assertFalse($hooks->removeEvent('test', 'strlen'));
        $this->assertTrue($hooks->hasFilter('test'));

    }

    public function testFilterRecursionGuard(): void
    {

        $hooks = new Hooks(3);

        $hooks->addFilter('loop', function ($value) use ($hooks) {
            return $hooks->doFilter('loop', $value);
        });

        $this->expectException(HookRecursionException::class);
        $this->expectExceptionMessage('filter "loop"');

        $hooks->doFilter('loop', 'x');

    }

}
