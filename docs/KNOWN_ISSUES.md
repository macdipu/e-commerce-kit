# Known Issues, Risks & Limitations

## Major risks (Phase 1 assessment)

| # | Risk | Impact | Mitigation |
|---|---|---|---|
| R1 | **1 GB RAM** — PHP-FPM + MariaDB + worker compete for memory | OOM kills under traffic spikes | Strict budgets (ARCHITECTURE §7), `pm=ondemand`, 1–2 GB swap as safety, Cloudflare caching of static assets, load test in Phase 13, documented upgrade to 2 GB |
| R2 | **Server in Jakarta**, customers in Bangladesh | ~70–120 ms extra network latency per dynamic request | Cloudflare serves static files from Dhaka edge; minimise round trips (server-rendered pages, few requests). Consider Singapore/Mumbai region if latency tests disappoint |
| R3 | **Bulk SMS BD has no public API docs** | Wrong params / Bangla encoding issues | Endpoints verified to exist; must test with owner's real account (`type=unicode` for Bangla unverified). Mock driver until then |
| R4 | ~~Carrybee has no public developer docs~~ | Resolved 2026-12-06: owner supplied the official v2 guide; driver built, untested with real keys | Owner adds Carrybee API keys and tries one sandbox booking |
| R5 | **bKash live base URL & IPN signature not publicly documented** | Integration may differ in production | Implement against sandbox; confirm live URL with bKash merchant onboarding; rely on execute/query APIs, not IPN, for truth |
| R6 | **Steadfast fraud-check quota is small** (429 when exceeded) | Fraud signal unavailable | Cache per phone (TTL configurable), only call for COD orders above threshold, fallback rules |
| R7 | **Pathao docs are behind merchant login**; cancel / success-rate endpoints unverified | Partial feature set | Build only verified endpoints; owner can share official docs |
| R8 | **aamarPay has no public refund API** | Refunds manual | Admin records manual refunds |
| R10 | Privacy / data protection for phone numbers, addresses and incomplete checkouts | Legal & trust risk | Permission-gated phone visibility, retention purge jobs, consent settings for tracking, privacy policy template. Owner should get local legal advice |
| R11 | Demo content accidentally live (fake reviews, mock payments) | Misleading customers | `APP_MODE` production guard, demo reviews flagged and blocked in production |
| R12 | Non-programmer users running servers | Insecure deployments | Opinionated install script, `hellosquare:doctor` checks (APP_DEBUG off, HTTPS, permissions), clear docs |
| R13 | Masking SMS sender ID needs registration (operators block unregistered IDs since 2025-09-08, per vendor guides) | SMS not delivered | Document requirement; non-masking default |

## Known bugs
None open.

## Limitations
- Security review 2026-12-07, left open on purpose (owner decisions):
  - **Git history holds personal data** (owner's address and phone, real customer numbers, one courier fraud
    report) in old test fixtures. The files are clean now; history must be rewritten or the public repository
    started from a fresh history before launch.
  - **Shared-hosting setup is "first browser wins"**: the setup key is asked only for a database on another
    server, so a stranger (in practice another customer of the same host, with their own local database) who
    opens `/setup` first can finish it. Asking for the key always would close this at the cost of one more step.
  - **Updates are not signed**: the checksum comes from the same GitHub release as the ZIP, and automatic install
    is on by default. Anyone who can publish a release controls every shop. Needs a signing key kept off GitHub.
  - An early "failed" payment return makes a later real success for the same attempt be ignored (needs the
    attempt ID only the payer has). Staff editing an old pre-order may still take all its lines below zero stock.
  - Admin-only outbound checks (Website "check address", AI base URL) can reach internal addresses.
  - `server-helper.sh` writes `http2 on;`, which needs nginx 1.25+; Debian 12 ships 1.22. Check HTTPS on Debian 12.
  - New server-script changes (helper, backup copy, automatic updates) are not yet tried on a real server.
- `scripts/install.sh`, `deploy.sh` and `backup.sh` are verified on Debian 12 (Alibaba Cloud, 1 GB); Debian 13 is not yet tested on a real server.
- Load test so far only on an empty shop (see PERFORMANCE.md).
- The Content-Security-Policy has no script allow-list (D-041).
- Sitemap and product feed are cached for 1 hour: new products appear in them within an hour.
- Starter policy pages are templates, not legal advice; owners should review them.

## Unverified integrations (need owner accounts)
- Meta CAPI, GA4 Measurement Protocol, TikTok Events API payloads are built from official docs but not tested against live accounts; TikTok's phone hashing format (E.164 with "+") is unverified. Use the platforms' test event codes first.
