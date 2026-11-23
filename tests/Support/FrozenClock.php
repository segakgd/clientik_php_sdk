<?php

declare(strict_types=1);

namespace Clientik\Sdk\Tests\Support;

use DateTimeImmutable;
use Exception;
use Psr\Clock\ClockInterface;

final class FrozenClock implements ClockInterface
{
    private DateTimeImmutable $now;

    /**
     * @throws Exception
     */
    public function __construct(string $now = '2026-12-01T10:00:00Z')
    {
        $this->now = new DateTimeImmutable($now);
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(int $seconds): void
    {
        $this->now = $this->now->modify("+{$seconds} seconds");
    }
}
