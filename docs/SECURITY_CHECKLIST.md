# Security Checklist

Reviewed at the end of every phase. ✅ = implemented and tested · 🟡 = partial · ⚪ = not yet applicable.
Passing this checklist does **not** prove the application is secure (see KNOWN_ISSUES.md).

| Area (OWASP Top 10 2021 / ASVS) | Control | Status | Where / test |
|---|---|---|---|
| A01 Broken access control | Every admin route has `can:` middleware | ✅ | `routes/admin.php`, `AdminAuthorizationTest` |
| A01 | Livewire actions re-check permission | ✅ | `#authorize` in each action, `EmployeeManagementTest` |
| A01 | No privilege escalation (grant only what you hold; no self-edit; Super Admin protected; last Super Admin kept) | ✅ | `AccessManager`, `PrivilegeEscalationTest` |
| A01 | IDOR: Livewire record IDs are `#[Locked]` | ✅ | Employees/Roles forms |
| A02 Cryptographic failures | Passwords hashed (bcrypt via `hashed` cast) | ✅ | `User` |
| A02 | Secrets in settings encrypted with APP_KEY, never sent to browser | ✅ | `SettingsRepository`, `SettingsTest` |
| A03 Injection | Eloquent/query builder only, no raw SQL with input | ✅ | code review |
| A03 XSS | Blade escaping; colour values validated by regex before use in `<style>` | ✅ | `brand-style`, `SettingsTest` |
| A04 Insecure design | Demo data/accounts blocked in production | ✅ | `AppMode`, `StaffLoginTest`, `SettingsTest` |
| A05 Misconfiguration | `hellosquare:doctor` checks APP_DEBUG, HTTPS, env, secure cookies | ✅ | `InstallAndDoctorTest` |
| A05 | Security headers (nosniff, frame, referrer, permissions policy); admin noindex/no-store | ✅ | `SecurityHeaders` |
| A05 | Content-Security-Policy: base-uri, object-src none, frame-ancestors, form-action, upgrade-insecure-requests (no script allow-list, see D-041) | 🟡 | `SecurityHeaders`, `SecurityHardeningTest` |
| A06 Vulnerable components | `composer audit`, `npm audit`, Dependabot | ✅ | `.github/workflows/ci.yml` |
| A07 Auth failures | Login throttling per email+IP and per IP | ✅ | `StaffLoginTest` |
| A07 | Optional TOTP 2FA, recovery codes, password re-entry for 2FA changes | ✅ | `Profile` |
| A07 | Inactive staff signed out immediately | ✅ | `EnsureStaffIsActive` |
| A07 | Session fixation: Laravel regenerates session on login | ✅ | framework |
| A08 Integrity | Payment callbacks verified server-side, idempotent; unique TrxIDs; amount re-checked | ✅ | `PaymentService`, Payments tests |
| A08 | Courier webhooks need a secret URL token (`hash_equals`) | ✅ | `routes/webhooks.php`, Shipping tests |
| A08 | Prices, discounts, delivery and stock recomputed on the server | ✅ | `PricingEngine`, `PlaceOrder`, Checkout tests |
| A09 Logging | Audit log for sensitive admin actions, secrets redacted | ✅ | `AuditLogger` |
| A10 SSRF | Outbound HTTP only to fixed provider hosts (couriers, gateways, SMS, ad platforms, Anthropic). Exception: the OpenAI-compatible AI address, which only staff with `settings.manage` can set | 🟡 | `OpenAiCompatibleProvider`, D-040 |
| Uploads | Raster images only (no SVG), size/dimension limits, random names, MIME-derived extension | ✅ | `Business`, `SettingsTest` |
| Rate limits | Checkout, OTP, order tracking, reviews, AI assistant, search, feeds | ✅ | Checkout/Fraud/Reviews/ContentSeoTracking/Recommendation tests |
| A03 XSS | Reviews, pages, banners: text escaped, page HTML sanitised, banner links only `/` or `http(s)://` | ✅ | `ReviewTest`, `ContentSeoTrackingTest` |
| Privacy | Phones masked without `customers.view-phone`; tracking consent option; incomplete checkouts pruned | ✅ | Customers/Reviews/Tracking tests, `hellosquare:prune` |
| Configuration | No business data, keys or pixels built in; all from admin (encrypted) or `.env` | ✅ | `OwnerConfigurationTest` |
| Proxy spoofing | Trusted proxies limited to Cloudflare ranges | ✅ | `config/trustedproxy.php` |
