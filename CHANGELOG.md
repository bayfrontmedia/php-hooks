<!--suppress MarkdownUnresolvedLinkLabel -->
# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

- `Added` for new features.
- `Changed` for changes in existing functionality.
- `Deprecated` for soon-to-be removed features.
- `Removed` for now removed features.
- `Fixed` for any bug fixes.
- `Security` in case of vulnerabilities

## [3.0.1] - 2026.12.06

### Changed

- Updated unit tests

## [3.0.0] - 2026.12.06

### Added

- Added `HooksInterface`.
- Added `HookRecursionException`, thrown when an event or filter recurses beyond a maximum depth,
configurable with the new `$maxDepth` constructor parameter.
- `addEvent()` and `addFilter()` return a hook ID, which can be passed to `removeEvent()` and `removeFilter()`.
This allows anonymous functions to be removed.
- Added `Hooks::EVENT_ALWAYS` and `Hooks::EVENT_DESTRUCT` constants.
- Added PHPUnit tests, PHPStan analysis and a GitHub Actions workflow.

### Changed

- Updated minimum PHP version to `8.4`.
- `Hooks` is now a `final` class.
- Hooks are now stored per instance instead of statically.
- `always` hooks receive the event name as their first argument, followed by the event's arguments.
- Hooks with equal priority are executed in the order they were added.
- Hooks are sorted only when one is added out of priority order, instead of on every `doEvent()` and `doFilter()` call.
- An exception thrown by a `destruct` hook is reported as an `E_USER_WARNING`.

### Removed

- Removed the `bayfrontmedia/php-array-helpers` dependency.

### Fixed

- Fixed `destruct` hooks running once for every `Hooks` instance destroyed.
- Fixed `always` hooks running twice when calling `doEvent('always')`.
- Fixed a `TypeError` when adding or removing static method callables, such as `[MyClass::class, 'method']`.
- Fixed `hasEvent()` and `hasFilter()` returning `true` after the last hook was removed.

## [2.0.1] - 2024.12.23

### Added

- Tested up to PHP v8.4.
- Updated GitHub issue templates

## [2.0.0] - 2023.01.27

### Added

- Added support for PHP 8.

### Changed

- Updated default priority to `10`
- Updated priority to order by `ascending`

## [1.1.0] - 2020.11.03

### Changed

- Removed `EventException` and `FilterException`.

## [1.0.0] - 2020.08.03

### Added

- Initial release.