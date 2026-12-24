# Security Policy

## Supported versions
E-Commerce Kit is in early development. Only the latest commit on `main` receives security fixes until v1.0.0.

## Reporting a vulnerability
**Please do not open a public issue.** Use GitHub's private reporting:
*Repository → Security → Report a vulnerability*.

Include: affected version/commit, steps to reproduce, impact, and a suggested fix if you have one. We aim to acknowledge within 7 days.

## Scope highlights
Payment callback manipulation, order data exposure (IDOR), privilege escalation in the admin panel, XSS in reviews/CMS/landing pages, credential leakage and webhook replay are treated as high priority.

## For store owners
- Keep `APP_DEBUG=false` and `APP_MODE=production` on live sites.
- Never share your `.env` file or `APP_KEY`. Back up `APP_KEY` safely: encrypted settings cannot be recovered without it.
- Update regularly (`git pull` + deploy script) to receive fixes.
- Passing automated tests does not prove an installation is secure. Known limitations are listed in `docs/KNOWN_ISSUES.md`.
