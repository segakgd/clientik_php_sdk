<?php

declare(strict_types=1);

namespace Clientik\Sdk\OAuth;

use Clientik\Sdk\Model\Installation;
use Clientik\Sdk\Token\TokenSet;

/**
 * Итог подключения: токены уже лежат в хранилище под `$installationKey` — по нему потом `Clientik::api()`.
 */
final class Connection
{
    public function __construct(
        public readonly string $installationKey,
        public readonly Installation $installation,
        public readonly TokenSet $tokens,
    ) {}
}
