<?php

declare(strict_types=1);

namespace Clientik\Sdk\Exception;

/**
 * 409 — запрос с тем же Idempotency-Key всё ещё выполняется (после всех повторов SDK).
 */
final class ConflictException extends ApiException {}
