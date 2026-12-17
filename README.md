# Laravel Log Viewer

[![Laravel 10.x](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com/docs/10.x)
[![Laravel 11.x](https://img.shields.io/badge/Laravel-11.x-red.svg)](https://laravel.com/docs/11.x)
[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)

[![CI](https://github.com/ahinest-labs/laravel-log-viewer/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/ahinest-labs/laravel-log-viewer/actions/workflows/tests.yml)
[![Latest stable version](https://img.shields.io/packagist/v/ahinest/laravel-log-viewer)](https://packagist.org/packages/ahinest/laravel-log-viewer)
[![Total downloads](https://img.shields.io/packagist/dt/ahinest/laravel-log-viewer)](https://packagist.org/packages/ahinest/laravel-log-viewer)
[![MIT License](https://img.shields.io/github/license/ahinest-labs/laravel-log-viewer)](https://github.com/ahinest-labs/laravel-log-viewer/blob/main/LICENSE)

## User guide

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

Laravel Log Viewer lets you inspect application logs in Blade, an Inertia page or a JSON API. Select a file in `storage/logs`, filter its entries and inspect exceptions without opening the file on the server.

<p align="center">
    <img
        src="screenshots/dark-filter.png"
        alt="Laravel Log Viewer"
        width="100%"
    >
</p>

## Features

- Switch between `.log` files and check their size and last modification time.
- Combine level, channel, date and exception filters.
- Read multiline entries, JSON context and the full text of each entry.
- Control reading and clearing separately with Laravel middleware or Spatie Laravel Permission.
- Clear only explicitly authorized files. Clearing is disabled by default.

## Requirements and compatibility

The package requires PHP `>=8.1` and `laravel/framework` `^10.0|^11.0|^12.0|^13.0`. Composer enforces the PHP minimum for each [Laravel release](https://laravel.com/docs/13.x/releases#support-policy). The package adds no PHP extension requirements beyond those of its dependencies.

| Laravel | Minimum PHP | PHP tested in GitHub Actions | PHPUnit in CI |
| --- | --- | --- | --- |
| 10.x | 8.1 | 8.1, 8.2, 8.3 | 10.5 |
| 11.x | 8.2 | 8.2, 8.3, 8.4 | 11.5 |
| 12.x | 8.2 | 8.2, 8.3, 8.4, 8.5 | 11.5 |
| 13.x | 8.3 | 8.3, 8.4, 8.5 | 12.5 |

The table covers the [13 jobs for v1.1.1](https://github.com/ahinest-labs/laravel-log-viewer/actions/runs/49666586103). [PHPUnit](https://phpunit.de/supported-versions.html) and Orchestra Testbench are development tools. Inertia requires `inertiajs/inertia-laravel` in the host application.

**Laravel 10 and 11 no longer receive security fixes.** Composer may block installation. See [Security](#security) for the exceptions used in CI.

## Installation

```bash
composer require ahinest/laravel-log-viewer
```

Laravel discovers `Ahinest\LogViewer\LogViewerServiceProvider` automatically. If your application disables package discovery, register this provider manually. The default Blade view works without publishing any resources.

## Configuration

Publish the configuration to customize the defaults.

```bash
php artisan vendor:publish --tag=logviewer-config
```

Edit the following file. The examples below are entries in its configuration array.

```php
config/logviewer.php
```

### Default log

```php
'default_log' => 'laravel.log',
```

Choose an existing filename in `storage/logs`. The viewer selects it when `log` is omitted and lists it first.

Laravel's `single` and `daily` drivers work without changes to the viewer configuration. Select the actual filename, such as `orders.log` or `payments-2026-12-17.log`. The `channel` filter matches the channel in the entry header, independently of the driver.

### Read middleware

```php
'middleware' => [
    'web',
    'auth',
],
```

To restrict access further, choose one of the following alternatives. The first two use the `permission` and `role` aliases from Spatie Laravel Permission. The third uses Laravel authorization.

```php
'middleware' => [
    'web',
    'auth',
    'permission:view logs',
],
```

```php
'middleware' => [
    'web',
    'auth',
    'role:super-admin',
],
```

```php
'middleware' => [
    'web',
    'auth',
    'can:view logs',
],
```

### Clear middleware

```php
'middleware_clear' => [
    'web',
    'auth',
],
```

The clear route has its own middleware list. It does not inherit the read permissions. For example, require a separate permission to clear logs.

```php
'middleware_clear' => [
    'web',
    'auth',
    'permission:clear logs',
],
```

### Enable clearing

`allow_clear` defaults to `false`. A valid clear request then returns HTTP 403. To enable it, first restrict access to the clear route and then set the following option.

```php
'allow_clear' => true,
```

### Files authorized for clearing

```php
'clearable_logs' => [
    'laravel.log',
],
```

Only listed filenames can be cleared. Use exact names, including the `.log` extension. For an internal symbolic link, authorize both the link name and its target relative to the log directory. This prevents a redirected link from clearing another log. This list does not restrict reading.

### Route prefix

```php
'route' => 'logs',
```

The default prefix gives these paths.

```text
/logs/log-viewer
/logs/clear
```

### Interface

The default configuration reads `env('LOG_VIEWER_UI', 'blade')`. Set `LOG_VIEWER_UI` in your environment or specify a fixed value in the configuration file.

```php
'ui' => 'blade',
```

Choose one of these values.

```php
'blade'
'inertia'
'api'
```

### Blade view

```php
'blade_view' => 'logviewer::index',
```

The viewer uses this view when `ui = blade`.

### Inertia page

```php
'inertia_page' => 'LogViewer/Index',
```

The viewer renders this page when `ui = inertia`.

### Allowed channels

```php
'allowed_channels' => [
    'local',
    'stack',
    'daily',
],
```

Add custom channel names here to accept them as filters.

### Allowed levels

```php
'allowed_levels' => [
    'debug',
    'info',
    'notice',
    'warning',
    'error',
    'critical',
    'alert',
    'emergency',
],
```

The filter accepts the standard Monolog levels in lowercase.

## Usage and examples

Sign in with an account that can read logs. With the default settings, open `/logs/log-viewer`. Blade displays entries from `storage/logs/laravel.log`. An empty or missing default file produces an empty list.

For example, given the following entry in that file, the first two queries below both return the error. The parser reads the first valid JSON object on a separate line after the header as context. The parser marks the entry as an exception if the `exception` key is present and its value is not `null`.

```text
[2026-06-12 10:00:00] local.ERROR: Payment failed
{"exception":"PaymentException"}
```

### Show errors

```http
/logs/log-viewer?level=error
```

### Show errors from the local channel

```http
/logs/log-viewer?channel=local&level=error
```

### Show entries for a date

```http
/logs/log-viewer?date=2026-06-12
```

### Show only entries with exceptions

```http
/logs/log-viewer?has_exception=1
```

### Read another file

Select `test.log` if it exists in `storage/logs`.

```http
/logs/log-viewer?log=test.log
```

## Customization

### Blade

Publish the Blade views to `resources/views/vendor/logviewer` to customize the default template.

```bash
php artisan vendor:publish --tag=logviewer-views
```

### Inertia and Vue

Install `inertiajs/inertia-laravel` and configure Inertia in your application. The Inertia renderer returns HTTP 500 if the PHP adapter is missing. To use the Vue 3 example, publish it to `resources/js/Pages/LogViewer/Index.vue`.

```bash
php artisan vendor:publish --tag=logviewer-vue
```

The published page is a **reference implementation**. Adapt the main layout, UI components, design system and Tailwind/Shadcn styles to your application. Check the `@inertiajs/vue3` imports, the `route()` helper and the channel and level lists before building your assets. Compare published files with the package when upgrading to preserve your changes.

The screenshots show a customized interface. The bundled Blade view displays the log entries as text.

<p align="center">
    <img
        src="screenshots/index.png"
        alt="Laravel Log Viewer"
        width="100%"
    >
</p>

<p align="center">
    <img
        src="screenshots/errores.png"
        alt="Laravel Log Viewer"
        width="100%"
    >
</p>

<p align="center">
    <img
        src="screenshots/show-error.png"
        alt="Laravel Log Viewer"
        width="100%"
    >
</p>

### Spatie Laravel Permission

If the application uses Spatie Laravel Permission, register its middleware aliases and configure separate permissions.

```php
'middleware' => [
    'web',
    'auth',
    'permission:view logs',
],

'middleware_clear' => [
    'web',
    'auth',
    'permission:clear logs',
],
```

Create the permissions once and assign them to the appropriate users or roles.

```php
use Spatie\Permission\Models\Permission;

Permission::create([
    'name' => 'view logs',
]);

Permission::create([
    'name' => 'clear logs',
]);
```

## API and routes

### Log viewer

```http
GET /logs/log-viewer
```

The `log.index` route uses `middleware`. In API mode, a successful request returns HTTP 200 with a JSON object. Blade and Inertia receive the same four fields as view data or page props.

| Field | Contents |
| --- | --- |
| `logs` | Matching entries in file order. Each has `date`, `channel`, `level`, `message`, `context`, `hasException` and `fullText`. |
| `availableLogs` | Files with `name`, `size` in bytes, `size_human` and `modified_at`. |
| `selectedLog` | Requested filename or `default_log`. |
| `currentFilters` | `log`, `level`, `channel`, `date` and `has_exception` from the request. Omitted filters are `null`. |

Send `Accept: application/json` on GET for JSON authentication and validation errors. The package only forces this header on DELETE in API mode.

### Available filters

Combine query parameters with `&`. Entries must match all supplied filters.

#### File

```http
?log=laravel.log
```

#### Level

```http
?level=error
```

#### Channel

```http
?channel=local
```

#### Date

Use `Y-m-d` to match the beginning of the log timestamp.

```http
?date=2026-06-12
```

#### Exception

Use `1` for entries with exceptions, `0` for entries without them, or omit the parameter to include both.

```http
?has_exception=1
```

### Clear a log

```http
DELETE /logs/clear
```

The `log.clear` route uses `middleware_clear`. Send the required filename in the request body. With the default `web` middleware, include the session cookie and a valid CSRF token even in API mode.

```json
{
    "log": "laravel.log"
}
```

Clearing permanently empties the selected file and leaves it in place. In `ui = api`, the route sets `Accept: application/json` before authentication and validation, even if the client omits the header.

| HTTP status | Result in API mode |
| --- | --- |
| `204 No Content` | The file was cleared. No body, redirect, `Location` header or session status message. |
| `401` | Authentication failed. Laravel returns a JSON error. |
| `403` | Access denied, clearing disabled or validated filename absent from `clearable_logs`. |
| `422` | JSON validation error. The `log` field is missing or the filename is absent from the list of detected files, for example when the file does not exist. |
| `500` | The file is not writable or the write failed. |

After successful clearing, Blade and Inertia redirect to `log.index` and store a message under the `status` session key. If a standard Blade form fails validation, Laravel redirects back with the errors in the session.

## Architecture

| Component | Responsibility |
| --- | --- |
| `LogViewerServiceProvider` | Registers services, configuration, routes, views and publishable resources. |
| `LogViewerController` | Coordinates HTTP requests, actions and responses. |
| `FilterLogsRequest`, `ClearLogRequest` | Validate filters and filenames before invoking actions. |
| `LogFilters`, `LogEntry` | Carry the selected filters and parsed entry data as DTOs. |
| `ReadLogsAction` | Reads the selected file and applies the filters in memory. |
| `ClearLogAction` | Checks clearing rules and empties the file. |
| `LogFileService` | Lists files, collects metadata and builds file paths. |
| `LogParserService` | Splits multiline entries and extracts messages, JSON context and exceptions. |
| `RendererFactory` | Selects `BladeRenderer`, `InertiaRenderer` or `ApiRenderer` for the configured interface. |

## Testing

From the repository root, for example with PHP 8.3 and Laravel 13, install the development dependencies and run PHPUnit.

```bash
composer install
php vendor/bin/phpunit tests
```

The tests use a temporary directory per case and an in-memory cache. They cover reading, filtering, all three interfaces, permissions and clearing without using the application's logs.

## Security

- Restrict both routes to trusted users. The default `auth` middleware requires sign-in. Add authorization rules to limit access by role or permission. Entries include the full log text and may expose sensitive data.
- Supply a filename such as `laravel.log`, without a leading dot, directory, drive prefix, colon or control characters. `LogFileService::path()` can return a path for a valid name before the file exists. It grants no access. Both routes validate explicit names against the current list. Direct reads of missing files return no entries and clearing never creates them.
- If the directory is absent or unreadable, the file list is empty. If a log disappears or a different regular file replaces it at the same path during opening, the viewer discards that read. Refresh to read the current file. Clearing stops if the file changes during opening. Other I/O errors and unexpected identity changes still raise errors.
- The directory `storage/logs` may point to another volume. A symbolic link inside it must resolve to a regular `.log` file under the same real directory. Broken links, external targets, directories and files with multiple hard links are excluded. The latter can have another name outside the authorized directory.
- Clearing requires read and write access. The service opens the existing file without truncating it, compares the device and inode of the open handle with the file on disk and then truncates that handle. Keep the directory, its parents and links under trusted control. PHP cannot make path resolution and opening atomic across platforms, and the viewer excludes files whose filesystem reports an inode of zero.
- The parser loads the entire file into memory before filtering. Rotate large logs to limit memory use.
- Only the Laravel 10 and 11 CI jobs allow specific advisory IDs for `laravel/framework` during dependency resolution. Laravel 10 also requires exceptions for `nesbot/carbon`. These advisories remain visible in audits. Passing tests do not establish that these versions are free of vulnerabilities. Prefer a [release with security support](https://laravel.com/docs/13.x/releases#support-policy).
- Report suspected vulnerabilities privately to the [package author](mailto:devvillegas@proton.me). Remove credentials and sensitive log data from examples.

## Roadmap

Planned features include pagination, text search, log downloads, automatic channel detection, improved support for rotated logs, statistics by level, richer JSON context display and entry export. These features are outside the scope of v1.1.1.

## Changelog

[Release history](CHANGELOG.md)

## License

[MIT](LICENSE)
