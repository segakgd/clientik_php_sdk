<?php

declare(strict_types=1);

namespace Clientik\Sdk;

/**
 * Права приложения. Запросить можно только права, одобренные модерацией для вашего приложения.
 */
final class Scope
{
    /** Компания, филиалы, услуги, мастера. */
    public const COMPANY_READ = 'company.read';

    /** Свободное время для записи и свои записи. */
    public const APPOINTMENTS_READ = 'appointments.read';

    /** Создание и отмена своих записей. */
    public const APPOINTMENTS_WRITE = 'appointments.write';

    private function __construct() {}
}
