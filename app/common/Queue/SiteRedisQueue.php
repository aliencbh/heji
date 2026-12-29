<?php

namespace App\common\Queue;

use Illuminate\Support\Collection;
use Laravel\Horizon\RedisQueue;
use LogicException;
use Override;

/**
 * A selected site's queue has exactly one approved name.
 * Preserve Horizon's lifecycle events and Laravel's named queue operations.
 */
final class SiteRedisQueue extends RedisQueue
{
    /** @return Collection<int, string> */
    #[Override]
    protected function allQueueNames(): Collection
    {
        return new Collection([$this->approvedName($this->default)]);
    }

    /** @return array<int, string> */
    #[Override]
    protected function scanQueueKeys(): array
    {
        throw new LogicException('Global queue enumeration prohibited');
    }

    #[Override]
    public function getQueue($queue)
    {
        return $this->approvedKey(parent::getQueue($queue));
    }

    #[Override]
    protected function getQueueRedisKey($queue = null)
    {
        // Reject unapproved names before Laravel checks the Redis connection.
        $this->getQueue($queue);

        return $this->approvedKey(parent::getQueueRedisKey($queue));
    }

    private function approvedName(mixed $name): string
    {
        if (! is_string($name)
            || preg_match('/\Aheji_(shop|stock|recipe)(_dev)?\z/', $name) !== 1) {
            throw new LogicException('Invalid site queue identity');
        }

        return $name;
    }

    private function approvedKey(string $key): string
    {
        if ($key !== 'queues:'.$this->approvedName($this->default)) {
            throw new LogicException('Unapproved queue name');
        }

        return $key;
    }
}
