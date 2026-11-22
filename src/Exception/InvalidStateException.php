<?php

declare(strict_types=1);

namespace Clientik\Sdk\Exception;

/**
 * `state` в возврате с экрана согласия не совпал с отправленным — возможна подделка запроса (CSRF).
 */
final class InvalidStateException extends OAuthException {}
