<?php

namespace Bayfront\Hooks;

interface HooksInterface
{

    /**
     * Adds a hook for a given event name.
     *
     * Reserved names (also available as the Hooks::EVENT_ALWAYS and Hooks::EVENT_DESTRUCT constants):
     *
     *     always: Executed whenever doEvent() is called, regardless of the name, before the hooks
     *             of the named event. These hooks receive the name of the event as their first
     *             argument, followed by any arguments passed to doEvent().
     *     destruct: Executed when the Hooks instance is destroyed (typically when the script terminates).
     *
     * @param string $name Name of event
     * @param callable $function
     * @param int $priority Hooks are executed in ascending order of priority (lower numbers first).
     *                      Hooks with equal priority are executed in the order they were added.
     * @return string Hook ID, which can be passed to removeEvent()
     */
    public function addEvent(string $name, callable $function, int $priority = 10): string;

    /**
     * Checks if any hooks exist for a given event name.
     *
     * @param string $name Name of event
     * @return bool
     */
    public function hasEvent(string $name): bool;

    /**
     * Returns all hooks for all events, or for a given event name, in order of execution.
     *
     * @param string|null $name Name of event, or NULL for all events
     * @return list<array{id: string, function: callable, priority: int}>|array<string, list<array{id: string, function: callable, priority: int}>>
     *         A list of hooks for the given name, or lists of hooks keyed by name.
     *         Each hook is an array with the keys "id", "function" and "priority".
     */
    public function getEvents(?string $name = null): array;

    /**
     * Removes a hook from a given event, if existing.
     *
     * @param string $name Name of event
     * @param callable|string $hook The callable originally added, or the hook ID returned by addEvent()
     * @return bool Returns true if the hook existed
     */
    public function removeEvent(string $name, callable|string $hook): bool;

    /**
     * Removes all hooks from a given event, if existing.
     *
     * @param string $name Name of event
     * @return bool Returns true if any hooks existed
     */
    public function removeEvents(string $name): bool;

    /**
     * Executes hooks for a given event in order of priority.
     *
     * @param string $name Name of event
     * @param mixed ...$args Optional argument(s) to pass to the hooks
     * @return void
     * @throws HookRecursionException
     */
    public function doEvent(string $name, mixed ...$args): void;

    /**
     * Adds a hook for a given filter name.
     *
     * @param string $name Name of filter
     * @param callable $function
     * @param int $priority Filters are executed in ascending order of priority (lower numbers first).
     *                      Filters with equal priority are executed in the order they were added.
     * @return string Hook ID, which can be passed to removeFilter()
     */
    public function addFilter(string $name, callable $function, int $priority = 10): string;

    /**
     * Checks if any hooks exist for a given filter name.
     *
     * @param string $name Name of filter
     * @return bool
     */
    public function hasFilter(string $name): bool;

    /**
     * Returns all hooks for all filters, or for a given filter name, in order of execution.
     *
     * @param string|null $name Name of filter, or NULL for all filters
     * @return list<array{id: string, function: callable, priority: int}>|array<string, list<array{id: string, function: callable, priority: int}>>
     *         A list of hooks for the given name, or lists of hooks keyed by name.
     *         Each hook is an array with the keys "id", "function" and "priority".
     */
    public function getFilters(?string $name = null): array;

    /**
     * Removes a hook from a given filter, if existing.
     *
     * @param string $name Name of filter
     * @param callable|string $hook The callable originally added, or the hook ID returned by addFilter()
     * @return bool Returns true if the hook existed
     */
    public function removeFilter(string $name, callable|string $hook): bool;

    /**
     * Removes all hooks from a given filter, if existing.
     *
     * @param string $name Name of filter
     * @return bool Returns true if any hooks existed
     */
    public function removeFilters(string $name): bool;

    /**
     * Passes a value through the hooks for a given filter in order of priority.
     *
     * @param string $name Name of filter
     * @param mixed $value Original value to be filtered
     * @return mixed Filtered value
     * @throws HookRecursionException
     */
    public function doFilter(string $name, mixed $value): mixed;

}
