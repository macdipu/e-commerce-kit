# Contributing to E-Commerce Kit

Thank you for helping! Beginners and AI-assisted contributors are welcome.

## Workflow
1. Open or pick a GitHub Issue first and describe what you plan to change.
2. Branch from `develop`: `feature/<short-topic>` or `fix/<short-topic>`.
3. Keep commits small and use [Conventional Commits](https://www.conventionalcommits.org/):
   `feat:`, `fix:`, `docs:`, `test:`, `perf:`, `refactor:`, `security:`, `chore:`.
4. Run checks before pushing:
   ```bash
   vendor/bin/pint            # code style
   vendor/bin/phpstan analyse # static analysis
   php artisan test           # Pest tests
   ```
5. Open a pull request into `develop`. Explain *what* and *why*, and link the issue.

## Licence of your contribution
- Only send code, text and images you wrote yourself or that have a compatible open-source licence.
  Say where anything else came from.

## Rules
- Never commit `.env`, API keys, passwords, customer data or production config.
- All prices, totals and permissions are enforced on the server - never trust the browser.
- Every new external integration needs: a contract implementation, a Mock driver, HTTP-faked tests and docs.
- A feature is done only with backend logic, validation, authorization, error handling, tests, responsive UI and docs.
- Read `docs/ARCHITECTURE.md` and `docs/DECISIONS.md` before structural changes; add a decision entry if you change architecture.
- Do not copy code, text or images from other stores or themes.
