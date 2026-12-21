# Testing

| What | Command | Database |
|---|---|---|
| Unit + feature tests (Pest) | `php artisan test` | `hellosquare_test` (from `phpunit.xml`) |
| Browser tests (Playwright) | `npx playwright test` | `hellosquare_e2e`, **wiped and re-seeded on every run** |
| Code style | `vendor/bin/pint` | — |
| Static analysis | `vendor/bin/phpstan analyse` | — |

## One-time setup for browser tests
Create the browser-test database once and give the app's database user access (MariaDB):

```sql
CREATE DATABASE hellosquare_e2e CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL ON hellosquare_e2e.* TO 'hellosquare'@'localhost';
```

Then `npx playwright install chromium` and `npm run build`. Playwright starts its own server on
`http://127.0.0.1:8001` in demo mode, so your normal dev server and data are never touched.
Use another database name with `E2E_DB_DATABASE=...`.

## Browser tests against your own demo server

The same tests can check a live site running in demo mode (they place real test orders, so never
point them at a shop with real customers):

```sh
E2E_URL=https://demo.myshop.com E2E_ADMIN_PATH=office-7k E2E_STAFF_PASSWORD='...' npx playwright test
```

`E2E_STAFF_PASSWORD` is the password of the demo staff accounts (`<role>@demo.hellosquare.test`).
On a server that already has many orders from your IP, the fraud check may ask for an advance
payment instead of an SMS code, so the "risky number" test can fail there; that is the fraud rules
working, not a bug.

## Lots of sample data

`php artisan hellosquare:demo-fill --products=300 --orders=1000 --reviews=600` adds products (reusing the
demo photos), orders (through the real checkout rules) and reviews. It refuses to run unless
`APP_MODE=demo`. Use it before performance or load tests.

## Pricing matrix

`tests/Feature/Matrix/PricingMatrixTest.php` places 300 seeded order combinations (product type,
quantity, offer, coupon, area, product delivery rule, shop free-delivery limit, buyer) with the real
checkout and checks totals, delivery, coupons, stock and repeat submissions. For many more:
`APP_ENV=testing DB_DATABASE=hellosquare_test CACHE_STORE=array php artisan hellosquare:matrix --count=5000`
(add `--seed=N` to repeat a run). It refuses any database whose name does not end in `_test` or `_e2e`,
rolls every order back, and on the first broken rule prints the seed, the combination and the rule.

## Rules
- Tests never call real APIs: use `Http::fake()` and the Mock drivers.
- Purchase tracking tests must prove incomplete checkouts and unpaid prepaid orders never count.
