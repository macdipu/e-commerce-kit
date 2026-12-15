# Accounts, passwords and getting back in

Every kind of user, every way to sign in, and what happens when something is lost.
Shop owner settings: **Admin → Settings → Customer sign-in** (shoppers) and **Employees** (staff).

## Shoppers

| Way in | How |
|---|---|
| SMS code | Mobile number → 6-digit code. The account is made on the first sign-in. |
| Password | "Create an account" (number confirmed once by SMS code), then mobile number **or** email + password. |
| Google | "Continue with Google", then add a mobile number (confirmed by SMS code) so orders show up. |
| No account | Order as a guest; follow it on Track Order with the order number and phone. |

Orders belong to the **mobile number**. Shoppers stay signed in until they sign out.

**My account → Sign-in & security** lets a signed-in shopper:
- change name and email (an email another account signs in with is refused);
- **change mobile number**: a code goes to the new number; guest orders already on that number join the account;
  a number that has its own account is refused; a **blocked** shopper cannot change number;
- **set or change password**: needs the current password, or (no password yet) a code to their own number;
- **disconnect Google**: only when they can still get in by SMS code or password;
- **sign out other devices**;
- **close the account**: needs the password, or a code, or (Google-only) typing CLOSE. Details, addresses and
  wishlist are removed. A shopper with orders keeps an anonymous record with only the number, because the shop
  needs the orders; a shopper with no orders is removed completely.

Changing the password or the number signs out every other device.

| What happened | What to do |
|---|---|
| Forgot password | "Forgot password?" → code to the number → new password (other devices signed out). |
| Lost Gmail access | Sign in with an SMS code or the password; same number = same orders. A Google-only shopper without a number cannot get back in: the page warns them to add one. |
| Lost the phone, kept the SIM | Nothing changes. |
| Lost the number (SIM gone) | Password sign-in and Google still work. To move the account: **Admin → Customers → the customer → Change number** (staff check who it is and write a reason; the customer is signed out everywhere). |
| Got a new number | Signed in: Sign-in & security → Change number. Signed out: ask the shop (as above). |
| Someone else may be signed in | Sign-in & security → Sign out others. Staff can also press **Sign out everywhere** on the customer page. |
| SMS not working | SMS code sign-in hides itself. Password sign-in still works; new password accounts and resets wait for SMS. |

Limits: a code lasts 5 minutes, 5 wrong tries per code, 3 codes per number per 10 minutes, daily limits in
Settings → Customer sign-in. Password: 8 wrong tries per account → 15 minutes wait.

## Staff (owner, admins, employees)

- Email + password only. No public sign-up: an admin adds people in **Employees**.
- Two-step verification (authenticator app) in **My profile**, with one-time recovery codes. The owner can make it
  required for anyone.
- Changing your own password signs out your other devices. Changing your sign-in email asks for your password.

| What happened | What to do |
|---|---|
| Forgot password | Sign-in page → "Forgot password?" → email link (needs **Settings → Email** set up; the page says so if not). Or another admin: **Employees → the person → new password** (they are signed out everywhere). |
| Lost the authenticator phone | Sign in with a recovery code, then set two-step up again. |
| Lost phone **and** recovery codes | Another admin: **Employees → the person → Reset two-step** (asks for the admin's own password; recorded in the activity log). An admin cannot do this for a Super Admin. |
| Employee leaves | Employees → switch the account off. They are signed out on their next click. |
| Worried someone is signed in as you | My profile → Signed-in devices → sign out. |

## Locked out of the admin

When the owner (or the only Super Admin) cannot get in at all: forgot the password and email is not set up,
lost the authenticator and the recovery codes, or the account was switched off. Someone with access to the
server runs:

```sh
cd /var/www/hellosquare
php artisan hellosquare:rescue-admin                      # shows the Super Admins
php artisan hellosquare:rescue-admin you@example.com      # asks for a new password (typed twice)
php artisan hellosquare:rescue-admin you@example.com --generate --reset-two-step --activate
```

- `--generate` makes a strong password and shows it once. Or set `HELLOSQUARE_ADMIN_PASSWORD` for unattended use
  (never pass a password as an option: other users of the server could see it).
- `--reset-two-step` turns two-step off; if it is required, it is asked for again after signing in.
- `--activate` switches the account back on. `--super-admin` also makes the person a Super Admin.
- `--keep-password` changes nothing about the password.

The person is signed out everywhere and the rescue is written to the activity log. Demo accounts can never be
rescued on a live shop.
