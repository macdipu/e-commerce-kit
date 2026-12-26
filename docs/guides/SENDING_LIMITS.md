# Sending limits: keep SMS and email costs under control

Set these in **Admin → Settings → SMS** and **Admin → Settings → Email**. Nothing is limited until you fill something in.

## Limits of one account

Open an account with **Edit**. You can set a limit a day, a week and a month, in any combination. Empty = no limit.

- When an account reaches a limit, the shop uses the next account in your list. In the next day, week or month it goes back to
  the first one by itself.
- If "If one fails or is full, use the next" is off, sending stops at the limit instead.
- **Month starts on day**: choose the day your plan starts again, if that is not the 1st.
- The line with a star (*) says what the company's free or small plan gave when this was written. Nothing is filled in for you:
  check your own plan and decide yourself.
- Set limits a little below your plan. The shop counts only what it sends itself, not what other programs send through the
  same account. A company may also start its day at another hour than the shop does.

Example: Brevo first with 290 a day, Resend second with 95 a day and 2,900 a month.

## SMS: price and budget

Enter the **price of one SMS** at each provider (at most two digits after the point; round up) and a **budget for all SMS a month**.
When the money is used, no SMS goes out until the next month. A provider without a price is not counted: the page tells you.

A long text is charged as 2 or more SMS. English holds 160 letters in one; as soon as there is one Bangla letter, only 70. The page
shows the count beside each text, and the limits count the same way. In English messages the shop writes "Tk", because the ৳ sign
makes a message as costly as a Bangla one.

**Suggested savings** chooses English and leaves only "shipped" and "cancelled" on. You see the changes first; press Save to keep them.

## When the limits are reached

| Choice | SMS | Email |
|---|---|---|
| Order messages | skipped (start), or wait | wait (start), or skipped |
| Wait at most | 24 hours | 24 hours |
| Kept for | verification codes, 20% | password resets, 5% |
| Warn me at | 80% | 80% |

- Waiting messages are sent within about five minutes after there is room. They need the scheduler (cron) to run.
- Verification codes never wait. When even their part is used up, checkout asks for a confirmation call instead, and signing in with
  a code does not work until there is room again. With a small budget, keep a larger part for codes.
- SMS you type yourself and "back in stock" messages count as ordinary ones. People on a "back in stock" list stay on it.
- Warnings come in the bell of the admin panel, and on Telegram if you use it (Settings → Telegram → "Email or SMS limit almost or
  fully used"; tick it if you saved your Telegram choices before this version).

Only staff who may change these settings see them. Every change is in the activity log.
