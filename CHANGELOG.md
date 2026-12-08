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

## [2.1.0] - 2026.12.08

### Added

- Added `Hooks::EVENT_ALWAYS` and `Hooks::EVENT_DESTRUCT` constants.
- Added PHPUnit tests, PHPStan analysis and a GitHub Actions workflow.
- Tested up to PHP v8.5.

### Changed

- Hooks with equal priority are executed in the order they were added.
- Hooks are sorted only after they have changed, instead of on every `doEvent()` and `doFilter()` call.
- Static methods can be removed using either `[MyClass::class, 'method']` or `'MyClass::method'`,
regardless of which was used to add the hook.

### Removed

- Removed the `bayfrontmedia/php-array-helpers` dependency.

### Fixed

- Fixed `destruct` hooks running once for every `Hooks` instance destroyed. 
  They now run once the last instance is destroyed.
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