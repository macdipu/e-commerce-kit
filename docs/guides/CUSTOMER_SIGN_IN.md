# Customer sign-in

Shoppers never need an account to order. Signing in only fills in their details at checkout and shows
**My orders**. The shop owner chooses the ways to sign in in **Admin → Settings → Customer sign-in**
(permission: *Manage settings*). The sign-in page at `/account` shows only the ways switched on.

| Way | What the shopper does | Needs |
|---|---|---|
| **SMS code** (default, recommended) | Types their mobile number, gets a 6-digit code. No password. An account is made on the first sign-in. | SMS set up (Settings → SMS). One SMS per sign-in. |
| **Mobile number or email + password** | Creates an account at `/account/register` (number confirmed once by SMS code), then signs in without SMS. "Forgot password?" resets by SMS code. | SMS set up for new accounts and resets. |
| **Continue with Google** | One tap with their Google account. Afterwards they add and confirm a mobile number once to see their orders. | Your own free Google keys (below) and a real HTTPS domain. |

While SMS is not set up, SMS code sign-in, new password accounts and password resets are hidden.

## Google keys (5 minutes)
1. Open [Google Cloud → Credentials](https://console.cloud.google.com/apis/credentials) and create a project if asked.
2. Set up the **OAuth consent screen** if asked: app name = your shop name, type = External.
3. **Create credentials → OAuth client ID → Web application.**
4. **Authorised JavaScript origins:** your shop address, e.g. `https://myshop.com`.
5. **Authorised redirect URIs:** `https://myshop.com/account/google/callback` (the admin page shows the exact address).
6. Paste the **Client ID** and **Client secret** in Settings → Customer sign-in and save. The secret is stored encrypted.

## How it is kept safe
- Shoppers sign in on a separate `customer` guard; staff accounts are never touched.
- A mobile number is trusted only after an SMS code; Google accounts are not joined to old orders by email
  (emails typed at checkout are not confirmed). When a Google user confirms a number that already has orders,
  the Google sign-in moves onto that shopper.
- Password sign-in allows 5 tries a minute per login and IP; the error never says which part was wrong.
- Passwords are hashed; a reset signs out "keep me signed in" on other devices.
