# Laravel Carrier Billing — MediaPayPlus (Greece)

Backend for an **SMS subscription service billed through mobile operators** (Cosmote, Vodafone, Wind/Nova) via the **MediaPayPlus** aggregator. **Laravel 13 / PHP 8.3**, with a **Filament** admin panel.

Sanitized snapshot of a production system — platform brand, domains and shortcodes are replaced with fictional values (`NovaCore`, `grsvc.example`, shortcode `54999`). Business logic, fallback cascade and tests are real.

## Flow

```
Landing page → POST /api/confirm-mo-generation     MSISDN → operator detection (TMT HLR) → session stored
Aggregator   → POST /api/sub/notification          MO callback: opt-in / opt-out keywords → first paid MT
Aggregator   → POST /api/sub/delivery              DN callback: delivery / charge status
Scheduler    → GET  /api/rebill                    daily renewal with the same MT path
Partner      → CPA postback with click_id on first successful charge
```

## Highlights

- **Tariff fallback cascade** — when the primary premium MT fails, the service retries at a lower tariff several times until the equivalent of the primary price is collected; delivery notifications are de-duplicated by the vendor `messageId`.
- **Regulatory caps** — renewals are capped at 14 days from `subscription_time` and by a monthly spend ceiling (`config('mediapayplus.monthly_cap')`) to stay within EETT rules.
- **Defensive vendor client** — `app/Library/MediaPayPlusApi.php` parses both the documented text response and the JSON format observed in real traffic.
- **Keyword-driven opt-in/opt-out** with per-operator `connectionId` routing and shortcode/tariff tables in `config/mediapayplus.php`.
- **Filament admin** — route data explorer, log viewer, in-app API documentation, daily funnel and rebill reports, CSV export.
- **Middleware guards** on aggregator callbacks (`mo.notification`, `mo.delivery`) and `api.key` on admin/statistics endpoints.

## Architecture

```
routes/api.php → Controllers → Services (app/Services/sub) → Repositories → DB
  PinSubscribeService   MSISDN intake, operator detection, session_click_ids
  ReportService         MO callback, opt-in/out, first paid MT, partner postback
  SubscribeService      DN callback, charge status, fallback cascade
  RebillService         daily renewals with 14-day and monthly caps
app/Library/MediaPayPlusApi.php   sendMessage() client
app/Filament/Pages                admin tooling
docs/                             vendor contract + own API reference
```

## Running locally

```bash
composer install && cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan test
```

Required env: `MEDIAPAYPLUS_BASE_URL`, `MEDIAPAYPLUS_API_KEY`, per-operator connection ids, optional `TELEGRAM_BOT_TOKEN`.

## Tests

14 test files, 69 passing — feature tests for every subscription endpoint (`ConfirmPinGeneration`, `Notification`, `Delivery`, `Rebill`) and every admin report, plus unit tests for the MO/PIN services.

## Hire me

I take fixed-scope payment and billing work in Laravel and PHP on Fiverr: [Stripe webhook and payment fixes for Laravel](https://www.fiverr.com/evgen_2304/integrate-stripe-payments-subscriptions-and-webhooks-in-php-laravel)

## License

Published for portfolio review. All rights reserved — not licensed for reuse.
