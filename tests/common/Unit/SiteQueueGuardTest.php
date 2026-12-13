<?php

use App\common\Foundation\SiteProfile;
use App\common\Foundation\SiteQueueGuard;
use Illuminate\Support\Arr;

function hejiQueueGuardFixture(string $identity = 'heji_shop'): array
{
    return [
        'default' => 'redis',
        'connections' => [
            'redis' => [
                'driver' => 'redis', 'connection' => 'default', 'queue' => $identity,
                'retry_after' => 90, 'block_for' => null, 'after_commit' => true,
            ],
            'sync' => ['driver' => 'sync'],
        ],
        'failed' => ['driver' => 'database-uuids', 'database' => 'pgsql', 'table' => 'failed_jobs'],
        'batching' => ['database' => 'pgsql', 'table' => 'job_batches'],
    ];
}

it('accepts the exact queue identity for each site', function (string $profile, string $identity) {
    expect(fn () => SiteQueueGuard::assertSafe(SiteProfile::from($profile), hejiQueueGuardFixture($identity)))
        ->not->toThrow(RuntimeException::class);
})->with([
    ['shop', 'heji_shop'],
    ['shop.dev', 'heji_shop_dev'],
    ['stock', 'heji_stock'],
    ['stock.dev', 'heji_stock_dev'],
    ['recipe', 'heji_recipe'],
    ['recipe.dev', 'heji_recipe_dev'],
]);

it('rejects unsafe or malformed queue settings', function (string $path, mixed $value) {
    $queue = hejiQueueGuardFixture();
    data_set($queue, $path, $value);

    expect(fn () => SiteQueueGuard::assertSafe(SiteProfile::Shop, $queue))
        ->toThrow(RuntimeException::class, 'Site queue configuration mismatch. Bootstrap stopped.');
})->with([
    'sync default' => ['default', 'sync'],
    'database default' => ['default', 'database'],
    'null default' => ['default', null],
    'malformed connections' => ['connections', false],
    'malformed redis' => ['connections.redis', null],
    'wrong driver' => ['connections.redis.driver', 'database'],
    'cache connection' => ['connections.redis.connection', 'cache'],
    'other site queue' => ['connections.redis.queue', 'heji_stock'],
    'development queue' => ['connections.redis.queue', 'heji_shop_dev'],
    'empty queue' => ['connections.redis.queue', ''],
    'short retry' => ['connections.redis.retry_after', 60],
    'long retry' => ['connections.redis.retry_after', 120],
    'string retry' => ['connections.redis.retry_after', '90'],
    'blocking forever' => ['connections.redis.block_for', 0],
    'blocking with timeout' => ['connections.redis.block_for', 5],
    'disabled after commit' => ['connections.redis.after_commit', false],
    'string after commit' => ['connections.redis.after_commit', 'true'],
    'extra Redis setting' => ['connections.redis.migration_batch_size', 100],
    'invalid failed config' => ['failed', false],
    'disabled failed driver' => ['failed.driver', 'null'],
    'failed database' => ['failed.database', 'sqlite'],
    'failed table' => ['failed.table', 'foreign_jobs'],
    'extra failed field' => ['failed.prefix', 'foreign'],
    'invalid batch config' => ['batching', null],
    'batch database' => ['batching.database', 'sqlite'],
    'batch table' => ['batching.table', 'foreign_batches'],
    'extra batch field' => ['batching.prefix', 'foreign'],
]);

it('rejects missing queue configuration fields including explicit null fields', function (string $path) {
    $queue = hejiQueueGuardFixture();
    Arr::forget($queue, $path);

    expect(fn () => SiteQueueGuard::assertSafe(SiteProfile::Shop, $queue))
        ->toThrow(RuntimeException::class, 'Site queue configuration mismatch. Bootstrap stopped.');
})->with([
    'default', 'connections', 'connections.redis', 'connections.redis.driver',
    'connections.redis.connection', 'connections.redis.queue', 'connections.redis.retry_after',
    'connections.redis.block_for', 'connections.redis.after_commit',
    'failed', 'failed.driver', 'failed.database', 'failed.table',
    'batching', 'batching.database', 'batching.table',
]);

it('rejects missing or malformed queue configuration', function (mixed $queue) {
    expect(fn () => SiteQueueGuard::assertSafe(SiteProfile::Shop, $queue))
        ->toThrow(RuntimeException::class, 'Site queue configuration mismatch. Bootstrap stopped.');
})->with([
    'null' => [null],
    'false' => [false],
    'empty array' => [[]],
    'string' => ['redis'],
]);
