<?php

namespace Tests\Concerns;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Records which database rows an operation adds, changes and removes, table by table.
 *
 *     [$response, $changes] = $this->operation('Register landlord', 'guest', fn () => $this->post(...));
 *     $this->assertChanges(['registrations' => '+1'], $changes);
 *
 * Each operation runs at its own frozen minute, so "changed" means rows whose updated_at is exactly
 * that moment, and setup writes are never counted. Every result is appended to
 * storage/logs/ops-data/<file>.jsonl for the written report.
 */
trait RecordsDataChanges
{
    /** Tables that change on almost every request and say nothing about the operation. */
    protected array $ignoredTables = [
        'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'migrations',
        'telescope_entries', 'telescope_entries_tags', 'telescope_monitoring', 'pulse_entries',
        'pulse_aggregates', 'pulse_values',
    ];

    private static ?array $tableColumns = null;

    private static int $operationMinute = 0;

    private static ?Carbon $operationBase = null;

    /**
     * @return array{0: TestResponse|mixed, 1: array<string, string>}
     */
    protected function operation(string $name, string $role, callable $run): array
    {
        // Real time plus a day: later than any existing row, so an operation's writes are the only rows
        // stamped with its own minute.
        self::$operationBase ??= Carbon::createFromTimestamp(time(), date_default_timezone_get())->startOfMinute()->addDay();
        // Work deferred by setup code (after-response notifications) runs now, not inside the operation.
        $this->app->terminate();

        $at = self::$operationBase->copy()->addMinutes(++self::$operationMinute);
        Carbon::setTestNow($at);

        $before = $this->dataSnapshot();
        $result = $run();
        $changes = $this->dataChanges($before, $at);

        $status = $result instanceof TestResponse ? $result->getStatusCode() : null;
        $this->writeOperationRecord([
            'test' => static::class.'::'.$this->name(),
            'operation' => $name,
            'role' => $role,
            'status' => $status,
            'redirect' => $result instanceof TestResponse && $result->isRedirect() ? $result->headers->get('Location') : null,
            'changes' => $changes,
        ]);

        return [$result, $changes];
    }

    /**
     * Exact match: every expected table changed as stated and no other table changed.
     * Values are '+N' added, '~N' changed, '-N' removed, combined like '+1 ~2'. '*' means "changed, any amount".
     */
    protected function assertChanges(array $expected, array $actual, string $message = ''): void
    {
        $normalised = [];
        foreach ($expected as $table => $change) {
            $normalised[$table] = $change === '*' ? ($actual[$table] ?? '(none)') : $change;
        }
        ksort($normalised);
        ksort($actual);

        $this->assertSame($normalised, $actual, trim($message."\nData changes differ from expected."));
    }

    protected function assertNoDataChanged(array $actual, string $message = ''): void
    {
        $this->assertSame([], $actual, trim($message."\nThe operation should not have changed any data."));
    }

    /**
     * @return array<string, array{count: int, max_id: int|null, max_updated: string|null}>
     */
    protected function dataSnapshot(): array
    {
        $columns = $this->tableColumns();
        $parts = [];
        foreach ($columns as $table => $has) {
            $parts[] = 'select '.DB::getPdo()->quote($table).' as t, count(*) as c, '
                .($has['id'] ? 'max(`id`)' : 'null').' as m, '
                .($has['updated_at'] ? 'max(`updated_at`)' : 'null').' as u from `'.$table.'`';
        }

        $snapshot = [];
        foreach (array_chunk($parts, 60) as $chunk) {
            foreach (DB::select(implode(' union all ', $chunk)) as $row) {
                $snapshot[$row->t] = ['count' => (int) $row->c, 'max_id' => $row->m !== null ? (int) $row->m : null, 'max_updated' => $row->u];
            }
        }

        return $snapshot;
    }

    /**
     * @return array<string, string>
     */
    protected function dataChanges(array $before, Carbon $since): array
    {
        $after = $this->dataSnapshot();
        // Stored timestamps are in the app timezone, as Eloquent writes them.
        $stamp = $since->copy()->setTimezone(date_default_timezone_get())->toDateTimeString();
        $columns = $this->tableColumns();
        $changes = [];

        foreach ($after as $table => $now) {
            $was = $before[$table] ?? ['count' => 0, 'max_id' => null, 'max_updated' => null];
            $has = $columns[$table];

            if ($has['id']) {
                $added = $now['max_id'] !== null && $now['max_id'] > (int) $was['max_id']
                    ? DB::table($table)->where('id', '>', (int) $was['max_id'])->count()
                    : 0;
            } else {
                $added = max(0, $now['count'] - $was['count']);
            }
            $removed = max(0, $was['count'] + $added - $now['count']);

            $updated = 0;
            if ($has['updated_at'] && $now['max_updated'] !== null && $now['max_updated'] >= $stamp) {
                // Time is frozen for the operation, so its writes carry exactly this timestamp.
                $query = DB::table($table)->where('updated_at', $stamp);
                if ($has['id']) {
                    $query->where('id', '<=', (int) $was['max_id']);
                    $updated = $query->count();
                } elseif ($added === 0) {
                    $updated = $query->count();
                }
            }

            $label = trim(($added ? '+'.$added.' ' : '').($updated ? '~'.$updated.' ' : '').($removed ? '-'.$removed : ''));
            if ($label !== '') {
                $changes[$table] = $label;
            }
        }

        ksort($changes);

        return $changes;
    }

    /**
     * "id" counts only when it is a number: tables keyed by UUID are compared by row count.
     *
     * @return array<string, array{id: bool, updated_at: bool}>
     */
    private function tableColumns(): array
    {
        if (self::$tableColumns !== null) {
            return self::$tableColumns;
        }

        $rows = DB::select(
            "select t.table_name as t,
                    sum(c.column_name = 'id' and c.data_type in ('int', 'bigint', 'mediumint', 'smallint', 'tinyint')) as has_id,
                    sum(c.column_name = 'updated_at') as has_updated
               from information_schema.tables t
               join information_schema.columns c on c.table_schema = t.table_schema and c.table_name = t.table_name
              where t.table_schema = database() and t.table_type = 'BASE TABLE'
              group by t.table_name"
        );

        $tables = [];
        foreach ($rows as $row) {
            if (in_array($row->t, $this->ignoredTables, true)) {
                continue;
            }
            $tables[$row->t] = ['id' => (bool) $row->has_id, 'updated_at' => (bool) $row->has_updated];
        }

        return self::$tableColumns = $tables;
    }

    private function writeOperationRecord(array $record): void
    {
        $dir = storage_path('logs/ops-data');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $file = property_exists($this, 'opsReportFile') ? $this->opsReportFile : class_basename(static::class);
        file_put_contents($dir.'/'.$file.'.jsonl', json_encode($record, JSON_UNESCAPED_SLASHES).PHP_EOL, FILE_APPEND);
    }
}
