<?php

namespace App\common\Services;

use App\common\Models\DatabaseAuditEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class DatabaseAudit
{
    public const OPERATIONS = ['INSERT' => '创建', 'UPDATE' => '更新', 'DELETE' => '删除'];

    /** @return list<string> */
    public function sources(): array
    {
        $sources = DB::table('pg_catalog.pg_inherits as partition')
            ->join('pg_catalog.pg_class as child', 'child.oid', '=', 'partition.inhrelid')
            ->whereRaw("partition.inhparent = 'public.heji_database_audit'::regclass")
            ->whereRaw("child.relnamespace = 'heji_audit'::regnamespace")
            ->orderBy('child.relname')
            ->pluck('child.relname')
            ->map(static fn (mixed $source): string => (string) $source)
            ->all();

        return array_values($sources);
    }

    /** @param array{source?: string|null, operation?: string|null} $filter
     * @return Builder<DatabaseAuditEntry>
     */
    public function filtered(array $filter): Builder
    {
        return DatabaseAuditEntry::query()
            ->when($filter['source'] ?? null, fn (Builder $query, string $source) => $query->where('source_table', $source))
            ->when($filter['operation'] ?? null, fn (Builder $query, string $operation) => $query->where('operation', $operation));
    }

    /**
     * @param  array{source?: string|null, operation?: string|null, scope: string, ids?: list<int|string>, upper?: int|string}  $selection
     * @return Builder<DatabaseAuditEntry>
     */
    public function selected(array $selection): Builder
    {
        $query = $this->filtered($selection);

        return $selection['scope'] === 'selected'
            ? $query->whereIntegerInRaw('id', $selection['ids'] ?? [])
            : $query->where('id', '<=', $selection['upper'] ?? 0);
    }

    /** @param array{source?: string|null, operation?: string|null, scope: string, ids?: list<int|string>, upper?: int|string} $selection */
    public function purge(string $nonce, int $actor, array $selection): ?int
    {
        return DB::transaction(function () use ($nonce, $actor, $selection): ?int {
            $receipts = DB::table('heji_database_audit_purges');
            $created = $receipts->insertOrIgnore([
                'id' => $nonce,
                'actor_id' => $actor,
                'source_table' => $selection['source'] ?? null,
                'operation' => $selection['operation'] ?? null,
                'scope' => $selection['scope'],
                'selection' => json_encode($selection, JSON_THROW_ON_ERROR),
            ]);

            if ($created === 0) {
                return null;
            }

            $count = $this->selected($selection)->delete();
            $receipts->where('id', $nonce)->update(['deleted_count' => $count]);

            return $count;
        }, attempts: 3);
    }
}
