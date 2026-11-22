<?php

declare(strict_types=1);

namespace Clientik\Sdk\Http;

/**
 * Пауза между повторами. Подмените, если в вашем окружении блокирующий sleep() недопустим.
 */
interface Sleeper
{
    public function sleep(int $seconds): void;
}
