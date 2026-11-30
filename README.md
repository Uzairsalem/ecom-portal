# ECOM PORTAL — self-hosted e-commerce operations dashboard

A small PHP + MySQL (or SQLite for local testing) dashboard for COD e-commerce: orders and statuses, courier COD settlement, products and stock, expenses, accounts, receivables and reports, with multi-country workspaces and per-user permissions.
UI: light grey page and white rounded cards, lime accent by default (change it under Settings → General → Accent colour: Lime, Teal, Indigo, Amber, Rose). Light theme is the default; the dark toggle is kept. The sidebar starts folded. Dashboard greeting uses the signed-in name. Order pages have a stage-based progress timeline. ⌘/Ctrl+K quick search. Respects reduced-motion. No build step, no CDNs, CSP-friendly (`script-src 'self'`). Site-label badges are saved in Settings but not shown in this layout.

Licensed under the MIT License (see `LICENSE`).

The examples in this repo use a fictional shop, **Northwind Goods** at `https://dashboard.example.com`.

## Requirements
- PHP 8.1+ with `pdo_mysql` (or `pdo_sqlite`), `mbstring`, `gd`
- MySQL/MariaDB (production) or SQLite (local)
- Apache/LiteSpeed with `.htaccess` rewrites (or set `pretty_urls` to `false`)

## Layout
```
public_html/      web root (index.php, assets/)
ecomdash_app/     app code, kept OUTSIDE the web root
  config.sample.php  -> copy to config.php
  storage/        writable: sessions, uploads, logs, cache (empty in git)
```
If your host only lets you upload into the web root, put the app at `public_html/_app/` instead; `index.php` finds it and `.htaccess` blocks web access to it.

## Install
1. Create a database and user.
2. `cp ecomdash_app/config.sample.php ecomdash_app/config.php` and set `base_url`, `db.name`, `db.user`, `db.pass` (and `timezone`, `currency`).
3. Upload `public_html/*` to your web root and `ecomdash_app/` beside it.
4. Make `ecomdash_app/storage` and its sub-folders writable by PHP (e.g. 755).
5. Open `https://dashboard.example.com/install`, enter the business name and create the first admin. Then set `'installer_enabled' => false`.
   CLI alternative: `php ecomdash_app/cli/install.php --email=admin@example.com --password=change-me-please --name="Admin"`

## Local try-out (SQLite)
```
cp ecomdash_app/config.sample.php ecomdash_app/config.php
# set 'driver' => 'sqlite' and 'base_url' => 'http://127.0.0.1:8080'
php ecomdash_app/cli/install.php --email=admin@example.com --password=change-me-please
php ecomdash_app/cli/demo.php seed        # optional demo data (fictional shops/customers, marked "demo")
php -S 127.0.0.1:8080 -t public_html public_html/index.php
```

## Customising
Settings → General: app name, business details, site label badge and accent colour, logo. Order statuses (with custom names/colours mapped to fixed stages) under Settings.

## Theme
`theme()` returns light unless the user's `theme` cookie is `dark`. The toggle in the top bar saves the cookie.

## Security notes
Never commit `ecomdash_app/config.php`, anything in `storage/`, database files or dumps (see `.gitignore`).
