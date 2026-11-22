<?php

declare(strict_types=1);

namespace Clientik\Sdk\Exception;

/**
 * Клиентик недоступен по сети (после всех повторов).
 */
final class TransportException extends ClientikException {}
