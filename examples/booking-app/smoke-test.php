<?php

declare(strict_types=1);

/*
 * Сквозная проверка SDK на живом Клиентике: путь от подключения до записи и отмены.
 *
 *   php examples/booking-app/smoke-test.php <installation>
 *
 * <installation> — подключение, уже пройденное через пример (/install), токены — в var/tokens.
 * Создаёт и сразу отменяет запись, поэтому по умолчанию работает только с тестовым подключением
 * (приложение не опубликовано); для боевого — флаг --allow-production.
 */

use Clientik\Sdk\Model\NewAppointment;

require __DIR__ . '/bootstrap.php';

$installationKey = $argv[1] ?? '';

if ($installationKey === '') {
    fwrite(STDERR, "Использование: php smoke-test.php <installation> [--allow-production]\n");
    exit(2);
}

$step = static function (string $title, callable $action): mixed {
    echo str_pad($title, 48, '.') . ' ';
    $result = $action();
    echo "ok\n";

    return $result;
};
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$api = clientik()->api($installationKey);

try {
    $installation = $step('Подключение', static fn () => $api->installation());
    $assert($installation->isTest || in_array('--allow-production', $argv, true), 'Подключение боевое — запустите с --allow-production');
    $step('Компания', static fn () => $api->company());
    $step('Филиалы', static fn () => $api->branches());
    $services = $step('Услуги', static fn () => $api->services());
    $assert($services !== [], 'В компании нет услуг для онлайн-записи');

    $slot = null;
    $serviceId = 0;

    foreach ($services as $service) {
        $dates = $api->bookingDates($service->id);

        if ($dates !== []) {
            $slots = $api->bookingSlots($service->id, $dates[0]);
            $slot = $slots[0] ?? null;
            $serviceId = $service->id;

            break;
        }
    }

    $assert(!is_null($slot), 'Нет свободного времени ни для одной услуги');
    $step('Мастера услуги', static fn () => $api->employees($serviceId));

    $key = 'smoke-' . bin2hex(random_bytes(6));
    $newAppointment = new NewAppointment($serviceId, $slot, 'Проверка SDK', '+447700900123', 'Создано smoke-test.php — можно удалить');
    $created = $step('Запись', static fn () => $api->createAppointment($newAppointment, $key));
    $repeated = $step('Повтор с тем же Idempotency-Key', static fn () => $api->createAppointment($newAppointment, $key));
    $assert($repeated->id === $created->id, 'Повтор создал вторую запись');

    $fetched = $step('Запись по id', static fn () => $api->appointment($created->id));
    $assert($fetched->scheduledAt == $slot, 'Время записи не совпало со слотом');

    $page = $step('Опрос updatedSince', static fn () => $api->appointments($created->updatedAt?->modify('-1 second')));
    $assert(in_array($created->id, array_map(static fn ($item): int => $item->id, $page->items), true), 'Новой записи нет в опросе');

    $cancelled = $step('Отмена', static fn () => $api->cancelAppointment($created->id, 'smoke-test'));
    $assert($cancelled->isCancelled(), 'Запись не отменилась');
    $step('Повторная отмена', static fn () => $api->cancelAppointment($created->id));

    echo "\nГотово: запись №{$created->id} создана и отменена.\n";
} catch (Throwable $exception) {
    echo "ОШИБКА\n" . get_class($exception) . ': ' . $exception->getMessage() . "\n";
    exit(1);
}
