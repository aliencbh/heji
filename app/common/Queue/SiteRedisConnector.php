<?php

namespace App\common\Queue;

use App\common\Foundation\SiteDatabaseGuard;
use App\common\Foundation\SiteProfile;
use Illuminate\Contracts\Redis\Factory;
use Laravel\Horizon\Connectors\RedisConnector;
use LogicException;
use Override;

final class SiteRedisConnector extends RedisConnector
{
    public function __construct(Factory $redis, private readonly SiteProfile $profile)
    {
        parent::__construct($redis);
    }

    /** @param array<string, mixed> $config */
    #[Override]
    public function connect(array $config): SiteRedisQueue
    {
        $identity = SiteDatabaseGuard::expectedIdentity($this->profile);
        $expected = [
            'driver' => 'redis',
            'connection' => 'default',
            'queue' => $identity,
            'retry_after' => 90,
            'block_for' => null,
            'after_commit' => true,
        ];

        if (count($config) !== count($expected)) {
            throw new LogicException('Invalid site Redis queue connection');
        }

        foreach ($expected as $key => $value) {
            if (! array_key_exists($key, $config) || $config[$key] !== $value) {
                throw new LogicException('Invalid site Redis queue connection');
            }
        }

        return new SiteRedisQueue($this->redis, $identity, 'default', 90, null, true);
    }
}
