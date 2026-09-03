# API Reference — gr_grsvc (Греция / "GR 54999 AI")

Внутренняя API-поверхность этого Laravel-приложения, задокументированная на основе `routes/api.php` / `routes/web.php`, контроллеров/сервисов и реального трафика, захваченного в `storage/logs/custom/sub/2026/07/*.log`. Про контракт вендора MediaPayPlus (исходящий вызов `/sendMessage` и форматы DN/MO-коллбэков, которые MediaPayPlus присылает нам) — см. [`mediapayplus-api.md`](./mediapayplus-api.md).

Коллекция Postman (`gr_grsvc`, в командном "My Workspace") дублирует этот документ рабочими запросами, сохранёнными примерами ответов и `pm.test`-скриптами.

Базовый URL везде: `https://core.grsvc.example`.

## Флоу подписки

1. **`POST /api/confirm-mo-generation`** (старый путь `/api/confirm-pin-generation` работает как алиас, пока не все лендинги переключены) — лендинг отправляет MSISDN посетителя. Бэкенд определяет оператора через TMT и создаёт запись в `session_click_ids`. Несмотря на название, никакой PIN/OTP на самом деле не отправляется.
2. **`POST /api/sub/notification`** — MO-коллбэк MediaPayPlus. Подписчик отправляет SMS на шорткод; `AI` = opt-in (списывается первый платный MT, тариф 2.29 / шорткод 19999), `STOP` = opt-out.
3. **`POST /api/sub/delivery`** — DN-коллбэк MediaPayPlus. Фиксирует статус доставки/списания; при неудаче основного тарифа делает одну повторную попытку по резервному тарифу (0.57 / шорткод 19000).
4. **`GET /api/rebill`** — ежедневная cron-точка входа, дозаряжает подписчиков, чей последний платёж был не сегодня (сравнение по дате, не по времени — см. `DeliveryChargeSMSRepository::checkLastSmsSend`), тем же путём платного MT. Окно биллинга — 14 дней, но оно **открывается заново каждый месяц** в тот же день, что и `subscription_time` (не разовый кап навсегда, и не привязано к 1-му числу календарного месяца, как месячный €-потолок EETT ниже). Например, подписка 20 августа: биллится 20 авг–3 сен, пауза 4–19 сен, снова биллится 20 сен–4 окт, и так далее, пока подписчик не отпишется. Каждый день попытка снова начинается с основного тарифа 2.29 (19999) с одним резервным фолбэком на 0.57 (19000) при неудаче — та же логика, что и для первой подписки.


## Покрытие тестами

| Набор | Область |
|---|---|
| `tests/Feature/Sub/ConfirmPinGenerationTest.php` | `/api/confirm-mo-generation` по HTTP — известный номер, блокировка, уже подписан, отсутствующие параметры, плюс отдельный тест на то, что старый путь `/api/confirm-pin-generation` всё ещё работает как алиас |
| `tests/Feature/Sub/NotificationTest.php` | `/api/sub/notification` по HTTP — opt-in, opt-out, неизвестная сессия |
| `tests/Feature/Sub/DeliveryTest.php` | `/api/sub/delivery` по HTTP — доставлено, ошибка списания (фолбэк), фолбэк уже использован |
| `tests/Feature/Sub/RebillTest.php` | `/api/rebill` по HTTP — только guard-clauses (см. докблок файла: путь отправки использует сырой `curl_exec` в `AddLinkFromApiNew`, который нельзя перехватить `Http::fake()`) |
| `tests/Unit/Services/sub/PinSubscribeServiceTest.php` | Прямой вызов `PinSubscribeService::addNumber()`, репозитории замоканы |
| `tests/Unit/Services/sub/ReportServiceTest.php` | Прямой вызов `ReportService::notification()`, репозитории + `MediaPayPlusApi` замоканы |

Оба файла `tests/Unit/Services/sub/*` переписаны с нуля под текущую реализацию MediaPayPlus — предыдущие версии тестировали уже удалённый IDEX-агрегаторный флоу (`idexCallback`, `checkPin`, `sendCloseSubscriptionRequest`) и больше не соответствовали коду.

---

## Subscription Flow & Callbacks

### `POST /api/confirm-mo-generation`
`PinSubscribeController::addNumber`. Middleware `add.number` подставляет значения по умолчанию для `clickid`/`userip`/`url`, если они отсутствуют. Старый путь `/api/confirm-pin-generation` зарегистрирован как алиас на тот же роут — держим его, пока не подтверждено, что все лендинги переключены на новый путь.

**Запрос**
```json
{
  "msisdn": "306900000001",
  "clickid": "test",
  "service": "grsvc",
  "userip": "203.0.113.30",
  "url": "https://landings.example/..."
}
```
Обязательные поля: `msisdn`, `service`.

**Ответ** (всегда HTTP 200, кроме случая ошибки валидации — тогда 400)
```json
{
  "status": 200,
  "operatorResult": {"status": 200, "statusText": "Success", "nwc": "20210", "operatorName": "Wind Hellas Telecommunications"},
  "sendDataResult": {"status": 200, "statusText": "operator detected"},
  "serviceConfiguration": {"status": 200, "statusText": "service name grsvc"}
}
```
Пример выше — реальная запись, взятая дословно из `storage/logs/custom/sub/2026/07/smsAuthorize.log` для msisdn `306900000001` (Wind Hellas). Коды `status`/`sendDataResult.status` соответствуют `App\Enums\StatusEnum`: `200` успех, `400` ошибка, `403` заблокирован, `420` уже подписан, `1004` сервис не найден.

### `POST /api/sub/notification`
`ReportController::notification`. Middleware `mo.notification` (`NormalizesMoNotification`) нормализует `msisdn`/`mnc`/`message`.

**Запрос** (реальный пример, `storage/logs/custom/sub/2026/07/notification.log`)
```json
{"msisdn": 306900000002, "mnc": 1, "message": "AI"}
```
`message` сравнивается с `config('mediapayplus.keywords')`: `AI` = opt-in, `STOP` = opt-out. Любое другое значение / отсутствие сессии / отсутствие сервиса молча ничего не делает.

**Ответ**: всегда простой текст `OK`, HTTP 200.

### `POST /api/sub/delivery`
`SubscribeController::smsDeliveryAction`. Middleware `mo.delivery` (`NormalizesMoDelivery`) приводит `status` к int.

**Запрос** (реальный пример, `storage/logs/custom/sub/2026/07/subscribeDelivery.log`)
```json
{"msisdn": 306900000001, "messageId": "7b434fe9-dafe-468b-9edd-5da61e10af48", "referenceId": "GRqrr8UlVqIy260708test2", "status": 4}
```
`status`: `0`=ERROR, `1`=ACCEPTED, `2`=PROCESSED, `3`=REJECTED, `4`=DELIVERED, `5`=UNDELIVERED. `0`/`3`/`5` запускают **одноразовую** повторную отправку по резервному тарифу (0.57 / шорткод 19000); вторая неудача повторно не обрабатывается.

**Ответ**: всегда простой текст `OK`, HTTP 200.

### `GET /api/rebill`
`RebillController::smsRebill`. Без параметров, без авторизации. Запускается ежедневно по внешнему cron (время запуска — в пределах разрешённого окна биллинга, вне этого кода); из выборки исключаются подписчики, для которых сегодняшний день не попадает в текущее 14-дневное окно (окно повторяется ежемесячно с дня `subscription_time` — см. раздел про `/api/rebill` выше).

**Ответ**: всегда `{"code": "SUCCESS"}` — ошибки по отдельным подписчикам (нет шаблона ребилла, сервис/оператор не найден, неудачная отправка MediaPayPlus) только логируются, наружу не выводятся. Реальный пример ошибки из `storage/logs/custom/sub/2026/07/rebill.log`: `{"status":0,"errorCode":"10001","errorMessage":"Invalid service id"}`.

---

## Click ID Tracking

| Роут | Метод контроллера | Заметки |
|---|---|---|
| `POST /api/addData` | `ClickIdController::insertClickID` | Правила валидации в `ClickIdRequest::validateClickIDGet()` полностью закомментированы — ничего не проверяется. Показанные названия полей — то, что описывают (отключённые) правила: `core_click_id`, `binom_click_id`, `aff_click_id`, `affiliate_id`, `pid`, `company_id`, `sub1`–`sub5`. |
| `POST /api/addDataWRAPI` | `ClickIdController::insertClickIdAPI` | Аналогичная ситуация; поля: `partnerId`, `affiliateId`, `platformLpId`, `coreClickId`, `affiliateClickId`, `sub2`, `sub3`, `serviceName`, `subscriptionType`, `binomClickId`. |
| `GET /api/insertClickLogTemp` | `ClickIdController::insertClickLogTemp` | Без параметров. |
| `GET /api/delClickLog` | `ClickIdController::delClickLog` | Формальной валидации нет; точные ожидаемые параметры по одному коду не ясны. |

## Check Data

| Роут | Метод контроллера | Обязательные поля |
|---|---|---|
| `POST /api/checkMsisdn` | `CheckDataController::checkMsisdn` | `number` |
| `POST /api/checkUnqId` | `CheckDataController::checkUniqueId` | Заголовок `api-key`; валидация тела отключена (предполагаемое поле: `uniqueid`) |
| `POST /api/addBlackList` | `CheckDataController::addBlackList` | `number` |
| `POST /api/events` | `CheckDataController::insertEvents` | `pub_id`, `partner_id`, `event_type`, `company`, `os` (отправляется в `insertEventJob`) |
| `POST /api/updateDataWR` | `CheckDataController::updateClickButton` | `clickId`, `partnerClickId` (оба опциональны) |
| `POST /api/blockNumber` | `CheckDataController::blockNumber` | `number`, `is_user_active`, `type_sub` (заносит в чёрный список, если `type_sub === 'onetime'`) |

## Admin / Statistics

Все, кроме `admin-raw-csv` и `getLookupData`, требуют заголовок `api-key` (middleware `api.key`, проверяется через `App\Http\Middleware\checkData`).

| Роут | Метод контроллера | Обязательные поля |
|---|---|---|
| `POST /api/checkNumber` | `StatasticController::checkApiNumber` | `msisdn` |
| `POST /api/raw` | `StatasticController::getRawDataAPI` | `date_start`, `date_end` |
| `POST /api/rawAdmin` | `StatasticController::getRawDataAPIAdmin` | `date_start`, `date_end` |
| `POST /api/getRawDataAPI` | `StatasticController::getRawDataAPIAction` | `date_start`, `date_end` (читаются напрямую, без формальной валидации) |
| `POST /api/admin-raw-csv` | `StatasticController::getRawDataAPICSV` | `start`, `end`; опционально `subscription_type`, `partner_ids[]`, `affiliate_ids[]`, `service_names[]`, `operator_codes[]`, `partner_names[]`, `offer_names[]` |
| `POST /api/getLookupData` | `StatasticController::getLookupData` | `date_start`, `date_end`; опционально `partner_ids[]`, `affiliate_ids[]`, `group_by[]` |
| `POST /api/report-data` | `StatasticController::getReportDailyData` | `start`, `end`; опциональные фильтры-массивы |
| `POST /api/report-rebills` | `StatasticController::getReportDataWithRebills` | `start`, `end`; опциональные фильтры-массивы |

## Misc / Legacy

| Роут | Заметки |
|---|---|
| `GET /api/user` | Дефолтный scaffold-роут Laravel/Sanctum (`auth:sanctum`), к этому сервису отношения не имеет. |
| `GET /api/test` | `TestController::test` — dev/debug-эндпоинт, делает `dd()` разницы двух захардкоженных массивов телефонных номеров. Не для продакшена. |
| `GET /` | Возвращает простую строку `ok` (health check). |
| `POST /cz/mo` | То же самое, что `/api/sub/delivery`, но без префикса `/api` и без middleware `NormalizesMoDelivery`. Похоже на остаток от шаблона другой страны — стоит проверить, используется ли ещё. |
| `POST /cz/mo/report` | То же самое, что `/api/sub/notification`, та же оговорка. |
