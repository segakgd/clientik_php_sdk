<?php

declare(strict_types=1);

namespace Clientik\Sdk\Exception;

/**
 * 5xx — сбой на стороне Клиентика (после всех повторов).
 */
final class ServerException extends ApiException {}
