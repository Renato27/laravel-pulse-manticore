<?php

namespace RmDev\PulseManticore\Recorders;

use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Pulse\Events\SharedBeat;
use Laravel\Pulse\Pulse;

class ManticoreRecorder
{
    public string $listen = SharedBeat::class;

    public function __construct(
        protected Pulse $pulse,
        protected Repository $config
    ) {}

    public function record(SharedBeat $event): void
    {
        if ($event->time->second % 15 !== 0) {
            return;
        }

        $config = $this->getConfig();

        try {
            $status = $this->fetchStatus($config);
            $tables = $this->fetchTables($config);
        } catch (\Throwable $e) {
            $this->pulse->set('manticore_status', 'result', json_encode([
                'connected' => false,
                'error'     => $e->getMessage(),
            ]), $event->time);
            return;
        }

        // --- QPS ---
        $totalQueries = (int) ($status['command_search'] ?? 0)
            + (int) ($status['command_insert'] ?? 0)
            + (int) ($status['command_update'] ?? 0)
            + (int) ($status['command_delete'] ?? 0);

        $cacheKey = 'pulse_manticore_last_queries';
        $last     = Cache::get($cacheKey);
        $qps      = 0;

        if ($last !== null) {
            $delta   = max(0, $totalQueries - $last['count']);
            $seconds = max(1, $event->time->diffInSeconds($last['time']));
            $qps     = round($delta / $seconds, 2);
        }

        Cache::put($cacheKey, [
            'count' => $totalQueries,
            'time'  => $event->time,
        ], now()->addMinutes(5));

        $queryWall    = (float) ($status['query_wall'] ?? 0);
        $avgLatencyMs = $totalQueries > 0
            ? round(($queryWall / $totalQueries) * 1000, 2)
            : 0;

        $connections = (int) ($status['workers_active'] ?? $status['connections'] ?? 0);
        $memBytes    = (int) ($status['mem_used'] ?? $status['mem_resident'] ?? 0);
        $memUsedMb   = round($memBytes / 1024 / 1024, 2);

        $allTableStats = $this->fetchAllTableStats($config, $tables);

        $tablesWithStats = array_map(function ($table) use ($allTableStats) {
            $stats = $allTableStats[$table['name']] ?? [];

            // QPM: tenta 1min, fallback para 5min se não tiver queries na janela
            $qpm = $this->parseQueryTime($stats['query_time_1min'] ?? null);
            if ($qpm['queries'] === 0) {
                $qpm = $this->parseQueryTime($stats['query_time_5min'] ?? null);
            }

            return [
                'name'           => $table['name'],
                'type'           => $table['type'],
                'searches'       => (int) ($stats['command_search'] ?? 0),
                'latency_avg_ms' => $this->parseStatMs($stats['search_stats_ms_avg'] ?? null),
                'latency_p95_ms' => $this->parseStatMs($stats['search_stats_ms_pct95'] ?? null),
                'latency_p99_ms' => $this->parseStatMs($stats['search_stats_ms_pct99'] ?? null),
                'qpm'            => $qpm,
            ];
        }, $tables);

        usort($tablesWithStats, fn($a, $b) => $b['searches'] <=> $a['searches']);

        $this->pulse->set('manticore_status', 'result', json_encode([
            'connected'   => true,
            'uptime'      => (int) ($status['uptime'] ?? 0),
            'qps'         => $qps,
            'latency_ms'  => $avgLatencyMs,
            'connections' => $connections,
            'memory_mb'   => $memUsedMb,
            'tables'      => $tablesWithStats,
            'commands'    => [
                'searches' => (int) ($status['command_search'] ?? 0),
                'inserts'  => (int) ($status['command_insert'] ?? 0),
                'updates'  => (int) ($status['command_update'] ?? 0),
                'deletes'  => (int) ($status['command_delete'] ?? 0),
            ],
        ]), $event->time);
    }

    // -------------------------------------------------------------------------

    protected function fetchStatus(array $config): array
    {
        $rows = $this->runSql($config, 'SHOW STATUS');
        return array_column($rows, 'Value', 'Counter');
    }

    protected function fetchTables(array $config): array
    {
        $rows    = $this->runSql($config, 'SHOW TABLES');
        $filters = $config['tables'] ?? [];

        $onlyPrefixes   = $filters['only_prefixes'] ?? [];
        $onlySuffixes   = $filters['only_suffixes'] ?? [];
        $exceptPrefixes = $filters['except_prefixes'] ?? [];
        $exceptSuffixes = $filters['except_suffixes'] ?? [];
        $exceptContains = $filters['except_contains'] ?? [];
        $onlyTypes      = $filters['only_types'] ?? [];

        $tables = [];

        foreach ($rows as $row) {
            $name = $row['Table'] ?? $row['Index'] ?? '?';
            $type = strtolower($row['Type'] ?? '');

            if ($onlyTypes && !in_array($type, $onlyTypes, true)) {
                continue;
            }

            if ($onlyPrefixes) {
                $matched = false;
                foreach ($onlyPrefixes as $prefix) {
                    if (str_starts_with($name, $prefix)) { $matched = true; break; }
                }
                if (!$matched) continue;
            }

            if ($onlySuffixes) {
                $matched = false;
                foreach ($onlySuffixes as $suffix) {
                    if (str_ends_with($name, $suffix)) { $matched = true; break; }
                }
                if (!$matched) continue;
            }

            foreach ($exceptPrefixes as $prefix) {
                if (str_starts_with($name, $prefix)) continue 2;
            }
            foreach ($exceptSuffixes as $suffix) {
                if (str_ends_with($name, $suffix)) continue 2;
            }
            foreach ($exceptContains as $substring) {
                if (str_contains($name, $substring)) continue 2;
            }

            $tables[] = ['name' => $name, 'type' => $type];
        }

        return $tables;
    }

    protected function fetchAllTableStats(array $config, array $tables): array
    {
        if (empty($tables)) {
            return [];
        }

        $host = rtrim($config['host'] ?? 'http://localhost', '/');
        $port = $config['http_port'] ?? 9308;
        $url  = "{$host}:{$port}/sql?mode=raw";

       try {
            $responses = Http::pool(function ($pool) use ($url, $tables) {
                foreach ($tables as $table) {
                    $pool->as($table['name'])
                        ->timeout(2)
                        ->withBody("SHOW TABLE {$table['name']} STATUS", 'text/plain')
                        ->post($url);
                }
            });
        } catch (\Throwable $th) {
            return [];
        }

        $result = [];

        foreach ($tables as $table) {
            $name = $table['name'];
            try {
                $body          = $responses[$name]->json();
                $rows          = $body['data'] ?? ($body[0]['data'] ?? []);
                $result[$name] = array_column($rows, 'Value', 'Variable_name');
            } catch (\Throwable) {
                $result[$name] = [];
            }
        }

        return $result;
    }

    protected function parseStatMs(?string $value): float
    {
        if (!$value) return 0.0;

        foreach (explode(' ', trim($value)) as $part) {
            if ($part !== 'N/A' && is_numeric($part)) {
                return round((float) $part, 2);
            }
        }

        return 0.0;
    }

    protected function parseQueryTime(?string $value): array
    {
        $empty = ['queries' => 0, 'avg_ms' => 0, 'max_ms' => 0];

        if (!$value) return $empty;

        $decoded = json_decode($value, true);

        if (!$decoded || ($decoded['queries'] ?? 0) === 0) return $empty;

        return [
            'queries' => (int)   ($decoded['queries'] ?? 0),
            'avg_ms'  => round((float) ($decoded['avg_sec'] ?? 0) * 1000, 2),
            'max_ms'  => round((float) ($decoded['max_sec'] ?? 0) * 1000, 2),
        ];
    }

    protected function runSql(array $config, string $query, int $timeout = 5): array
    {
        $host = rtrim($config['host'] ?? 'http://localhost', '/');
        $port = $config['http_port'] ?? 9308;
        $url  = "{$host}:{$port}/sql?mode=raw";

        $response = Http::timeout($timeout)
            ->withBody($query, 'text/plain')
            ->post($url);

        if ($response->failed()) {
            throw new \RuntimeException("Manticore HTTP {$response->status()} on: {$query}");
        }

        $body = $response->json();

        return $body['data'] ?? ($body[0]['data'] ?? []);
    }

    protected function getConfig(): array
    {
        $recorders = $this->config->get('pulse.recorders', []);
        return $recorders[static::class] ?? [];
    }
}