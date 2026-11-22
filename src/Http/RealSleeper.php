<?php

declare(strict_types=1);

namespace Clientik\Sdk\Http;

final class RealSleeper implements Sleeper
{
    public function sleep(int $seconds): void
    {
        if ($seconds > 0) {
            sleep($seconds);
        }
    }
}
