<?php

namespace App\common\Cache;

use Illuminate\Cache\RedisStore;

final class SiteRedisStore extends RedisStore
{
    /**
     * A Redis database may also contain rate limits, locks or sessions.
     * Never issue FLUSHDB from a selected site cache store.
     */
    public function flush(): bool
    {
        return false;
    }

    /**
     * Locks must be released by their owners, not by clearing a database.
     */
    public function flushLocks(): bool
    {
        return false;
    }
}
