<?php /** @noinspection PhpPluralMixedCanBeReplacedWithArrayInspection */

namespace Bayfront\Hooks;

class Hooks
{

    /**
     * Name of the event whose hooks are executed whenever doEvent() is called, regardless of the name.
     */
    public const EVENT_ALWAYS = 'always';

    /**
     * Name of the event whose hooks are executed when the last Hooks instance is destroyed.
     */
    public const EVENT_DESTRUCT = 'destruct';

    /**
     * Number of Hooks instances which currently exist.
     *
     * Hooks are stored statically and shared by all instances, so the "destruct" event
     * is executed only once the last instance is destroyed.
     *
     * @var int
     */
    private static int $instances = 0;

    public function __construct()
    {
        self::$instances++;
    }

    public function __clone()
    {
        self::$instances++;
    }

    /**
     * Executes the "destruct" event once the last Hooks instance is destroyed.
     */
    public function __destruct()
    {

        // The count is never decreased below zero, so an instance which was not counted
        // (such as a subclass which does not call the parent constructor) cannot prevent
        // the "destruct" event from being executed.

        if (self::$instances > 0) {
            self::$instances--;
        }

        if (self::$instances === 0) {
            $this->doEvent(self::EVENT_DESTRUCT);
        }

    }

    /**
     * Returns unique ID for a given hook name and function
     *
     * This is used as a unique identifier for removeEvent() and removeFilter()
     *
     * Static method callables given as a string ("MyClass::method") or an array
     * ([MyClass::class, 'method']) produce the same ID.
     *
     * @param string $name
     * @param mixed $function
     * @return string
     */
    private function _makeId(string $name, mixed $function): string
    {

        if (is_string($function)) { // Function name or "Class::method"

            return md5($name . ltrim($function, '\\'));

        } else if (is_array($function)) { // [object|class-string, method]

            /** @var array{0: object|string, 1: string} $function */

            if (is_object($function[0])) {
                return spl_object_hash($function[0]) . $function[1];
            }

            return md5($name . ltrim($function[0], '\\') . '::' . $function[1]);

        } else { // Closure or invokable object

            /** @var object $function */

            return spl_object_hash($function);

        }

    }

    /**
     * Returns array of all hooks or for a specific hook type
     *
     * This method exists simply to reindex array keys when calling getEvents() and getFilters()
     *
     * @param string $type (events|filters)
     * @param string|null $name (Name of hook to return, or NULL for all)
     * @return array<mixed>
     */
    private function _getHooks(string $type, ?string $name): array
    {

        if ($type == 'events') {

            $hooks = self::$events;

        } else if ($type == 'filters') {

            $hooks = self::$filters;

        } else { // Just in case

            return [];

        }

        if (NULL === $name) { // Return entire array

            foreach ($hooks as $hook => $functions) {

                $hooks[$hook] = array_values($functions); // Reindex array keys

            }

            return $hooks;

        }

        if (isset($hooks[$name])) {

            return array_values($hooks[$name]); // Reindex array keys

        }

        return []; // None exist

    }

    /**
     * Returns hooks sorted in ascending order of priority.
     *
     * The sort is stable, so hooks with equal priority keep the order they were added in.
     *
     * @param array<string, array{function: callable, priority: int}> $hooks
     * @return array<string, array{function: callable, priority: int}>
     */
    private function _sort(array $hooks): array
    {

        uasort($hooks, function (array $a, array $b): int {
            return $a['priority'] <=> $b['priority'];
        });

        return $hooks;

    }

    /*
     * ############################################################
     * Events
     * ############################################################
     */

    /**
     * Hooked events, keyed by name, then hook ID.
     *
     * @var array<string, array<string, array{function: callable, priority: int}>>
     */
    private static array $events = [];

    /**
     * Sorted copies of hooked events, keyed by name, then hook ID.
     *
     * A name's sorted copy is created when it is next executed, and removed whenever
     * a hook is added to or removed from that name, so it is only sorted again after changing.
     *
     * @var array<string, array<string, array{function: callable, priority: int}>>
     */
    private static array $sortedEvents = [];

    /**
     * Adds a hook for a given event name
     *
     * NOTE: Anonymous functions can only be removed with removeEvent() by passing the same closure instance,
     * so use them carefully.
     *
     * Reserved names (also available as the EVENT_ALWAYS and EVENT_DESTRUCT constants):
     *
     *     always: These hooks will always be executed whenever doEvent() is called, regardless of the name.
     *     destruct: These hooks will be executed when the last Hooks instance is destroyed (typically when the script terminates).
     *
     * @param string $name (Name of event)
     * @param callable $function
     * @param int $priority (Hooks will be executed by order of priority in ascending order.
     *     Hooks with equal priority are executed in the order they were added.)
     *
     * @return void
     */
    public function addEvent(string $name, callable $function, int $priority = 10): void
    {

        unset(self::$sortedEvents[$name]);

        self::$events[$name][$this->_makeId($name, $function)] = [
            'function' => $function,
            'priority' => $priority
        ];

    }

    /**
     * Checks if any events exist for a given name
     *
     * @param string $name
     * @return bool
     */
    public function hasEvent(string $name): bool
    {
        return !empty(self::$events[$name]);
    }

    /**
     * Return array of all hooks for all events, or of a given event name
     *
     * @param string|null $name (Name of event)
     * @return array<mixed>
     */
    public function getEvents(?string $name = NULL): array
    {
        return $this->_getHooks('events', $name);
    }

    /**
     * Removes hook from a given event, if existing
     *
     * Note: Hooks using anonymous functions can only be removed by passing the same closure instance
     *
     * @param string $name (Name of event)
     * @param callable $function (Hook to remove)
     * @return bool (Returns true if the hook existed)
     */
    public function removeEvent(string $name, callable $function): bool
    {

        $id = $this->_makeId($name, $function);

        if (isset(self::$events[$name][$id])) {

            unset(self::$events[$name][$id], self::$sortedEvents[$name]);

            return true;

        }

        return false;

    }

    /**
     * Removes all hooks from a given event, if existing
     *
     * @param string $name (Name of event)
     * @return bool (Returns true if the hook existed)
     */
    public function removeEvents(string $name): bool
    {

        if (isset(self::$events[$name])) {

            unset(self::$events[$name], self::$sortedEvents[$name]);

            return true;

        }

        return false;

    }

    /**
     * Execute queued hooks for a given event in order of priority
     *
     * Hooks for the "always" event are executed first, and only once when
     * the "always" event itself is executed.
     *
     * @param string $name (Name of event)
     * @param mixed $arg (Optional additional argument(s) to be passed to the functions hooked to the event)
     * @return void
     */
    public function doEvent(string $name, ...$arg): void
    {

        // -------------------- Always execute “always” event --------------------

        if (isset(self::$events[self::EVENT_ALWAYS])) {

            $events = self::$sortedEvents[self::EVENT_ALWAYS] ??= $this->_sort(self::$events[self::EVENT_ALWAYS]); // Sorted ascending by priority, only if changed since last executed

            foreach ($events as $event) {

                call_user_func($event['function'], $arg);

            }

        }

        if ($name === self::EVENT_ALWAYS || !isset(self::$events[$name])) { // Already executed, or no events exist with this name

            return;

        }

        // -------------------- Execute named event --------------------

        $events = self::$sortedEvents[$name] ??= $this->_sort(self::$events[$name]); // Sorted ascending by priority, only if changed since last executed

        foreach ($events as $event) {

            call_user_func_array($event['function'], $arg);

        }

    }

    /*
     * ############################################################
     * Filters
     * ############################################################
     */

    /**
     * Hooked filters, keyed by name, then hook ID.
     *
     * @var array<string, array<string, array{function: callable, priority: int}>>
     */
    private static array $filters = [];

    /**
     * Sorted copies of hooked filters, keyed by name, then hook ID.
     *
     * A name's sorted copy is created when it is next executed, and removed whenever
     * a hook is added to or removed from that name, so it is only sorted again after changing.
     *
     * @var array<string, array<string, array{function: callable, priority: int}>>
     */
    private static array $sortedFilters = [];

    /**
     * Adds a hook for a given filter name
     *
     * @param string $name (Name of filter)
     * @param callable $function
     * @param int $priority (Filters will be executed in order of priority in ascending order.
     *     Filters with equal priority are executed in the order they were added.)
     * @return void
     */
    public function addFilter(string $name, callable $function, int $priority = 10): void
    {

        unset(self::$sortedFilters[$name]);

        self::$filters[$name][$this->_makeId($name, $function)] = [
            'function' => $function,
            'priority' => $priority
        ];

    }

    /**
     * Checks if any filters exist for a given name
     *
     * @param string $name (Name of filter)
     * @return bool
     */
    public function hasFilter(string $name): bool
    {
        return !empty(self::$filters[$name]);
    }

    /**
     * Return array of all hooks for all filters, or of a given filter name
     *
     * @param string|null $name (Name of filter)
     * @return array<mixed>
     */
    public function getFilters(?string $name = NULL): array
    {
        return $this->_getHooks('filters', $name);
    }

    /**
     * Removes hook from a given filter, if existing
     *
     * Note: Hooks using anonymous functions can only be removed by passing the same closure instance
     *
     * @param string $name (Name of filter)
     * @param callable $function (Hook to remove)
     * @return bool (Whether the hook existed)
     */
    public function removeFilter(string $name, callable $function): bool
    {

        $id = $this->_makeId($name, $function);

        if (isset(self::$filters[$name][$id])) {

            unset(self::$filters[$name][$id], self::$sortedFilters[$name]);

            return true;

        }

        return false;

    }

    /**
     * Removes all hooks from a given filter, if existing
     *
     * @param string $name (Name of filter)
     * @return bool (Whether any hooks existed)
     */
    public function removeFilters(string $name): bool
    {

        if (isset(self::$filters[$name])) {

            unset(self::$filters[$name], self::$sortedFilters[$name]);

            return true;

        }

        return false;

    }

    /**
     * Filters value through queued filters in order of priority
     *
     * @param string $name (Name of filter)
     * @param mixed $value (Original value to be filtered)
     * @return mixed (Filtered value)
     */
    public function doFilter(string $name, mixed $value): mixed
    {

        if (!isset(self::$filters[$name])) { // No filters exist, return original value

            return $value;

        }

        $filters = self::$sortedFilters[$name] ??= $this->_sort(self::$filters[$name]); // Sorted ascending by priority, only if changed since last executed

        foreach ($filters as $filter) {

            $value = call_user_func_array($filter['function'], [$value]);

        }

        return $value;

    }

}
