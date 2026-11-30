# SENTRA

Georgian-only B2B shop. Catalog is synced from the Neotech JSON feed (`catalog:sync`). Customers request orders (no payment). Admins manage orders, catalog flags, settings, and contact messages.

Admins can also create brand promotions from the Promotions section. A promotion starts immediately, applies to priced products of that brand, and expires after its selected duration.

Admins can create time-limited promo codes in the Promo Codes section for all products or selected brands. Codes can be applied in the cart or shared as a direct link (for example, `/saechvo10`); the server validates the code and calculates its discount when an order is submitted.

See [docs/DEPLOY.md](docs/DEPLOY.md) for production.

## Local setup (Sail)

```bash
cp .env.example .env
# SMS_DRIVER=log so OTP does not call ubill
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan db:seed
./vendor/bin/sail npm install
./vendor/bin/sail npm run dev
```

On Fedora/SELinux the app bind mount may need `:Z` on the volume (local `docker-compose.yml` only). App URL is `APP_URL` / `APP_PORT` (often http://127.0.0.1:8080).

Set in `.env`:

- `SMS_DRIVER=log` — OTP and admin SMS go to the log; no ubill network
- `ADMIN_PHONE` / `ADMIN_PASSWORD` — `db:seed` creates that admin user
- `ADMIN_PHONES` — extra admin mobiles (default shop contact `+995599677003`)
- Optional local feed snapshots:

```
NEOTECH_PRODUCTS_URL=/var/www/html/storage/app/feed/products.json
NEOTECH_CATEGORIES_URL=/var/www/html/storage/app/feed/category.json
```

Then:

```bash
./vendor/bin/sail artisan catalog:sync
```

Without snapshots, sync uses https://shop.neotech.ge/data/products.json and `category.json` (may 403 if your IP is not whitelisted).
Admins can also start a sync from Admin → Products; the server makes the feed request, so this works when the feed only allows the production server IP.

For local `catalog:sync` when Neotech only allows the production server IP, configure `CATALOG_PROXY_USERNAME` and `CATALOG_PROXY_PASSWORD` in production with a unique strong credential, then use the same credentials locally:

```dotenv
NEOTECH_PRODUCTS_URL=https://sentra.ge/api/catalog-feed/products
NEOTECH_CATEGORIES_URL=https://sentra.ge/api/catalog-feed/categories
NEOTECH_PROXY_HOST=sentra.ge
NEOTECH_PROXY_USERNAME=your-proxy-username
NEOTECH_PROXY_PASSWORD=your-proxy-password
```

The proxy exposes only those two fixed feeds, requires Basic Auth over HTTPS, and is rate-limited. Never use these credentials over plain HTTP or commit them.

Each catalog sync also writes a detailed daily log to `storage/logs/catalog-sync-YYYY-MM-DD.log` (30 days by default). It records feed results and summary counts, plus per-product field-level old/new values for additions, updates, and products returning to the feed. Products missing from the feed are logged with their last-known values; they are marked out of feed, not physically deleted. Category fallback counts, zero-price stock counts, duration, and peak memory are included. Configure retention with `CATALOG_SYNC_LOG_DAYS`.

## Tests

```bash
./vendor/bin/sail artisan test
# or: php artisan test
```

`phpunit.xml` sets `SMS_DRIVER=ubill` so SMS-failure tests hit the HTTP fake, independent of your `.env`.

## Useful commands

- `php artisan catalog:sync`
- `php artisan app:doctor` / `php artisan app:doctor --feeds-only`
- `php artisan legacy:export` — dump `forms` and `pages` rows (tables are kept)
