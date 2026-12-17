# Laravel Log Viewer — Changelog

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## [1.1.1] - 2026-12-15

### Fixed

- Clearing a log in API mode now returns HTTP 204 with no body or redirect. The clear route requests JSON authentication and validation errors even when the client omits the `Accept` header.

## [1.1.0] - 2026-12-15

### Added

- Support for Laravel 13 with PHP 8.3 or later, while retaining support for Laravel 10, 11 and 12.
- Tests using temporary files for reading, filtering, multiline entries, file listing, path validation, authorization and clearing.
- GitHub Actions runs PHPUnit on the Laravel and PHP combinations listed in the [README](README.md#requirements-and-compatibility).

### Fixed

- Corrected the installation command and the link to the tests.

## [1.0.0] - 2026-06-13

### Added

- Support for Laravel 10, 11 and 12 with automatic package discovery.
- Blade, Inertia and API interfaces.
- Reading and selection of multiple log files.
- Filters by level, channel, date and presence of exceptions.
- JSON context and exception detection.
- Configurable middleware and support for Spatie Laravel Permission.
- Log clearing with configurable permissions.
- Publishing of configuration, Blade views and Vue/Inertia components.

### Security

- Validation of log file access.
- An explicit list of files authorized for clearing.
- Route protection through middleware.
