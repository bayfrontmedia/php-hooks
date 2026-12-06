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
 *
 * This class is final. To customize behavior, implement HooksInterface,
 * or wrap an instance of this class in a class which implements it.
 */
final class Hooks implements HooksInterface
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
     * Names whose hooks were added out of priority order since they were last sorted, keyed by type.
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
     * @throws InvalidArgumentException If $maxDepth is less than 1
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
     * |--------------------------------------------------------------------------
     * | Events
     * |--------------------------------------------------------------------------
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

        // Fast path: return before any other work when nothing is hooked.
        // Names are removed when their last hook is, so a missing name means no hooks.
        if (!isset($this->hooks[self::EVENTS][$name]) && !isset($this->hooks[self::EVENTS][self::EVENT_ALWAYS])) {
            return;
        }

        $always = $this->sorted(self::EVENTS, self::EVENT_ALWAYS);
        $hooks = $name === self::EVENT_ALWAYS ? [] : $this->sorted(self::EVENTS, $name);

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
     * |--------------------------------------------------------------------------
     * | Filters
     * |--------------------------------------------------------------------------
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

        // Fast path: return before any other work when nothing is hooked.
        // Names are removed when their last hook is, so a missing name means no hooks.
        if (!isset($this->hooks[self::FILTERS][$name])) {
            return $value;
        }

        $hooks = $this->sorted(self::FILTERS, $name);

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
     * |--------------------------------------------------------------------------
     * | Shared
     * |--------------------------------------------------------------------------
     */

    /**
     * Returns the ID for a callable, or returns the given hook ID.
     *
     * The same callable always produces the same ID, so a callable can be removed
     * by passing either the callable itself or the ID returned when it was added.
     *
     * Objects are identified as "#" followed by their spl_object_id(). The "#" keeps these IDs
     * distinct from function and class names, which cannot contain it. An object's ID is only
     * reused after the object is destroyed, and a hooked object is kept alive by its hook.
     *
     * The native type is mixed because the public methods have already type-checked the value.
     * Checking an [object, method] callable again would look up the method each time.
     *
     * @param callable|string $hook Callable, or a hook ID returned by add()
     * @return string Hook ID
     */
    private function makeId(mixed $hook): string
    {

        if (is_string($hook)) { // Function name, "Class::method" or hook ID
            return ltrim($hook, '\\');
        }

        if (is_object($hook)) { // Closure or invokable object
            return '#' . spl_object_id($hook);
        }

        if (is_array($hook)) { // [object|class-string, method]

            [$target, $method] = $hook;

            $class = is_object($target) ? '#' . spl_object_id($target) : ltrim($target, '\\');

            return $class . '::' . $method;

        }

        throw new InvalidArgumentException('Unsupported callable type'); // Unreachable: callables are strings, objects or arrays

    }

    /**
     * Adds a hook, or replaces it if the same callable is already added to the same name.
     *
     * A replaced hook is removed first, so it is ordered as the most recently added hook.
     * Hooks are appended to the end of the list, which stays in priority order unless the new
     * hook's priority is lower than the last hook's. Only then is the name marked as unsorted,
     * so sorted() sorts it again before its hooks are next returned.
     *
     * @param string $type Hook type: self::EVENTS or self::FILTERS
     * @param string $name Name of event or filter
     * @param callable $function
     * @param int $priority
     * @return string Hook ID
     */
    private function add(string $type, string $name, mixed $function, int $priority): string
    {

        $id = $this->makeId($function);

        if (isset($this->hooks[$type][$name])) {

            // Remove first, so a re-added hook is ordered as the most recently added
            unset($this->hooks[$type][$name][$id]);

            // New hooks are appended, so the list only needs sorting again
            // if this hook's priority is lower than the current last hook's
            $last = array_key_last($this->hooks[$type][$name]);

            if ($last !== null && $this->hooks[$type][$name][$last]['priority'] > $priority) {
                $this->unsorted[$type][$name] = true;
            }

        }

        $this->hooks[$type][$name][$id] = [
            'id' => $id,
            'function' => $function,
            'priority' => $priority
        ];

        return $id;

    }

    /**
     * Checks if any hooks exist for a given name.
     *
     * A name is removed when its last hook is removed, so an existing name always has hooks.
     * empty() is used so this also returns false for a name which does not exist.
     *
     * @param string $type Hook type: self::EVENTS or self::FILTERS
     * @param string $name Name of event or filter
     * @return bool
     */
    private function has(string $type, string $name): bool
    {
        return !empty($this->hooks[$type][$name]);
    }

    /**
     * Returns hooks for a given name in order of execution, sorting them only if a hook
     * was added out of priority order since they were last sorted.
     *
     * uasort() is stable, so hooks with equal priority keep the order they were added in.
     * The sorted order is stored, so later calls return it without sorting again.
     *
     * @param string $type Hook type: self::EVENTS or self::FILTERS
     * @param string $name Name of event or filter
     * @return array<string, array{id: string, function: callable, priority: int}> Hooks keyed by hook ID,
     *         or an empty array if none exist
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
     * Returns hooks for a given name, or for all names, in order of execution.
     *
     * The internal hook ID keys are replaced with list keys, since each hook
     * already includes its ID. Each name is sorted first if needed.
     *
     * @param string $type Hook type: self::EVENTS or self::FILTERS
     * @param string|null $name Name of event or filter, or NULL for all names
     * @return list<array{id: string, function: callable, priority: int}>|array<string, list<array{id: string, function: callable, priority: int}>>
     *         A list of hooks for the given name, or lists of hooks keyed by name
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
     * Removes a single hook from a given name, if existing.
     *
     * The hook is found by its ID, so either the original callable or its hook ID can be given.
     * If this was the name's last hook, the name is removed too, so has() and the fast paths in
     * doEvent() and doFilter() can treat a missing name as having no hooks.
     *
     * The native type is mixed for the same reason as makeId().
     *
     * @param string $type Hook type: self::EVENTS or self::FILTERS
     * @param string $name Name of event or filter
     * @param callable|string $hook Callable originally added, or its hook ID
     * @return bool Returns true if the hook existed
     */
    private function remove(string $type, string $name, mixed $hook): bool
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
     * Removes all hooks from a given name, if existing.
     *
     * Also clears the name's unsorted flag, so no stale state is left behind.
     *
     * @param string $type Hook type: self::EVENTS or self::FILTERS
     * @param string $name Name of event or filter
     * @return bool Returns true if any hooks existed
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
     * Records that an event or filter has started executing, and guards against runaway recursion.
     *
     * The depth for the name is increased by one. When a hook executes its own event or filter,
     * the depth keeps increasing, and an exception is thrown once it would exceed $maxDepth.
     * Each call must be paired with leave() in a finally block, so the depth is restored
     * even if a hook throws an exception.
     *
     * @param string $type Hook type: self::EVENTS or self::FILTERS
     * @param string $name Name of event or filter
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
     * Records that an event or filter has finished executing, reversing enter().
     *
     * The depth for the name is decreased by one, and removed once it reaches zero,
     * so the depth array only holds names which are currently executing.
     *
     * @param string $type Hook type: self::EVENTS or self::FILTERS
     * @param string $name Name of event or filter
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
