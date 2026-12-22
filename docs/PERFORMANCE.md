# Performance on a 1 GB server

HelloSquare is built to run a real shop on a 1 GB RAM VPS (Debian 12/13) behind Cloudflare.
This page shows what one request costs, how memory is shared, and how to measure your own server.

## What one page costs (measured)

Measured with `php artisan hellosquare:benchmark` on the demo data (12 products), developer laptop,
PHP 8.3 **without OPcache** (a server with OPcache, which the installer enables, is faster still).
Median of 5 requests per page.

| Page | Time | Database queries | Peak PHP memory |
|---|---|---|---|
| Home | 56 ms | 18 | 44 MB |
| Shop (all products, before the detail filters) | 28 ms | 12 | 44 MB |
| Search | 36 ms | 21 | 44 MB |
| Product page | 36 ms | 27 | 46 MB |
| Cart | 13 ms | 4 | 44 MB |
| Checkout | 13 ms | 5 | 44 MB |
| Order tracking | 17 ms | 10 | 46 MB |
| sitemap.xml (cached) | 3 ms | 3 | 44 MB |
| Product feed (cached) | 8 ms | 9 | 44 MB |

With 5,000 products, 5 filterable details and 8 brands (2026-12-22, Docker on a laptop, second-fastest of 4 requests): shop 86 ms,
category 93 ms, category with filters 91–112 ms, search 102 ms; 18 queries (search 21). Half of that is the one query
that collects the details to offer.

Query counts do not grow with the number of products on a page: `tests/Feature/Storefront/PageBudgetTest.php`
fails the build if a page goes over its budget (home ≤ 25, shop ≤ 18, search ≤ 25, product ≤ 32).

What keeps it light:
- No Redis, Elasticsearch or Node server: MariaDB FULLTEXT search, database cache/queue/sessions.
- Images are resized to WebP **once at upload**; pages never resize images.
- Settings, menus, sitemap, product feed, related products and AI answers are cached.
- Card data for every home-page row is loaded in one batch.
- Pixels and analytics run in the visitor's browser; only Purchase/Refund go server-side, through a queue.
- Static files (CSS, JS, fonts, images) are long-cached and served by Nginx and Cloudflare, not PHP.

## Memory plan for 1 GB

| Part | Setting (installer default) | Memory |
|---|---|---|
| MariaDB | `innodb_buffer_pool_size=192M`, `max_connections=40`, performance schema off | ~250 MB |
| PHP-FPM | `pm=ondemand`, `pm.max_children=6`, ~45 MB each when busy | up to ~270 MB |
| Queue worker | 1 process, restarts every 500 jobs / 1 hour, `--memory=128` | ~60 MB |
| Nginx | 1 worker | ~10 MB |
| Debian | | ~120 MB |
| **Swap** | 1 GB swap file (safety net, `vm.swappiness=10`) | — |

Six PHP workers serve about 6 pages at the same moment. At ~50 ms per page that is roughly
100 pages per second in theory; a realistic busy shop needs far less. With Cloudflare caching
static files, most visitors' requests never reach the server.

If you have **2 GB or more**, raise `pm.max_children` (about 1 per 60 MB you can spare) and
`innodb_buffer_pool_size` (up to half the RAM).

## A busy shop (measured 2026-12-01, developer laptop)

`php artisan hellosquare:demo-fill --products=300 --orders=1000 --reviews=600` (demo mode only) adds a
realistic amount of data. With 329 products, 1,012 orders and 608 reviews, after `php artisan optimize`:

| Page | Median | Queries | Memory |
|---|---|---|---|
| Home | 134 ms | 22 | 48 MB |
| Shop | 54 ms | 12 | 48 MB |
| Search | 40 ms | 19 | 46 MB |
| Product | 40 ms | 23 | 50 MB |
| Cart / Checkout | 19–20 ms | 4–5 | 46–48 MB |

Use the same command on a demo server before running `scripts/loadtest.sh`.

## Measure your own server

```sh
# What one request costs (run on the server, after deploy)
php artisan optimize
php artisan hellosquare:benchmark

# Many visitors at once (run from ANOTHER computer, never on the shop server)
scripts/loadtest.sh https://your-shop.com 20 300
#                   address               visitors-at-once  total-requests
```

Watch the server while the load test runs: `htop` (memory, CPU) and
`sudo tail -f /var/log/nginx/error.log`. Healthy: no swap growth, no 502 errors, median
under 300 ms. If memory runs out, lower `pm.max_children` by 1–2.

Only test shops you own. A load test against someone else's site is an attack.

## Measured on a real server (2026-12-01)

Alibaba Cloud Simple Application Server, Jakarta: 2 vCPU, 1 GB plan (701 MB usable), Debian 12,
installed with `scripts/install.sh` (6 PHP workers, 192 MB database cache, 1 GB swap), no Cloudflare.
Empty production shop. Test from Bangladesh over the internet, 10 visitors at once, 150 requests per page:

| Page | Requests/second | Median | 95% under |
|---|---|---|---|
| Home `/` | 18 | 408 ms | 1.9 s (first requests warm the cache) |
| Shop `/shop` | 29 | 324 ms | 433 ms |
| Search, order tracking | — | ~250–290 ms | rate limited after a few requests per visitor (HTTP 429), as intended |

All successful; memory afterwards: 238 MB available, 34 MB swap used. Most of the time is the
network distance Bangladesh → Jakarta; Cloudflare caching of images, CSS and JS reduces it further.
Not measured yet: a shop with thousands of products.
