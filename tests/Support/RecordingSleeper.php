<?php

declare(strict_types=1);

namespace Clientik\Sdk\Tests\Support;

use Clientik\Sdk\Http\Sleeper;
use Closure;

final class RecordingSleeper implements Sleeper
{
    /** @var int[] */
    public array $sleeps = [];

    /** Что «произошло» за время паузы, например другой процесс сохранил токены. */
    public ?Closure $onSleep = null;

    public function sleep(int $seconds): void
    {
        $this->sleeps[] = $seconds;

        if (!is_null($this->onSleep)) {
            ($this->onSleep)();
        }
    }
}
