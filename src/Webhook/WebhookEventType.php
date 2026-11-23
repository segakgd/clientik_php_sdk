<?php

declare(strict_types=1);

namespace Clientik\Sdk\Webhook;

/**
 * Типы событий. Строки, а не enum: новые типы событий в v1 — не ломающее изменение, пропускайте незнакомые.
 */
final class WebhookEventType
{
    /** Ваше приложение создало запись. data — запись. */
    public const APPOINTMENT_CREATED = 'appointment.created';

    /** Запись изменили (время, мастер, статус) — в CRM, боте или вы. data — запись. */
    public const APPOINTMENT_UPDATED = 'appointment.updated';

    /** Запись отменили. data — запись. */
    public const APPOINTMENT_CANCELLED = 'appointment.cancelled';

    /** Владелец отключил приложение в компании: токены подключения больше не действуют. data — {companyId}. */
    public const INSTALLATION_UNINSTALLED = 'installation.uninstalled';

    /** Тестовое событие из раздела разработчика. data — {appId}. */
    public const PING = 'ping';

    private function __construct() {}
}
