<?php

declare(strict_types=1);

use Clientik\Sdk\Exception\AccessDeniedException;
use Clientik\Sdk\Exception\ApiException;
use Clientik\Sdk\Exception\AuthenticationException;
use Clientik\Sdk\Exception\ClientikException;
use Clientik\Sdk\Exception\InvalidWebhookSignatureException;
use Clientik\Sdk\Exception\ValidationException;
use Clientik\Sdk\Model\NewAppointment;
use Clientik\Sdk\OAuth\AuthorizationRequest;
use Clientik\Sdk\Scope;
use Clientik\Sdk\Webhook\WebhookEventType;

require __DIR__ . '/../bootstrap.php';

session_start();

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    match (true) {
        $path === '/' => homePage(),
        $path === '/install' => startInstall(),
        $path === '/callback' => finishInstall(),
        $path === '/book' && $method === 'GET' => bookingPage((string) ($_GET['installation'] ?? '')),
        $path === '/book' && $method === 'POST' => book((string) ($_POST['installation'] ?? '')),
        $path === '/cancel' && $method === 'POST' => cancel((string) ($_POST['installation'] ?? ''), (int) ($_POST['appointmentId'] ?? 0)),
        $path === '/disconnect' && $method === 'POST' => disconnect((string) ($_POST['installation'] ?? '')),
        $path === '/webhook' && $method === 'POST' => webhook(),
        default => notFound(),
    };
} catch (AuthenticationException $exception) {
    page('Нет доступа к компании', '<p class="error">' . e($exception->getMessage()) . ' (<code>' . e($exception->errorKey) . '</code>)</p>'
        . ($exception->requiresReconnect() ? '<p><a href="/install">Подключить заново</a></p>' : '<p>Доступ вернётся, когда Клиентик снимет ограничение.</p>'));
} catch (ClientikException $exception) {
    page('Ошибка', '<p class="error">' . e($exception->getMessage()) . '</p>');
}

/**
 * Список подключённых компаний.
 */
function homePage(): never
{
    $items = '';

    foreach (installations()->all() as $installationKey => $installation) {
        $items .= '<li><a href="/book?installation=' . e($installationKey) . '">' . e($installation['companyName']) . '</a>'
            . ($installation['isTest'] ? ' <small>(тестовое)</small>' : '')
            . ' <form method="post" action="/disconnect" style="display:inline"><input type="hidden" name="installation" value="' . e($installationKey) . '">'
            . '<button>Отключить</button></form></li>';
    }

    page('Онлайн-запись партнёра', ($items === '' ? '<p>Пока ни одна компания не подключена.</p>' : '<ul>' . $items . '</ul>')
        . '<p><a href="/install">Подключить компанию из Клиентика</a></p>'
        . '<p><small>Этот адрес (<code>/install</code>) указывается в карточке приложения как «Адрес подключения» — на него ведёт '
        . 'кнопка «Подключить» в каталоге Клиентика.</small></p>');
}

/**
 * installUrl: отправить владельца компании на экран согласия.
 */
function startInstall(): never
{
    $request = clientik()->oauth()->createAuthorizationRequest([Scope::COMPANY_READ, Scope::APPOINTMENTS_READ, Scope::APPOINTMENTS_WRITE]);
    $_SESSION['clientik_authorization'] = $request->toArray();

    redirect($request->url);
}

/**
 * redirect URI: обменять код на токены.
 */
function finishInstall(): never
{
    $saved = $_SESSION['clientik_authorization'] ?? null;
    unset($_SESSION['clientik_authorization']);

    if (!is_array($saved)) {
        page('Подключение не начато', '<p class="error">Сессия истекла. <a href="/install">Начните заново</a>.</p>');
    }

    try {
        $connection = clientik()->oauth()->handleCallback($_GET, AuthorizationRequest::fromArray($saved));
    } catch (AccessDeniedException) {
        page('Подключение отменено', '<p>Владелец компании не дал доступ. <a href="/install">Попробовать снова</a></p>');
    }

    $installation = $connection->installation;
    installations()->add($connection->installationKey, $installation->companyName, $installation->isTest, $installation->scopes);

    redirect('/book?installation=' . urlencode($connection->installationKey));
}

/**
 * Пошаговая запись: услуга → мастер → день → время → контакты. Ниже — записи, созданные приложением.
 */
function bookingPage(string $installationKey): never
{
    $api = clientik()->api($installationKey);
    $company = $api->company();
    $serviceId = (int) ($_GET['serviceId'] ?? 0);
    $employeeId = isset($_GET['employeeId']) && $_GET['employeeId'] !== '' ? (int) $_GET['employeeId'] : null;
    $date = (string) ($_GET['date'] ?? '');
    $link = static fn (array $params): string => '/book?' . http_build_query(['installation' => $installationKey] + $params);
    $body = '<p>Часовой пояс компании: ' . e($company->timeZone) . '</p>';

    if ($serviceId === 0) {
        $body .= '<h2>Услуга</h2><ul>';

        foreach ($api->services() as $service) {
            $body .= '<li><a href="' . e($link(['serviceId' => $service->id])) . '">' . e($service->title) . '</a>'
                . (is_null($service->durationMinutes) ? '' : ' — ' . $service->durationMinutes . ' мин')
                . (is_null($service->price) ? '' : ', ' . e($service->price)) . '</li>';
        }

        $body .= '</ul>';
    } elseif (is_null($employeeId) && !isset($_GET['employeeId'])) {
        $employees = $api->employees($serviceId);

        if ($employees === []) {
            redirect($link(['serviceId' => $serviceId, 'employeeId' => '']));
        }

        $body .= '<h2>Мастер</h2><ul><li><a href="' . e($link(['serviceId' => $serviceId, 'employeeId' => ''])) . '">Любой</a></li>';

        foreach ($employees as $employee) {
            $body .= '<li><a href="' . e($link(['serviceId' => $serviceId, 'employeeId' => $employee->id])) . '">' . e($employee->name) . '</a></li>';
        }

        $body .= '</ul>';
    } elseif ($date === '') {
        $body .= '<h2>День</h2><ul>';

        foreach ($api->bookingDates($serviceId, $employeeId) as $day) {
            $body .= '<li><a href="' . e($link(['serviceId' => $serviceId, 'employeeId' => $employeeId ?? '', 'date' => $day])) . '">' . e($day) . '</a></li>';
        }

        $body .= '</ul>';
    } else {
        $timeZone = new DateTimeZone($company->timeZone);
        $body .= '<h2>Время и контакты</h2><form method="post" action="/book">'
            . '<input type="hidden" name="installation" value="' . e($installationKey) . '">'
            . '<input type="hidden" name="serviceId" value="' . $serviceId . '">'
            . '<input type="hidden" name="employeeId" value="' . e($employeeId ?? '') . '">'
            . '<p><select name="scheduledAt" required>';

        foreach ($api->bookingSlots($serviceId, $date, $employeeId) as $slot) {
            $body .= '<option value="' . e($slot->format(DATE_ATOM)) . '">' . e($slot->setTimezone($timeZone)->format('H:i')) . '</option>';
        }

        $body .= '</select></p><p><input name="clientName" placeholder="Имя" required></p>'
            . '<p><input name="clientPhone" placeholder="Телефон" required></p>'
            . '<p><input name="comment" placeholder="Комментарий"></p><p><button>Записать</button></p></form>';
    }

    page($company->name, flash() . $body . appointmentsList($installationKey));
}

function book(string $installationKey): never
{
    $employeeId = (string) ($_POST['employeeId'] ?? '');

    try {
        $appointment = clientik()->api($installationKey)->createAppointment(new NewAppointment(
            serviceId: (int) $_POST['serviceId'],
            scheduledAt: (string) $_POST['scheduledAt'],
            clientName: (string) $_POST['clientName'],
            clientPhone: (string) $_POST['clientPhone'],
            comment: ($_POST['comment'] ?? '') === '' ? null : (string) $_POST['comment'],
            employeeId: $employeeId === '' ? null : (int) $employeeId,
        ));
        $_SESSION['flash'] = ['ok', 'Запись №' . $appointment->id . ' создана'];
    } catch (ValidationException $exception) {
        $_SESSION['flash'] = ['error', implode('; ', $exception->fieldErrors()) ?: $exception->getMessage()];
    } catch (ApiException $exception) {
        // Например, время уже заняли: 400 с ключом ошибки — предложить выбрать снова.
        $_SESSION['flash'] = ['error', $exception->getMessage()];
    }

    redirect('/book?installation=' . urlencode($installationKey));
}

function cancel(string $installationKey, int $appointmentId): never
{
    try {
        clientik()->api($installationKey)->cancelAppointment($appointmentId, 'Отменено в приложении партнёра');
        $_SESSION['flash'] = ['ok', 'Запись №' . $appointmentId . ' отменена'];
    } catch (ApiException $exception) {
        $_SESSION['flash'] = ['error', $exception->getMessage()];
    }

    redirect('/book?installation=' . urlencode($installationKey));
}

function disconnect(string $installationKey): never
{
    clientik()->oauth()->disconnect($installationKey);
    installations()->remove($installationKey);

    redirect('/');
}

/**
 * Вебхуки: проверить подпись, ответить 2xx быстро; тяжёлую обработку — в очередь.
 */
function webhook(): never
{
    try {
        $event = clientik()->webhooks(env('CLIENTIK_WEBHOOK_SECRET'))->verify(
            (string) file_get_contents('php://input'),
            $_SERVER['HTTP_X_CLIENTIK_SIGNATURE'] ?? '',
        );
    } catch (InvalidWebhookSignatureException $exception) {
        http_response_code(400);
        exit($exception->getMessage());
    }

    // Повторы приходят с тем же id — обрабатываем событие один раз.
    $processedPath = VAR_DIR . '/processed-events.txt';
    $processed = is_file($processedPath) ? file($processedPath, FILE_IGNORE_NEW_LINES) : [];

    if (!in_array($event->id, $processed ?: [], true)) {
        if ($event->type === WebhookEventType::INSTALLATION_UNINSTALLED && !is_null($event->installationKey())) {
            // Владелец отключил приложение: токены уже не действуют — забываем их.
            tokenStorage()->delete($event->installationKey());
            installations()->remove($event->installationKey());
        }

        $appointment = $event->appointment();
        $line = date(DATE_ATOM) . ' ' . $event->type . ' installation=' . ($event->installationKey() ?? '-')
            . (is_null($appointment) ? '' : ' appointment=' . $appointment->id . ' status=' . $appointment->rawStatus);
        file_put_contents(VAR_DIR . '/webhooks.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        file_put_contents($processedPath, $event->id . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    http_response_code(204);
    exit;
}

function appointmentsList(string $installationKey): string
{
    $rows = '';

    foreach (clientik()->api($installationKey)->iterateAppointments() as $appointment) {
        $rows .= '<li>№' . $appointment->id . ' — ' . e($appointment->serviceTitle) . ', '
            . e($appointment->scheduledAt?->format('Y-m-d H:i') . ' UTC') . ', ' . e($appointment->rawStatus)
            . ($appointment->isCancelled() ? '' : ' <form method="post" action="/cancel" style="display:inline">'
                . '<input type="hidden" name="installation" value="' . e($installationKey) . '">'
                . '<input type="hidden" name="appointmentId" value="' . $appointment->id . '"><button>Отменить</button></form>')
            . '</li>';
    }

    return '<h2>Записи приложения</h2>' . ($rows === '' ? '<p>Пока нет.</p>' : '<ul>' . $rows . '</ul>');
}

function flash(): string
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($flash) ? '<p class="' . e($flash[0]) . '">' . e($flash[1]) . '</p>' : '';
}

function notFound(): never
{
    http_response_code(404);
    page('Не найдено', '<p>Такой страницы нет.</p>');
}
