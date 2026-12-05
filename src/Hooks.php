<?php

namespace Bayfront\Hooks;

use InvalidArgumentException;
use Throwable;

/**
 * Manages events and filters.
 *
 * Hooks are stored per instance. Share a single instance (for example, through a
 * service container) to share hooks across an application.
 *
 * If a hook throws an exception, the remaining hooks for that event or filter are
 * not executed and the exception is passed to the caller. The exception to this is
 * the "destruct" event: see __destruct().
 */
class Hooks implements HooksInterface
{

    public const string EVENT_ALWAYS = 'always';
    public const string EVENT_DESTRUCT = 'destruct';
    private const string EVENTS = 'events';
    private const string FILTERS = 'filters';

    /**
     * Hooks, keyed by type, then name, then hook ID.
     *
     * @var array<string, array<string, array<string, array{id: string, function: callable, priority: int}>>>
     */
    private array $hooks = [
        self::EVENTS => [],
        self::FILTERS => []
    ];

    /**
     * Names whose hooks have changed since they were last sorted, keyed by type.
     *
     * @var array<string, array<string, true>>
     */
    private array $unsorted = [
        self::EVENTS => [],
        self::FILTERS => []
    ];

    /**
     * Current execution depth, keyed by "type:name".
     *
     * @var array<string, int>
     */
    private array $depth = [];

    /**
     * @param int $maxDepth Maximum number of times the same event or filter may be executed
     * recursively (from within its own hooks) before a HookRecursionException is thrown.
     */
    public function __construct(private readonly int $maxDepth = 25)
    {

        if ($maxDepth < 1) {
            throw new InvalidArgumentException('Maximum depth must be at least 1');
        }

    }

    /**
     * Executes the "destruct" event.
     *
     * Throwing from a destructor during shutdown causes a fatal error that is hard to trace,
     * so an exception thrown by a "destruct" hook is reported as an E_USER_WARNING instead.
     */
    public function __destruct()
    {

        try {
            $this->doEvent(self::EVENT_DESTRUCT);
        } catch (Throwable $e) {
            trigger_error(sprintf('Uncaught %s in "%s" event hook: %s in %s:%d',
                $e::class, self::EVENT_DESTRUCT, $e->getMessage(), $e->getFile(), $e->getLine()), E_USER_WARNING);
        }

    }

    /*
     * ############################################################
     * Events
     * ############################################################
     */

    /**
     * @inheritDoc
     */
    public function addEvent(string $name, callable $function, int $priority = 10): string
    {
        return $this->add(self::EVENTS, $name, $function, $priority);
    }

    /**
     * @inheritDoc
     */
    public function hasEvent(string $name): bool
    {
        return $this->has(self::EVENTS, $name);
    }

    /**
     * @inheritDoc
     *
     * @return list<array{id: string, function: callable, priority: int}>|array<string, list<array{id: string, function: callable, priority: int}>>
     */
    public function getEvents(?string $name = null): array
    {
        return $this->get(self::EVENTS, $name);
    }

    /**
     * @inheritDoc
     */
    public function removeEvent(string $name, callable|string $hook): bool
    {
        return $this->remove(self::EVENTS, $name, $hook);
    }

    /**
     * @inheritDoc
     */
    public function removeEvents(string $name): bool
    {
        return $this->removeAll(self::EVENTS, $name);
    }

    /**
     * @inheritDoc
     */
    public function doEvent(string $name, mixed ...$args): void
    {

        $always = $this->sorted(self::EVENTS, self::EVENT_ALWAYS);
        $hooks = $name === self::EVENT_ALWAYS ? [] : $this->sorted(self::EVENTS, $name);

        if ($always === [] && $hooks === []) {
            return;
        }

        $this->enter(self::EVENTS, $name);

        try {

            foreach ($always as $hook) {
                ($hook['function'])($name, ...$args);
            }

            foreach ($hooks as $hook) {
                ($hook['function'])(...$args);
            }

        } finally {
            $this->leave(self::EVENTS, $name);
        }

    }

    /*
     * ############################################################
     * Filters
     * ############################################################
     */

    /**
     * @inheritDoc
     */
    public function addFilter(string $name, callable $function, int $priority = 10): string
    {
        return $this->add(self::FILTERS, $name, $function, $priority);
    }

    /**
     * @inheritDoc
     */
    public function hasFilter(string $name): bool
    {
        return $this->has(self::FILTERS, $name);
    }

    /**
     * @inheritDoc
     *
     * @return list<array{id: string, function: callable, priority: int}>|array<string, list<array{id: string, function: callable, priority: int}>>
     */
    public function getFilters(?string $name = null): array
    {
        return $this->get(self::FILTERS, $name);
    }

    /**
     * @inheritDoc
     */
    public function removeFilter(string $name, callable|string $hook): bool
    {
        return $this->remove(self::FILTERS, $name, $hook);
    }

    /**
     * @inheritDoc
     */
    public function removeFilters(string $name): bool
    {
        return $this->removeAll(self::FILTERS, $name);
    }

    /**
     * @inheritDoc
     */
    public function doFilter(string $name, mixed $value): mixed
    {

        $hooks = $this->sorted(self::FILTERS, $name);

        if ($hooks === []) {
            return $value;
        }

        $this->enter(self::FILTERS, $name);

        try {

            foreach ($hooks as $hook) {
                $value = ($hook['function'])($value);
            }

            return $value;

        } finally {
            $this->leave(self::FILTERS, $name);
        }

    }

    /*
     * ############################################################
     * Shared implementation
     * ############################################################
     */

    /**
     * Returns the ID for a callable, or returns the given hook ID.
     *
     * The same callable always produces the same ID, so a callable can be removed
     * by passing either the callable itself or the ID returned when it was added.
     *
     * @param callable|string $hook
     *
     * @return string
     */
    private function makeId(callable|string $hook): string
    {

        if (is_string($hook)) { // Function name, "Class::method" or hook ID
            return ltrim($hook, '\\');
        }

        if (is_object($hook)) { // Closure or invokable object
            // PhpStorm does not narrow callable after is_object(), so it reports a false positive here
            /** @noinspection PhpParamsInspection */
            return spl_object_hash($hook);
        }

        if (is_array($hook)) { // [object|class-string, method]

            [$target, $method] = $hook;

            $class = is_object($target) ? spl_object_hash($target) : ltrim($target, '\\');

            return $class . '::' . $method;

        }

        throw new InvalidArgumentException('Unsupported callable type'); // Unreachable: callables are strings, objects or arrays

    }

    /**
     * @param string $type
     * @param string $name
     * @param callable $function
     * @param int $priority
     * @return string
     */
    private function add(string $type, string $name, callable $function, int $priority): string
    {

        $id = $this->makeId($function);

        // Remove first, so a re-added hook is ordered as the most recently added
        unset($this->hooks[$type][$name][$id]);

        $this->hooks[$type][$name][$id] = [
            'id' => $id,
            'function' => $function,
            'priority' => $priority
        ];

        $this->unsorted[$type][$name] = true;

        return $id;

    }

    /**
     * @param string $type
     * @param string $name
     * @return bool
     */
    private function has(string $type, string $name): bool
    {
        return !empty($this->hooks[$type][$name]);
    }

    /**
     * Returns hooks for a given name in order of execution, sorting them only if they changed.
     *
     * uasort() is stable, so hooks with equal priority keep the order they were added in.
     *
     * @param string $type
     * @param string $name
     * @return array<string, array{id: string, function: callable, priority: int}>
     */
    private function sorted(string $type, string $name): array
    {

        if (!isset($this->hooks[$type][$name])) {
            return [];
        }

        if (isset($this->unsorted[$type][$name])) {

            uasort($this->hooks[$type][$name], fn(array $a, array $b): int => $a['priority'] <=> $b['priority']);

            unset($this->unsorted[$type][$name]);

        }

        return $this->hooks[$type][$name];

    }

    /**
     * @param string $type
     * @param string|null $name
     * @return list<array{id: string, function: callable, priority: int}>|array<string, list<array{id: string, function: callable, priority: int}>>
     */
    private function get(string $type, ?string $name): array
    {

        if ($name !== null) {
            return array_values($this->sorted($type, $name));
        }

        $all = [];

        foreach (array_keys($this->hooks[$type]) as $hookName) {
            $all[$hookName] = array_values($this->sorted($type, (string)$hookName));
        }

        return $all;

    }

    /**
     * @param string $type
     * @param string $name
     * @param callable|string $hook
     * @return bool
     */
    private function remove(string $type, string $name, callable|string $hook): bool
    {

        $id = $this->makeId($hook);

        if (!isset($this->hooks[$type][$name][$id])) {
            return false;
        }

        unset($this->hooks[$type][$name][$id]);

        if ($this->hooks[$type][$name] === []) {
            $this->removeAll($type, $name);
        }

        return true;

    }

    /**
     * @param string $type
     * @param string $name
     * @return bool
     */
    private function removeAll(string $type, string $name): bool
    {

        if (!isset($this->hooks[$type][$name])) {
            return false;
        }

        unset($this->hooks[$type][$name], $this->unsorted[$type][$name]);

        return true;

    }

    /**
     * @param string $type
     * @param string $name
     * @return void
     * @throws HookRecursionException
     */
    private function enter(string $type, string $name): void
    {

        $key = $type . ':' . $name;

        $depth = ($this->depth[$key] ?? 0) + 1;

        if ($depth > $this->maxDepth) {
            throw new HookRecursionException(sprintf('Maximum recursion depth of %d exceeded for %s "%s"',
                $this->maxDepth, $type === self::EVENTS ? 'event' : 'filter', $name));
        }

        $this->depth[$key] = $depth;

    }

    /**
     * @param string $type
     * @param string $name
     * @return void
     */
    private function leave(string $type, string $name): void
    {

        $key = $type . ':' . $name;

        if (--$this->depth[$key] === 0) {
            unset($this->depth[$key]);
        }

    }

}
