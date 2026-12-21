# Пример: онлайн-запись партнёра

Минимальное приложение на SDK без фреймворка: владелец компании подключает его через экран согласия, дальше можно
записать клиента (услуга → мастер → день → время), посмотреть и отменить свои записи. Вебхуки пишутся в
`var/webhooks.log`.

## Запуск

1. В Клиентике, раздел «Для разработчиков», создайте приложение:
   - redirect URI — `http://localhost:8000/callback` (`http` разрешён только для localhost);
   - «Адрес подключения» — `http://localhost:8000/install` (для модерации нужен `https`);
   - права — `company.read`, `appointments.read`, `appointments.write`.
2. Запустите из корня SDK:

   ```bash
   composer install
   CLIENTIK_CLIENT_ID=… CLIENTIK_CLIENT_SECRET=… \
   CLIENTIK_BASE_URL=https://clientik.ru \
   php -S localhost:8000 -t examples/booking-app/public
   ```

   Если API на другом адресе, чем экран согласия (например, локально: фронт `http://localhost:3000`, API
   `http://localhost:8080`), задайте ещё `CLIENTIK_API_BASE_URL`.
3. Откройте http://localhost:8000 и нажмите «Подключить компанию». До публикации приложение подключается только к
   компании, где вы владелец, — это тестовое подключение.

## Вебхуки

Клиентик не доставляет вебхуки на localhost: нужен публичный `https`-адрес (туннель — cloudflared, ngrok).
Укажите в приложении адрес `https://<туннель>/webhook`, выпустите секрет и запустите пример с
`CLIENTIK_WEBHOOK_SECRET=whsec_…`. Кнопка «Отправить тестовое событие» в разделе разработчика пришлёт `ping`.

## Сквозная проверка

После подключения (номер подключения — в адресе `/book?installation=…`):

```bash
CLIENTIK_CLIENT_ID=… CLIENTIK_CLIENT_SECRET=… CLIENTIK_BASE_URL=… \
php examples/booking-app/smoke-test.php <installation>
```

Скрипт проходит весь API: подключение, компания, услуги, свободное время, запись, повтор с тем же
`Idempotency-Key` (дубля нет), опрос `updatedSince`, отмена и повторная отмена. Запись создаётся и сразу
отменяется, поэтому по умолчанию — только на тестовом подключении.

## Что где

| Файл | Что делает |
|---|---|
| `public/index.php` | маршруты: `/install` (installUrl), `/callback` (redirect URI), `/book`, `/cancel`, `/disconnect`, `/webhook` |
| `bootstrap.php` | настройки из окружения, `Clientik`, хранилище токенов в `var/tokens` |
| `src/InstallationList.php` | список подключённых компаний (в реальном приложении — таблица в БД) |
| `smoke-test.php` | сквозная проверка |

Это пример, а не готовый продукт: нет входа в ваше приложение, токены лежат в файлах без шифрования, вебхуки
обрабатываются синхронно.
