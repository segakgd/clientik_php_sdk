<?php

declare(strict_types=1);

namespace Clientik\Sdk\Exception;

/**
 * 403 insufficient_scope — у подключения нет нужного права.
 */
final class InsufficientScopeException extends ApiException {}
