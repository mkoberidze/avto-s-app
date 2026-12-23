# Deploy SENTRA to Proservice DirectAdmin

Shared hosting: **cron only**, no queue worker. `QUEUE_CONNECTION=sync`. Document root must be the Laravel `public` directory.

## What this repo already does

`.github/workflows/deploy.yml` runs on push to `main` (or by hand via `workflow_dispatch`). The host has **no SSH**, so FTP is the only way files reach the server.

1. Node 22 + `npm ci` + `npm run build` (Vite assets into `public/build/`).
2. Uploads the tree file by file over FTP, in two parts:
   - `laravel/`: the application (`app/`, `config/`, `database/`, `routes/`, etc.). This upload excludes `public/`, `storage/`, `tests/`, `.env*`, `node_modules/` and `vendor/`.
   - `sentra.ge/public_html/`: the contents of `public/`, **including** the Vite `build/` assets. It excludes the production `index.php`, which points Laravel at the separate `laravel/` directory and must stay as it is.
3. Checks that `https://sentra.ge/` serves a page referencing a `build/assets/*.js` bundle.

The workflow does **not** run `composer install`, and it does not upload `vendor/`: FTP uploads files one by one, which is too slow for `vendor/`. The `vendor/` folder on the server is not updated by deploys. So a change to `composer.json` or `composer.lock` does not reach production on its own.

Secrets the workflow expects (never commit them): `FTP_HOST`, `FTP_USER`, `FTP_PASSWORD`.

If you deploy by hand instead of the workflow, still run `npm run build` locally and upload `public/build/` with the public files.

## Applying migrations after a release

The FTP workflow uploads migration files but never runs them. With no SSH, `php artisan migrate` cannot be run on the server. Schema changes are applied **by hand in phpMyAdmin** on the production MySQL database.

For each release that adds migrations:

1. Generate the SQL locally against a MySQL connection (for example, under Sail):

   ```bash
   ./vendor/bin/sail artisan migrate --pretend
   ```

   This prints the SQL for every pending migration without running it. Also write SQL by hand for any data changes the release needs, such as backfills.
2. Run that SQL in phpMyAdmin on the production database.
3. Record each applied migration in the `migrations` table, so Laravel knows it has run:

   ```sql
   INSERT INTO migrations (migration, batch) VALUES ('2026_12_07_000001_expand_product_name_ka_column', 99);
   ```

   Use the migration file name without `.php`. Use a batch number higher than any existing one.

Apply the SQL **before or together with** the code deploy. Code that uses a new table or column fails in production until the SQL has been applied.

## First-time host setup

Confirm on the host: PHP **8.2+**, extensions `pdo_mysql`, `mbstring`, `openssl`, `curl`, `dom`, `fileinfo`, `json`, `ctype`, `xml`, and that the domain’s document root points at **`…/public`** (or the uploaded `public_html` that already is that document root).

1. Copy `.env.production.example` to `.env` on the server. Fill `APP_URL`, MySQL keys, `UBILL_*`, `ADMIN_PHONE`, `ADMIN_PASSWORD`, `ADMIN_PHONES`. No sample secrets are in the template.
   To allow a trusted local machine to sync the catalog through the server, also set unique strong `CATALOG_PROXY_USERNAME` and `CATALOG_PROXY_PASSWORD` values. Keep them private and only use the proxy over HTTPS.
2. From the Laravel root (the `laravel/` directory if using the FTP layout):

```bash
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force
```

`db:seed` creates admin users from `ADMIN_PHONE`, `ADMIN_PHONES`, and `ADMIN_PASSWORD`. Extra shop-contact admins also get the role on OTP login.

3. Storage link:

```bash
php artisan storage:link
```

If the host blocks symlinks, confirm the alternative with DirectAdmin: create `public/storage` as a directory and serve files from `storage/app/public` (order attachments are **not** on the public disk; only logos/carousel/favicon are).

4. Permissions (typical): `storage/` and `bootstrap/cache/` writable by the PHP user.

5. Cron (one line, every minute):

```
* * * * * php /path/to/laravel/artisan schedule:run
```

Replace `/path/to/laravel` with the real path on the host. The schedule currently runs `catalog:sync` hourly.
Admins can also trigger a one-off sync from Admin → Products. That request runs the same command on the web server, so it uses the production server's feed access; no SSH or browser terminal is required.

For local sync through the server, point local `NEOTECH_PRODUCTS_URL` and `NEOTECH_CATEGORIES_URL` to `https://sentra.ge/api/catalog-feed/products` and `/categories`. Set local `NEOTECH_PROXY_HOST=sentra.ge` and `NEOTECH_PROXY_USERNAME` / `NEOTECH_PROXY_PASSWORD` to the production proxy credentials. The command sends those credentials only to that exact HTTPS host.

Each sync writes detailed records to `storage/logs/catalog-sync-YYYY-MM-DD.log`, including per-product field-level before/after values and last-known values for products missing from the feed. Those products are marked out of feed, not physically deleted. Logs are retained for 30 days by default (`CATALOG_SYNC_LOG_DAYS`).

## First run order

1. `php artisan app:doctor` — fix every `FAIL`. `WARN` on `APP_DEBUG`/`APP_ENV` should not appear in production. HTTP **403** on the Neotech feeds means this server IP is not whitelisted.
2. `php artisan catalog:sync` — or point `NEOTECH_*_URL` at local JSON snapshots first if the live feed is blocked.
3. Open `/api/products` and `/` in a browser.

Optional: `php artisan legacy:export` writes `storage/app/exports/legacy-YYYYMMDD-HHMMSS.json` (old forms + CMS pages). Tables are not dropped.

## Rollback

- **Code:** redeploy the previous `main` artifact (FTP upload of the last known good tree). Do not `migrate:rollback` unless you intend to reverse a specific migration you just added.
- **This release’s migrations** add `contact_messages` and `orders.attachment_path` / `attachment_name`. They do **not** drop `forms` or `pages`. Rolling them back removes the new contact table and the new order columns only.
- Keep a copy of `.env` and of `storage/` (private order files live under `storage/app/orders/`).

## Post-deploy smoke test

- Home, catalog, product, cart, login (OTP SMS), checkout, account
- `/forms` and `/services` redirect to `/`
- Contact form (check admin **Messages**)
- Place an order with an attachment; download as owner and as admin; a second user must get 404; `/storage/…` must not serve the new file
- Admin dashboard, orders, products, categories, settings
- `GET /api/products` returns Georgian names
