# SENTRA audit — 2026-12-21

Read-only audit by five agents (security, business logic, backend quality, frontend quality, tests) plus
dependency/lint tooling. No code was changed. Findings are de-duplicated and ranked.
Tags: **[SQL]** needs a hand-applied DB change · **[composer]** needs a vendor/ update on the server (does not deploy via FTP).

## Overall verdict

Better than feared. Money is computed server-side in cents, order idempotency works, admin routes are all behind
`auth:sanctum` + `role:admin`, attachment downloads check ownership, product HTML is purified, and all 106 tests pass.
The real problems are: leaked secrets, outdated dependencies, SMS/abuse controls, a fragile catalog sync, and
"everything in the controller" structure (no Form Requests, Resources, Policies, services).

## Critical

1. **Real secrets committed in `.env.try`** (tracked since `328fe69`, pushed to GitHub): APP_KEY, DB password,
   admin password, Ubill API key + brand id, server IP. → Rotate all of them, `git rm --cached .env.try`,
   ignore `.env.*` except examples, consider purging history.
2. **Outdated PHP dependencies: 135 advisories in 19 packages** [composer]. laravel/framework is v12.20.0
   (1 critical, 3 high, 28 medium); also guzzle, symfony/http-foundation, http-kernel, mime, league/commonmark.
   The critical one (token guard auth bypass) targets the `token` driver, which this app does not use.
   → Needs a vendor/ update path to production (see "Deployment blockers").
3. **Outdated npm dependency:** react-router / react-router-dom have 2 high-severity advisories (open redirect, XSS).
   Fix with `npm audit fix`; it deploys automatically because CI builds the assets.

## High

4. **OTP endpoint sends SMS to any number** (`AuthController.php:107-135`): it never calls `GeorgianPhone::isValid`,
   and the route has no throttle. This allows SMS toll fraud and SMS bombing. → Validate Georgian numbers, add a route throttle and a global daily budget.
5. **`ADMIN_OTP` is a permanent static admin password** (`AuthController.php:31-38,164-166`). Brute force is limited
   only per phone. → Remove it, or allow it only in the local environment.
6. **Hard-coded admin defaults** (`config/admin.php`): if the env var is missing, `ADMIN_PHONES` falls back to a real number,
   `ADMIN_PHONE` falls back to `+10000000000`, and `ADMIN_PASSWORD` to `secret`. → Default to empty; `app:doctor` should warn.
7. **`POST /api/orders` has no throttle.** Each order sends paid SMS to every admin and can store a 20 MB file.
   → Add a per-user throttle; send SMS after the response.
8. **Catalog sync can hide the whole catalog** (`SyncCatalog.php:280-296`). A partial feed, or a feed where every row is malformed,
   marks everything `in_feed=false`. There is no transaction. → Add a minimum-count/ratio guard and wrap the writes in `DB::transaction`.
9. **No overlap lock on catalog sync**: hourly cron + admin button (`AdminCatalogSyncController`, `routes/console.php:11`).
   The admin path also runs inside a web request and can hit `max_execution_time`. → `Cache::lock` + `withoutOverlapping()`.
10. **Logout doesn't revoke the token** (`AuthContext.jsx:38-44`). Tokens live 30 days in localStorage, and there's
    no global 401 handling, so an expired session still looks logged in. → Call `/auth/logout` and add an axios 401 interceptor.
11. **A 409 "total changed" at checkout can loop forever** (`CheckoutPage.jsx:178-186`, `CartContext.jsx:384-396`): one 404
    product breaks `Promise.all`, and the stale `expected_total` is resent. → Use `allSettled` and update the cart from the 409 payload.

## Medium — security / correctness

12. OTP verify limiter is keyed only by phone, so anyone can lock admins out (`AuthController.php:157-170`). Key it by phone and IP.
13. Feed proxy: the auth middleware runs before the throttle, so password guesses are never counted (`routes/api.php:41`). Swap the order.
14. Deploy uses plain FTP (`deploy.yml`, `protocol: ftp`), so credentials and code travel in cleartext. Switch to FTPS if the host allows it.
15. No CSP header. `sanctum:prune-expired` is not scheduled. Admin tokens last 30 days.
16. Contact form can also trigger admin SMS repeatedly. Add a global hourly notification cap.
17. Order status has no transition rules and no `cancelled` state (`AdminOrderController.php`), so revenue stats are unreliable.
18. Malformed query params (array `q`, nested `brand[]`, bad dates) cause 500 errors. LIKE wildcards are not escaped.
19. Order attachment is written inside the DB transaction, so a rollback leaves an orphan file (`OrderController.php:237-245`).
20. Sync memory use: it loads all descriptions, and `ini_set('512M')` may be blocked on shared hosting (unverified).

## Medium — backend structure (Laravel conventions)

21. `OrderController::store` is about 220 lines → `StoreOrderRequest` + `OrderPricer` service + `PlaceOrder` action.
22. `SyncCatalog::handle` is about 350 lines, and its fetch logic is copied in `CatalogFeedProxyController` → FeedClient / Mapper / Synchronizer.
23. No Form Requests anywhere. Validation is inline, and there are home-made "unknown key" checks.
24. No API Resources. Order, product and category payloads are duplicated between public and admin controllers.
25. Duplicated rules: the "active window" check (4×) and the distinct-brand query (5×, which also disagree on `visible()`) → model scopes.
26. Magic status strings → `OrderStatus` enum with a cast (no schema change).
27. N+1 in order creation (`Product::find` in a loop); 4 COUNT queries per status on the dashboard.
28. Missing indexes [SQL]: `orders.status`, `orders.created_at`, `products(in_feed,is_hidden)`, `products.first_seen_at`,
    `contact_messages.handled`. `whereDate()` defeats indexes.
29. `UbillSms` mixes driver, transport and recipients. The API key is in the URL. SMS failures are logged without the exception.
30. Hand-rolled `find()` + 404 everywhere, and no Policies → route-model binding + `OrderPolicy`.
31. Settings catch `\Exception` and leak "run migrations". Public `GET /api/settings` returns every key → use an allow-list.
32. `$guarded = []` on 7 models → explicit `$fillable` (hardening; not exploitable today).
33. Public and admin actions mixed in one controller (PromoCode, Settings). Admin controllers are not namespaced.
34. Rate limiting is hand-written twice → named `RateLimiter::for()` limiters.

## Medium — frontend

35. All admin code ships to every customer (455 KB / 131 KB gzipped, one chunk) → lazy-load `/admin`.
36. Cart context re-renders the whole app every second, and there are many per-component timers.
37. Cart price refresh sends N requests per minute per tab and can hit the public throttle → needs a batch endpoint.
38. Every unknown URL POSTs a promo "visit" (catch-all `/:promoCode`) → check the format first, or move to `/p/:code`.
39. API layer is inconsistent: direct axios/fetch calls everywhere, no shared instance or timeout.
40. Fetch races and missing cleanup in admin sections and ProductPage. No ESLint, so hooks-deps bugs go unnoticed.
41. Cart is restored in an effect, which flashes "empty" and can wipe the cart under StrictMode. Stale "promo expired" notice locks checkout.
42. Oversized components (CartContext 460 lines, CatalogPage, CheckoutPage, ProductsSection, `ui.jsx` grab-bag). Money formatting is duplicated.

## Low (selected)

- Verify response reveals why an OTP failed. Admin role is never revoked when a phone leaves the config. Phone-variant
  matching prefers an admin account.
- Brand promotion and promo code stack (90% + 90% = 1% of price). Confirm the business rule.
- Promo codes have no usage limits [SQL if added]. `end()` overwrites `ends_at` on already-expired codes.
- Dashboard buckets by UTC day, not Asia/Tbilisi. Merged quantity over 99 is capped silently, then returns a 409.
- `svg` is listed in the upload `mimes` but the `image` rule blocks it (dead config). The 50 MB logo limit is excessive. No CORS config (default `*`).
- `env()` used outside config (`AppDoctor.php:206`). No `withExceptions` JSON rendering for `/api`.
- Accessibility: the cart drawer has no focus trap/Escape/inert, buttons are nested in links, errors lack `role="alert"`.
- Order `client_token` is not saved across a reload. `crypto.randomUUID` needs HTTPS. Logout leaves the cart for the next user.
- Strings hard-coded outside `i18n.js`. Dead code: ExampleTests, `inspire` command, `admin.password`.

## Tests and tooling

- 106 tests / 764 assertions pass (when run as container root). As the `sail` user, 21 fail because
  `storage/framework/testing/disks` is mode 700, which is an environment issue.
- Untested: logo/favicon uploads; 403 checks on admin write routes (products, categories, settings, promotions);
  the sync guard cases; promo edge cases (not started yet, deactivated mid-order, no eligible items); unit tests for
  `PromoDiscountAllocator` and `BrandPromotions`; logout revocation; OTP expiry and reuse.
- Pint: 24 files with style violations (formatting only).

## Deployment blockers to decide on

- **vendor/ updates**: finding 2 can't be fixed until there's a way to get an updated `vendor/` to production
  (for example, CI builds vendor and uploads it as a zip that a small one-off script extracts, or a manual FTP upload).
- **Secret rotation** (finding 1) is a manual task for you: the Ubill dashboard, the hosting DB password and APP_KEY.

## Suggested fix batches

1. **Stop the bleeding** (small, no schema): rotate secrets and untrack `.env.*`; validate OTP phones; throttle OTP, verify
   and orders; restrict or remove `ADMIN_OTP` and the config defaults; swap the proxy throttle order; `npm audit fix`.
2. **Catalog sync safety**: count guard, transaction, lock, `withoutOverlapping`.
3. **Auth / frontend session**: logout revocation, 401 interceptor, shared API client, checkout 409 recovery.
4. **Dependency upgrade path**: decide how vendor/ reaches production, then upgrade Laravel/Symfony/Guzzle.
5. **Backend structure**: Form Requests and Resources one controller at a time; OrderPricer/PlaceOrder; SyncCatalog split;
   enums, scopes, `$fillable`, indexes [SQL].
6. **Frontend structure**: lazy admin, CartContext split and perf, ESLint, fetch hook, component splits.
7. **Low-severity clean-up** and the missing tests listed above (each batch also adds its own tests).
