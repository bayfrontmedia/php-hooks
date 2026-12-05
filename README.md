## PHP hooks

An easy to use hooks library for managing events and filters.

- [License](#license)
- [Author](#author)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Upgrading from v2](#upgrading-from-v2)

## License

This project is open source and available under the [MIT License](LICENSE).

## Author

<img src="https://cdn1.onbayfront.com/bfm/brand/bfm-logo.svg" alt="Bayfront Media" width="250" />

- [Bayfront Media homepage](https://www.bayfrontmedia.com?utm_source=github&amp;utm_medium=direct)
- [Bayfront Media GitHub](https://github.com/bayfrontmedia)

## Requirements

* PHP `^8.4` (Tested up to `8.5`)

## Installation

```shell
composer require bayfrontmedia/php-hooks
```

## Usage

### Start using hooks

```php
use Bayfront\Hooks\Hooks;

$hooks = new Hooks();
```

Hooks are stored per instance. To share hooks across your application, create one instance and share it
(for example, through a service container). `Hooks` implements `Bayfront\Hooks\HooksInterface`,
so type-hint against the interface to make your code easier to test.

The constructor accepts an optional `$maxDepth` (int, default `25`): the number of times the same event or filter
may be executed recursively from within its own hooks before a `Bayfront\Hooks\HookRecursionException` is thrown.
This prevents a hook that triggers its own event from looping until the stack overflows.

### Behavior notes

- Hooks are executed in ascending order of priority. Hooks with equal priority are executed in the order they were added.
- Adding the same callable to the same name again replaces it, and it is then ordered as the most recently added.
- If a hook throws an exception, the remaining hooks for that event or filter are not executed, and the exception is
passed to the code which called `doEvent()` or `doFilter()`. The exception to this is the `destruct` event:
an exception thrown there is reported as an `E_USER_WARNING`, because throwing from a destructor during shutdown
causes a hard-to-trace fatal error.
- `getEvents()` and `getFilters()` return the callables themselves, including any objects they are bound to.
Avoid writing their output to logs or debug output that others can see.

### Public methods

**Events**

- [addEvent](#addevent)
- [hasEvent](#hasevent)
- [getEvents](#getevents)
- [removeEvent](#removeevent)
- [removeEvents](#removeevents)
- [doEvent](#doevent)

**Filters**

- [addFilter](#addfilter)
- [hasFilter](#hasfilter)
- [getFilters](#getfilters)
- [removeFilter](#removefilter)
- [removeFilters](#removefilters)
- [doFilter](#dofilter)

<hr />

### addEvent

**Description:**

Adds a hook for a given event name.

**NOTE:** To remove an anonymous function later, keep either the closure itself (in a variable)
or the hook ID this method returns. An anonymous function written directly in the call
can only be removed using its hook ID.

**Parameters:**

- `$name` (string): Name of event
- `$function` (callable)
- `$priority = 10` (int): Hooks will be executed by order of priority in ascending order
(lower numbers = earlier execution)

Reserved names (also available as the `Hooks::EVENT_ALWAYS` and `Hooks::EVENT_DESTRUCT` constants):

- `always`: These hooks will always be executed whenever `doEvent()` is called, regardless of the name.
They run before the hooks of the named event, and receive the name of the event as their first argument,
followed by any arguments passed to `doEvent()`.
- `destruct`: These hooks will be executed when the `Hooks` instance is destroyed
(typically when the script terminates).

**Returns:**

- (string): Hook ID, which can be passed to `removeEvent()`

**Examples:**

Anonymous function

```php
$hooks->addEvent('name', function($name) {

    echo 'My name is ' . $name;

});
```

Named function

```php
function my_name($name) {

    echo 'My name is ' . $name;

}

$hooks->addEvent('name', 'my_name');
```

Inside class scope

```php
use Bayfront\Hooks\Hooks;

class MyClass {

    protected $hooks;

    public function __construct(Hooks $hooks) {

        $this->hooks = $hooks;

        $this->hooks->addEvent('name', [$this, 'my_name']);

    }

    public function my_name($name) {

        echo 'My name is ' . $name;

    }
}

$my_class = new MyClass($hooks);
```

Static class method

```php
$hooks->addEvent('name', [MyClass::class, 'my_static_method']);

// Or

$hooks->addEvent('name', 'MyClass::my_static_method');
```

Use variables from outside scope

```php
$prefix = 'My name is ';

$hooks->addEvent('name', function($name) use ($prefix) {

    echo $prefix . $name;

});
```

Run on every event

```php
$hooks->addEvent('always', function(string $event, ...$args) {

    echo 'Event executed: ' . $event;

});
```

<hr />

### hasEvent

**Description:**

Checks if any events exist for a given name. 

**Parameters:**

- `$name` (string): Name of event

**Returns:**

- (bool)

**Example:**

```php
if ($hooks->hasEvent('name')) {
    // Do something
}
```

<hr />

### getEvents

**Description:**

Return array of all hooks for all events, or of a given event name. 

**Parameters:**

- `$name = NULL` (string|null): Name of event

**Returns:**

- (array): A list of hooks for the given name, or lists of hooks keyed by name.
Hooks are listed in order of execution, and each hook is an array with the keys `id`, `function` and `priority`.

**Example:**

```php
print_r($hooks->getEvents()); // Returns all hooks for all events

print_r($hooks->getEvents('name')); // Returns all hooks for "name" event
```

<hr />

### removeEvent

**Description:**

Removes hook from a given event, if existing. 

**Parameters:**

- `$name` (string): Name of event
- `$hook` (callable|string): The callable originally added, or the hook ID returned by `addEvent()`

**Returns:**

- (bool): Returns `true` if the hook existed

**Example:**

```php
$hooks->removeEvent('name', 'my_name');
```

To remove a hook for a function from within a class scope, the `$hook` parameter must be an array whose first value is the same instance of the class, and second value is the name of the function within the class:

```php
$hooks->removeEvent('name', [$my_class, 'my_name']);
```

To remove an anonymous function, pass the same closure, or the hook ID returned when it was added:

```php
$id = $hooks->addEvent('name', function($name) {
    // ...
});

$hooks->removeEvent('name', $id);
```
<hr />

### removeEvents

**Description:**

Removes all hooks from a given event, if existing. 

**Parameters:**

- `$name` (string): Name of event

**Returns:**

- (bool): Returns `true` if any hooks existed

**Example:**

```php
$hooks->removeEvents('name');
```

<hr />

### doEvent

**Description:**

Execute queued hooks for a given event in order of priority. 

**Parameters:**

- `$name` (string): Name of event
- `...$args` (mixed): Optional additional argument(s) to be passed to the functions hooked to the event

**Returns:**

- (void)

**Throws:**

- `Bayfront\Hooks\HookRecursionException`

**Example:**

```php
$hooks->doEvent('name', 'John');
```

<hr />

### addFilter

**Description:**

Adds a hook for a given filter name. 

**Parameters:**

- `$name` (string): Name of filter
- `$function` (callable)
- `$priority = 10` (int): Filters will be executed in order of priority in ascending order 
(lower numbers = earlier execution)

**Returns:**

- (string): Hook ID, which can be passed to `removeFilter()`

**Examples:**

Anonymous function

```php
$hooks->addFilter('name', function($name) {

    return strtoupper($name);

});
```

Named function

```php
function uppercase($name) {

    return strtoupper($name);

}

$hooks->addFilter('name', 'uppercase');
```

Inside class scope

```php
use Bayfront\Hooks\Hooks;

class MyClass {

    protected $hooks;

    public function __construct(Hooks $hooks) {

        $this->hooks = $hooks;

        $this->hooks->addFilter('name', [$this, 'uppercase']);

    }

    public function uppercase($name) {

        return strtoupper($name);

    }
}

$my_class = new MyClass($hooks);
```

Use variables from outside scope

```php
$prefix = 'My name is ';

$hooks->addFilter('name', function($name) use ($prefix) {

    return strtoupper($prefix . $name);

});
```

<hr />

### hasFilter

**Description:**

Checks if any filters exist for a given name. 

**Parameters:**

- `$name` (string): Name of filter

**Returns:**

- (bool)

**Example:**

```php
if ($hooks->hasFilter('name')) {
    // Do something
}
```

<hr />

### getFilters

**Description:**

Return array of all hooks for all filters, or of a given filter name.

**Parameters:**

- `$name = NULL` (string|null): Name of filter

**Returns:**

- (array): A list of hooks for the given name, or lists of hooks keyed by name.
Hooks are listed in order of execution, and each hook is an array with the keys `id`, `function` and `priority`.

**Example:**

```php
print_r($hooks->getFilters()); // Returns all hooks for all filters

print_r($hooks->getFilters('name')); // Returns all hooks for "name" filter
```

<hr />

### removeFilter

**Description:**

Removes hook from a given filter, if existing. 

**Parameters:**

- `$name` (string): Name of filter
- `$hook` (callable|string): The callable originally added, or the hook ID returned by `addFilter()`

**Returns:**

- (bool): Returns `true` if the hook existed

**Example:**

```php
$hooks->removeFilter('name', 'uppercase');
```

To remove a hook for a function from within a class scope, the `$hook` parameter must be an array whose first value is the same instance of the class, and second value is the name of the function within the class:

```php
$hooks->removeFilter('name', [$my_class, 'uppercase']);
```

To remove an anonymous function, pass the same closure, or the hook ID returned when it was added:

```php
$id = $hooks->addFilter('name', function($name) {
    // ...
});

$hooks->removeFilter('name', $id);
```

<hr />

### removeFilters

**Description:**

Removes all hooks from a given filter, if existing.

**Parameters:**

- `$name` (string): Name of filter

**Returns:**

- (bool): Returns `true` if any hooks existed

**Example:**

```php
$hooks->removeFilters('name');
```

<hr />

### doFilter

**Description:**

Filters value through queued filters in order of priority.

**Parameters:**

- `$name` (string): Name of filter
- `$value` (mixed): Original value to be filtered

**Returns:**

- (mixed): Filtered value

**Throws:**

- `Bayfront\Hooks\HookRecursionException`

**Example:**

```php
echo $hooks->doFilter('name', 'John');
```

## Upgrading from v2

- PHP `8.4` or newer is now required.
- Hooks are now stored per instance instead of being shared by every instance. If your application creates more
than one `Hooks` instance and relies on them sharing hooks, share a single instance instead.
- `destruct` hooks now run once, when the instance they were added to is destroyed. Previously they ran once
for every instance destroyed.
- `always` hooks now receive the name of the event as their first argument, followed by the arguments passed to
`doEvent()` as separate arguments. Previously they received a single array of arguments.
- `addEvent()` and `addFilter()` now return a hook ID (string) instead of `void`.
- A `HookRecursionException` is thrown when an event or filter recurses beyond the maximum depth.
