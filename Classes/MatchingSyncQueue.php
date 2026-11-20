<?php

class MatchingSyncQueue
{
    private const DISABLED_MESSAGE = 'Background matching is disabled; match scores are calculated only when youth apply to job openings.';

    public function __construct(Database $database)
    {
    }

    public function enqueueProfile(int $profileId): void
    {
        throw new LogicException(self::DISABLED_MESSAGE);
    }

    public function enqueueAll(): void
    {
        throw new LogicException(self::DISABLED_MESSAGE);
    }

    public function requestProfileSync(int $profileId): bool
    {
        throw new LogicException(self::DISABLED_MESSAGE);
    }

    public function requestAllSync(): bool
    {
        throw new LogicException(self::DISABLED_MESSAGE);
    }

    public function startWorker(): bool
    {
        throw new LogicException(self::DISABLED_MESSAGE);
    }

    public function processPending(): bool
    {
        throw new LogicException(self::DISABLED_MESSAGE);
    }
}
