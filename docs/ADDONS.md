# Add-ons

Add-ons add features to HelloSquare without editing core files, so shop updates never overwrite them.
The core never checks whether a particular add-on is installed: an add-on that is present registers
itself; one that is absent is simply not there.

## Where add-ons live

| Folder | Used for |
|---|---|
| `addons/<slug>/` | add-ons shipped with HelloSquare |
| `storage/app/addons/<slug>/` | add-ons installed later (kept across updates) |

Switch an add-on off without deleting it: `HELLOSQUARE_ADDONS_DISABLED=phone,print-pack` in `.env`.

## What is in an add-on

```
my-addon/
  addon.json                 {"slug", "name", "tier": "free"|"pro", "version", "description", "namespace", "provider"}
  src/                       PHP classes (PSR-4 under "namespace"); the service provider lives here
  routes/admin.php           admin pages (the core adds the admin address, "admin." names and staff checks)
  routes/webhooks.php        /webhooks/... endpoints (no session, no CSRF)
  routes/web.php             shop pages
  resources/views/           Blade views, used as "<slug>::view-name"
  database/migrations/       run by `php artisan migrate`
  public/                    built JS/CSS/images, served by addon_asset('<slug>', 'file.js')
  tests/                     Pest tests (run with the core's tests)
```

The service provider extends `App\Addons\AddonServiceProvider`, sets `$slug`, and calls `bootAddon()` in
`boot()` (views, migrations, routes). Then it uses the core's hooks (`$this->hooks()`):

| Hook | Adds |
|---|---|
| `permission(new AddonPermission(value, label, group, defaultRoles))` | a permission in Roles & permissions |
| `menuItem(group, item, after)` | a sidebar item (`group` null = top group, or e.g. "Settings") |
| `slot(name, view, data)` | a view at a named place in a core page |
| `landingTemplate(key, template)` | a landing-page template |
| `printDesign(row, view)` | an invoice or sticker design |

Slots in the core: `admin.body.end` (every admin page), `order.show.calls` (order page, gets `$order`).
A new slot is one line in a core view: `@addons('slot.name', ['order' => $order])`.

## Rules
- Same rules as the core (see `CLAUDE.md`): permissions on every route and action, server-side prices,
  secrets never sent to the browser, tests for every feature.
- Use permission names, never role names. Check permissions with `$user->can('my.permission')`.
- Ship built browser code in `public/`; shops do not run npm.
