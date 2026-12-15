# HelloSquare — instructions for AI coding agents

HelloSquare is an open-source Bangladeshi e-commerce starter kit (Laravel 13 modular monolith, Livewire 4, Tailwind 4, MariaDB). Many users are non-programmers working through AI agents: keep changes small, safe and explained in plain English.

## Read first
1. `docs/PROJECT_STATUS.md` — current phase and state.
2. `docs/NEXT_STEPS.md` — what to do next.
3. `docs/ARCHITECTURE.md` and `docs/DECISIONS.md` — before any structural change.
4. `docs/design/ADMIN-DESIGN-SYSTEM.md` — before building or changing any admin page (copy the owner's design exactly).

## Commands
```sh
composer install && npm install
php artisan migrate --seed          # demo data only when APP_MODE=demo
npm run build                       # or: npm run dev
php artisan test                    # Pest
vendor/bin/pint                     # format
vendor/bin/phpstan analyse          # static analysis
```

## Non-negotiable rules
- Code lives by business area in `app/Domain/<Module>`; external services go behind a contract + driver, each with a Mock driver.
- Never trust browser values: recompute prices, discounts, delivery charges, stock and totals on the server.
- Payment success only from server-to-server verification; callbacks are idempotent.
- Money is integer poisha (`BIGINT UNSIGNED`), never float.
- Every admin route/action checks a granular permission (`can:` + policies), including inside Livewire actions. Never hard-code role names in checks.
- Secrets live in `.env` or encrypted settings; never commit them, never send them to the browser, never log them.
- Purchase tracking events fire only for real orders/verified payments, never for incomplete checkouts.
- Do not remove the "Powered by HelloSquare" credit (NOTICE, AGPL-3.0 section 7(b)).
- Conventional Commits; small commits; update `docs/PROJECT_STATUS.md`, `docs/DEVELOPMENT_LOG.md` and `docs/NEXT_STEPS.md` at the end of each session.
- A feature is done only with backend logic, validation, authorization, error handling, tests, responsive UI and docs.
