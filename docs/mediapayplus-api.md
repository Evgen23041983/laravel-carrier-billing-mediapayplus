# MediaPayPlus Direct Connection API

Документация вендора: https://developer.mediapayplus.com/<vendor-doc-id>

Базовый URL: `https://dc.mediapayplus.com` (настраивается через `MEDIAPAYPLUS_BASE_URL`, см. `config/mediapayplus.php`).

## POST /sendMessage — отправка платного MT

`Content-Type: application/x-www-form-urlencoded`. Реализовано в `App\Library\MediaPayPlusApi::sendMessage()`.

| Параметр | Тип | Заметки |
|---|---|---|
| `apiKey` | string | `config('mediapayplus.api_key')` |
| `connectionId` | int | ID подключения MediaPayPlus для конкретного оператора (`operators.connection_id`) |
| `serviceId` | int | Наш `channel_id` для сервиса (из `services.getServiceDataByNameLP`) |
| `shortcode` | string | Премиальный шорткод — определяет тариф, см. `config('mediapayplus.shortcodes')` |
| `serviceName` | string | |
| `msisdn` | string | В международном формате |
| `message` | string | Содержимое MT |
| `sender` | string | |
| `tariff` | decimal | Должен совпадать с ценой, законтрактованной для `shortcode` |
| `referenceId` | string, опционально | Возвращается verbatim в последующем DN-коллбэке. Мы всегда передаём сюда наш внутренний `session_id` — это единственный надёжный способ сопоставить DN с записью подписки/ребилла. |

**Документированный формат ответа расходится с наблюдаемым.**

По документации вендора, синхронный ответ — только простой текст: `"OK"` (принято к доставке) или `"ERROR"` (отклонено синхронно, например недостаточно средств на счёте), без поля `messageId`/`status` — точная формулировка из гайда вендора: *"Response: `OK` Message accepted for delivery | `ERROR` Message rejected — check parameters"*. Если `referenceId` был отправлен, вендор пишет, что он "echoed back in the response" (возвращается обратно в ответе), но никакой JSON-структуры для этого эха не документирует.

На практике реальный захваченный трафик в этом проекте (`storage/logs/custom/sub/2026/07/mediapayplus.log`) показывает, что шлюз этого аккаунта стабильно возвращает **JSON**, а не простой текст:
```json
{"status":1,"messageId":"a01169f1-13be-4242-81da-5f499d837407","referenceId":"GRWnNibSPN3g260709test3"}
```
и при ошибке (`storage/logs/custom/sub/2026/07/rebill.log`):
```json
{"status":0,"errorCode":"10001","errorMessage":"Invalid service id"}
```

`MediaPayPlusApi::sendMessage()` написан защитно на оба варианта: `raw` — это декодированное тело JSON, если ответ является JSON, иначе `['text' => $body]`. Судя по наблюдаемому поведению, `raw['status']`/`raw['messageId']` для этого аккаунта на практике присутствуют стабильно, но код (правильно) не полагается на это жёстко — считайте текстовый контракт вендора минимальной гарантией, а не полным описанием поведения.

## DN (delivery notification) коллбэк — MediaPayPlus → мы

Асинхронный GET/POST на наш DN URL (роуты `/sub/delivery`, `/cz/mo` → `SubscribeService::smsDeliveryAction`), приходит, когда становится известен фактический результат списания/доставки конкретной отправки. Обязателен ответ `200 OK` с телом `"OK"`.

| Параметр | Тип | Заметки |
|---|---|---|
| `msisdn` | long | |
| `messageId` | string | Собственный ID MediaPayPlus для этой попытки отправки — **не** тот ID, который мы сгенерировали при вызове `/sendMessage` |
| `status` | int | См. таблицу статусов ниже |
| `referenceId` | string, опционально | Возвращает то, что мы отправили как `referenceId` (наш `session_id`) |
| `errorCode` / `errorMessage` | string, опционально | Присутствуют при неудаче, например `LGKERR02` / "Originator insufficient credit" (проблема с балансом на уровне аккаунта, не привязана к конкретному тарифу — падает одинаково независимо от того, какой тариф пытались списать) |

### Коды статусов (поле `status`, также отражается в таблице `message_statuses`)

| Код | Значение |
|---|---|
| 0 | ERROR |
| 1 | ACCEPTED |
| 2 | PROCESSED |
| 3 | REJECTED |
| 4 | DELIVERED |
| 5 | UNDELIVERED |

`0`/`3`/`5` = неудачная попытка списания. `4` = подтверждённое успешное списание. `1`/`2` — промежуточные статусы, не финальные.

## MO (mobile-originated) коллбэк — MediaPayPlus → мы

Отправляется, когда подписчик пишет SMS на шорткод. Асинхронный GET/POST на наш MO URL (роуты `/sub/notification`, `/cz/mo/report` → `ReportService::notification`). Обязателен ответ `200 OK` с телом `"OK"`.

| Параметр | Тип | Заметки |
|---|---|---|
| `msisdn` | long | |
| `mnc` | int | Код мобильной сети (Mobile Network Code) |
| `message` | string | Ключевое слово, введённое подписчиком — сравнивается с `config('mediapayplus.keywords')` (`optin` / `optout`) |
| `sessionId` | string, опционально | |

## Бизнес-правило: фолбэк по тарифу

Если списание по основному тарифу (2.29, `default_shortcode` 19999) не удалось (DN `status` 0/3/5), делается **одна** повторная попытка по резервному, более низкому тарифу (0.57, шорткод 19000). Реализовано в `SubscribeService::smsDeliveryAction` — факт попытки фолбэка фиксируется сразу после отправки (независимо от того, успешна ли сама повторная попытка), поэтому сессия никогда не повторяется больше одного раза, даже при дублирующихся/повторных DN.
