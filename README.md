## PHP hooks

An easy to use hooks library for managing events and filters.

- [License](#license)
- [Author](#author)
- [Requirements](#requirements)
- [Installation](#installation)
- [Tests](#tests)
- [Usage](#usage)

## License

This project is open source and available under the [MIT License](LICENSE).

## Author

<img src="https://cdn1.onbayfront.com/bfm/brand/bfm-logo.svg" alt="Bayfront Media" width="250" />

- [Bayfront Media homepage](https://www.bayfrontmedia.com?utm_source=github&amp;utm_medium=direct)
- [Bayfront Media GitHub](https://github.com/bayfrontmedia)

## Requirements

- PHP `^8.0` (Tested up to `8.5`)

## Installation

```shell
composer require bayfrontmedia/php-hooks
```

## Tests

```shell
composer install
composer test
composer analyse
```

## Usage

### Start using hooks

```php
use Bayfront\Hooks\Hooks;

$hooks = new Hooks();
```

Hooks are stored statically, so they are shared by all `Hooks` instances.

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

**NOTE:** Anonymous functions can only be removed with `removeEvent()` by passing the same closure instance, 
so use them carefully.

**Parameters:**

- `$name` (string): Name of event
- `$function` (callable)
- `$priority = 10` (int): Hooks will be executed by order of priority in ascending order
(lower numbers = earlier execution). Hooks with equal priority are executed in the order they were added.

Reserved names (also available as the `Hooks::EVENT_ALWAYS` and `Hooks::EVENT_DESTRUCT` constants):

- `always`: These hooks will always be executed whenever `doEvent()` is called, regardless of the name,
before the hooks of the named event. They receive an array of the arguments passed to `doEvent()`.
- `destruct`: These hooks will be executed once the last `Hooks` instance is destroyed 
  (typically when the script terminates).

**Returns:**

- (void)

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

Use variables from outside scope

```php
$prefix = 'My name is ';

$hooks->addEvent('name', function($name) use ($prefix) {

    echo $prefix . $name;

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

- (array)

**Example:**

```php
print_r($hooks->getEvents()); // Returns all hooks for all events

print_r($hooks->getEvents('name')); // Returns all hooks for "name" event
```

<hr />

### removeEvent

**Description:**

Removes hook from a given event, if existing. 

**NOTE:** Hooks using anonymous functions can only be removed by passing the same closure instance.

**Parameters:**

- `$name` (string): Name of event
- `$function` (callable): Hook to remove

**Returns:**

- (bool): Returns `true` if the hook existed

**Example:**

```php
$hooks->removeEvent('name', 'my_name');
```

To remove a hook for a function from within a class scope, the `$function` parameter must be an array whose first value 
is an instance of the class, and second value is the name of the function within the class:

```php
$hooks->removeEvent('name', [$my_class, 'my_name']);
```

Static methods can be removed using either `[MyClass::class, 'my_name']` or `'MyClass::my_name'`, 
regardless of which was used to add the hook.

<hr />

### removeEvents

**Description:**

Removes all hooks from a given event, if existing. 

**Parameters:**

- `$name` (string): Name of event

**Returns:**

- (bool): Returns `true` if the hook existed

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
- `...$arg` (mixed): Optional additional argument(s) to be passed to the functions hooked to the event

**Returns:**

- (void)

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
(lower numbers = earlier execution). Filters with equal priority are executed in the order they were added.

**Returns:**

- (void)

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

- (array)

**Example:**

```php
print_r($hooks->getFilters()); // Returns all hooks for all filters

print_r($hooks->getFilters('name')); // Returns all hooks for "name" filter
```

<hr />

### removeFilter

**Description:**

Removes hook from a given filter, if existing. 

**NOTE:** Hooks using anonymous functions can only be removed by passing the same closure instance.

**Parameters:**

- `$name` (string): Name of filter
- `$function` (callable): Hook to remove

**Returns:**

- (bool): Returns `true` if the hook existed

**Example:**

```php
$hooks->removeFilter('name', 'uppercase');
```

To remove a hook for a function from within a class scope, the `$function` parameter must be an array whose first value 
is an instance of the class, and second value is the name of the function within the class:

```php
$hooks->removeFilter('name', [$my_class, 'uppercase']);
```

Static methods can be removed using either `[MyClass::class, 'uppercase']` or `'MyClass::uppercase'`, 
regardless of which was used to add the hook.

<hr />

### removeFilters

**Description:**

Removes all hooks from a given filter, if existing.

**Parameters:**

- `$name` (string): Name of filter

**Returns:**

- (bool): Returns `true` if the hook existed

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

**Example:**

```php
echo $hooks->doFilter('name', 'John');
```