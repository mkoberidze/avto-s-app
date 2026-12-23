# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

SENTRA: a B2B security-equipment shop with Georgian-only UI. Laravel 12 API and a React 18 SPA (Vite, Tailwind 4, react-router 7) live in one repo. The catalog is not edited by hand. It is synced from the Neotech JSON feed. Customers send **order requests** and never pay online. Admins manage orders, catalog flags, brand promotions, promo codes, settings and contact messages. See `README.md` for local setup and `docs/DEPLOY.md` for production.

## Workflow
Implement changes directly in this session, then run the relevant tests/build.
Do NOT delegate to `frontend`, `backend`, `tester`, or `qa` subagents unless I explicitly ask you to use agents in my prompt.

## Commands

```bash
# Local dev (Sail / Docker; app usually at http://127.0.0.1:8080)
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate && ./vendor/bin/sail artisan db:seed
./vendor/bin/sail npm run dev        # Vite dev server
npm run build                        # production assets -> public/build
composer dev                         # alternative without Sail: serve + pail + vite

# Tests (PHPUnit 11, tests/Unit and tests/Feature)
php artisan test                                   # or ./vendor/bin/sail artisan test
php artisan test --filter=OrderTest                # one class
php artisan test --filter=OrderTest::test_name     # one method
composer test                                      # config:clear and then test

# Lint / format
./vendor/bin/pint

# Domain commands
php artisan catalog:sync            # pull the Neotech feed (scheduled hourly in routes/console.php)
php artisan app:doctor [--feeds-only]
php artisan legacy:export
```

`phpunit.xml` forces `SMS_DRIVER=ubill` and an empty `ADMIN_OTP`, so SMS tests go through `Http::fake` whatever your `.env` says. For local dev, set `SMS_DRIVER=log` so OTP codes are written to the log instead of being sent.

## Architecture

**Routing / SPA.** `routes/web.php` serves `welcome.blade.php` (via `SpaPageController`) for every path except `/api`, `/storage`, `/build` and the sitemaps. All client routes are in `resources/js/app/router.jsx`. The last storefront route is `/:promoCode`, so any unknown top-level slug is treated as a promo-code link. When you add a new top-level route, also add its name to `PromoCodes::RESERVED_CODES` (`app/Support/PromoCodes.php`).

**SEO.** The SPA shell is server-rendered per URL by `SpaPageController` → `Services/Seo/PageResolver`: title, meta description, canonical, Open Graph, JSON-LD (`StructuredData`), real 404s, 301s to canonical URLs, and a crawlable HTML snapshot (`resources/views/seo/`) that React replaces on mount. Product/category URLs are `/products/{id}-{slug}` and `/products/category/{id}-{slug}`. The slug is computed, never stored, by `Support/GeorgianSlug` on the server and `features/catalog/paths.js` in the SPA. The two must stay identical (shared cases in `tests/fixtures/slug-cases.json`). Search keywords in Georgian, English and Latin transliteration live in `config/seo.php` `topics`. They feed category titles and intros, and storefront search, so "shlagbaumi" finds the barriers. Brand pages are `/brands` and `/brands/{slug}`: the slug is computed from the feed's brand by `Services/Seo/BrandPages` and `brandSlug()` in `paths.js`, and `seo.ignored_brands` (e.g. `NO_Name`) get no page. Catalog URLs with search/filter/sort params are `noindex` with the clean canonical. Sitemaps are served at `/sitemap.xml`, cached for an hour. Audit notes: `docs/SEO_AUDIT.md`. On the first load the server title is kept; `usePageTitle` only sets it after in-app navigation.

**API** (`routes/api.php`): public catalog endpoints, throttled. Auth uses Sanctum bearer tokens: the frontend keeps the token in `localStorage.auth_token` (see `features/auth/AuthContext.jsx` and `lib/session.js`). Admin endpoints sit under `/api/admin` with `auth:sanctum` and `role:admin` (spatie/laravel-permission). Frontend API calls are in `resources/js/api/{catalog,admin}.js`. UI strings are Georgian and live in `resources/js/lib/i18n.js`.

**Auth = phone OTP only.** `AuthController` delegates to `Services/Auth/PhoneLogin`, which normalizes Georgian numbers (`Support/GeorgianPhone`) and sends codes through `Services/Sms/SmsSender` (`UbillSmsSender` in production). Requests are rate-limited by the `otp-request`/`otp-verify` limiters. The `log` driver skips the network. On verify, phones listed in `config/admin.php` (`ADMIN_PHONE`/`ADMIN_PHONES`) get the `admin` role automatically. `ADMIN_OTP` is an optional fixed code for admins only.

**Catalog sync** (`app/Console/Commands/SyncCatalog.php`). It fetches the categories and products feeds (URL or local file path, configured in `config/catalog.php`) and upserts them into `categories`/`products`. Product IDs come from the feed: `Product` is non-incrementing. Feed-owned columns are overwritten on every sync. Products missing from the feed get `in_feed=false` and are never deleted. Admin-owned flags such as `is_hidden` and `is_featured` survive syncs. Storefront queries use `Product::visible()`. The brand comes from the `features['ბრენდი']` key. Category tree fixes are hard-coded in `config/catalog.php` (`category_parent_overrides`, `category_fallbacks`, `nav_featured_ids`). Each run writes to the `catalog_sync` daily log channel. Neotech whitelists IPs, so production exposes an authenticated proxy (`/api/catalog-feed/*`, `CatalogFeedProxyController` + `AuthenticateCatalogFeedProxy`) for local syncing. Admins can also start a sync from the UI (`Admin/CatalogSyncController`).

**Pricing is always computed on the server:**
- `Support/BrandPromotions::pricing()` applies the active brand promotion. It only applies to priced products (`price > 0`). Zero-price products are "price on request".
- Promo codes (`PromoCode`, scope: all products or selected brands) are validated when an order is placed (`Actions/Orders/PlaceOrder`, `Services/Orders/OrderPricer`). The discount is spread across order lines in integer cents by `Support/PromoDiscountAllocator` (largest-remainder method). Money math is done in cents throughout.
- The client sends `expected_total`. If the server's total differs, it returns **409** `order_total_changed` with current prices, and the frontend must show this to the user. `client_token` makes order submission idempotent.
- Order lines store price/name snapshots. Order attachments go to the private disk and are served through authenticated endpoints (`Services/Orders/OrderAttachments`). Only logos, favicon and carousel images go on the public disk. New orders send an SMS to the admin phones.

**Settings** are a key/value table (`Setting::get/set`), exposed publicly via `GET /api/settings`.

## Deployment constraints

Production is shared hosting (DirectAdmin) with **no SSH and no queue worker**: `QUEUE_CONNECTION=sync`, and the scheduler runs from cron. Don't add code that relies on queued jobs or long-running processes.

The only way code reaches the server is FTP. A push to `main` triggers `.github/workflows/deploy.yml`. It builds the frontend assets in CI, then uploads files one by one over FTP: the app goes to `laravel/` and `public/` (with `build/`) goes to `sentra.ge/public_html/`. It excludes `.env`, `storage/` and the production `public/index.php`. It also excludes `vendor/` and `node_modules/`, because they are too large to upload file by file over FTP. So the workflow never runs `composer install`. There is no set process for updating `vendor/` on the server, so changing `composer.json` or `composer.lock` does **not** reach production. Avoid adding or upgrading PHP packages unless the user asks for it, and point out the deploy problem when they do.

**Migrations are never run on the server.** There's no SSH, so `artisan` commands like `migrate` can't be run there. The user applies schema changes by hand through phpMyAdmin on the production MySQL database. As a result:
- Write migrations that translate cleanly to MySQL SQL. When adding one, give the SQL to run as well, which `php artisan migrate --pretend` can produce against a MySQL connection.
- Changes to existing data (backfills, renames) also have to be run as SQL by hand, so spell them out.
- Code that depends on a new column or table breaks in production until that SQL has been applied. Say so in the change summary.

## Notes

- Several old migrations (`forms`, `pages`) belong to the retired service-request app. Their tables are kept on purpose (`legacy:export` dumps them). Multilingual columns were dropped: the catalog is `*_ka` only.
- `docs/REWORK_ANALYSIS.md` is a historical design analysis. Parts of it, such as the trilingual plan, were superseded by the Georgian-only decision.
