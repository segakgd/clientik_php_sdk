<?php

declare(strict_types=1);

namespace Clientik\Sdk\Exception;

/**
 * Подпись вебхука неверна или устарела — запрос нужно отклонить (ответить 400/401).
 */
final class InvalidWebhookSignatureException extends ClientikException {}
