# CLAUDE.md

Guidance for AI coding assistants working in this repository.

Laravel 13 application: SMS subscription billing for Greece through the MediaPayPlus aggregator (Cosmote, Vodafone, Wind/Nova).

## Documentation

| File | Description |
|---|---|
| `docs/mediapayplus-api.md` | Vendor contract: `POST /sendMessage`, DN/MO callbacks, status codes, response-format quirks |
| `docs/api-reference.md` | Own API surface: subscription flow, click-id tracking, admin/statistics routes, test coverage |

## Key services

| File | Responsibility |
|---|---|
| `app/Services/sub/PinSubscribeService.php` | MSISDN intake (`/api/confirm-mo-generation`), operator detection via TMT, `session_click_ids` |
| `app/Services/sub/ReportService.php` | MO callback (`/api/sub/notification`): opt-in/opt-out keywords, first paid MT, partner postback |
| `app/Services/sub/SubscribeService.php` | DN callback (`/api/sub/delivery`): charge status, lower-tariff fallback cascade, de-dup by `messageId` |
| `app/Services/sub/RebillService.php` | Daily rebill (`/api/rebill`), 14-day and monthly caps |
| `app/Library/MediaPayPlusApi.php` | Low-level `sendMessage()` client |

Vendor configuration lives in `config/mediapayplus.php`.

## Commands

```bash
php artisan test
php artisan test --filter=RebillTest
./vendor/bin/pint
```

## Conventions

- Never copy vendor API keys into code, docs or commits.
- DN handling must stay idempotent on vendor `messageId`.
- Any change to the fallback cascade needs a test in `tests/Feature/Sub/DeliveryTest.php`.
