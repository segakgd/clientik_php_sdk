<?php

declare(strict_types=1);

namespace Clientik\Sdk\Exception;

/**
 * 400 — бизнес-ошибка: время занято, услуга недоступна, запись нельзя отменить и т. п.
 */
final class BadRequestException extends ApiException {}
