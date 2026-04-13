# Pulse Manticore

Manticore Search monitoring card for [Laravel Pulse](https://pulse.laravel.com).

## Metrics

- QPS (queries per second)
- Average query latency
- Active connections
- Memory usage
- Uptime
- Command breakdown (searches, inserts, updates, deletes)
- Table list with type

## Installation

### Via Packagist

```bash
composer require rmdev/pulse-manticore
```

### Via local path (development)

Add to your Laravel project's `composer.json`:

```json
"repositories": [
    {
        "type": "path",
        "url": "../pulse-manticore"
    }
],
"require": {
    "rmdev/pulse-manticore": "*"
}
```

```bash
composer require rmdev/pulse-manticore
```

## Configuration

Add the recorder to `config/pulse.php`:

```php
use RmDev\PulseManticore\Recorders\ManticoreRecorder;

'recorders' => [
    ManticoreRecorder::class => [
        'host'      => env('MANTICORE_HOST', 'http://localhost'),
        'http_port' => env('MANTICORE_HTTP_PORT', 9308),
        'tables'    => [
            'only_prefixes'   => [],
            'except_prefixes' => [],
            'except_contains' => [],
            'except_suffixes' => [],
            'only_types'      => [],
        ],
    ],
],
```

Add to your `.env`:

```env
MANTICORE_HOST=http://manticore
MANTICORE_HTTP_PORT=9308
```

### Table filters

All filters default to `[]` (no filtering). Filters are applied in this order:

| Filter | Type | Description |
|---|---|---|
| `only_prefixes` | `string[]` | Include only tables whose name starts with one of the given prefixes |
| `only_suffixes` | `string[]` | Include only tables whose name ends with one of the given suffixes |
| `except_prefixes` | `string[]` | Exclude tables whose name starts with one of the given prefixes |
| `except_contains` | `string[]` | Exclude tables whose name contains one of the given substrings |
| `except_suffixes` | `string[]` | Exclude tables whose name ends with one of the given suffixes |
| `only_types` | `string[]` | Include only tables of the given types (`local`, `distributed`, `rt`) |

**Examples:**

```php
// Show only distributed tables, excluding test and staging tables
'tables' => [
    'only_types'      => ['distributed'],
    'except_suffixes' => ['test', 'staging'],
],

// Show only tables with a specific prefix, excluding historic data tables
'tables' => [
    'only_prefixes'   => ['orders', 'products'],
    'except_contains' => ['historic', 'archive'],
],

// Exclude all test and temporary tables regardless of prefix
'tables' => [
    'except_suffixes' => ['test'],
    'except_contains' => ['tmp', 'temp'],
],
```

## Dashboard

Publish the Pulse dashboard if you haven't already:

```bash
php artisan vendor:publish --tag=pulse-dashboard
```

Add the card to `resources/views/vendor/pulse/dashboard.blade.php`:

```blade
<livewire:pulse.manticore-card cols="4" />
```

## Publishing views

To customize the card view:

```bash
php artisan vendor:publish --tag=pulse-manticore-views
```

## Requirements

- PHP 8.2+
- Laravel 11 or 12
- Laravel Pulse ^1.0
- Livewire ^3.0
- Manticore Search with HTTP API enabled (port 9308 by default)