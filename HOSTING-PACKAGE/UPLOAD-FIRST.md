
# LIREAUTOUR hosting package

Each folder is a complete document root. Upload the **contents** of the matching folder to the matching domain:

- `lireautour.ru/` → main public website and `/{preview_name}` pages
- `admin.lireautour.ru/` → admin, login, API, the only writable data store, and image storage
- `c1.lireautour.ru/` … `c5.lireautour.ru/` → C roots and their `/{pitch}` paths

## Required hosting layout

The seven document-root folders should be siblings under the same hosting account, for example:

```text
/var/www/account/data/www/
├── lireautour.ru/
├── admin.lireautour.ru/
├── c1.lireautour.ru/
├── c2.lireautour.ru/
├── c3.lireautour.ru/
├── c4.lireautour.ru/
└── c5.lireautour.ru/
```

The main and C roots read the data in `admin.lireautour.ru/`. If your host uses different physical paths, edit `$storageRoot` in each `config.deploy.php`. All domains must run under the same system user, and PHP `open_basedir` must allow the main/C roots to read the admin root.

## First deployment

1. Upload all seven folder contents.
2. If the host is Nginx-only, paste each domain's `nginx-routes.conf.example` into that domain's additional Nginx directives. Apache reads `.htaccess` automatically; Nginx does not.
3. Use PHP 8.0+ with `gd`, `curl`, `pdo_sqlite`, `openssl`, `mbstring`, and `fileinfo` enabled. The photo-bank worker also requires ImageMagick CLI at `/usr/bin/convert` for color-managed JPEG, PNG, and TIFF input.
4. The packaged `.user.ini` requests PHP `upload_max_filesize = 128M`, `post_max_size = 130M`, and `max_file_uploads = 30`. Confirm that the selected PHP handler honors it. For every Nginx layer in front of the admin site, activate `client_max_body_size 128m` from the packaged route example.
5. Give PHP write access to `admin.lireautour.ru/data/` and `admin.lireautour.ru/uploads/`.
6. Add the one-minute photo import worker in ISPmanager CRON: `/usr/bin/php /var/www/account/data/www/admin.lireautour.ru/cron-yandex-import.php >> /var/www/account/data/www/admin.lireautour.ru/data/yandex-import.log 2>&1`.
7. Open `admin.lireautour.ru/auth/setup.php`, enter the constant password `lireautour`, and register a passkey.
8. Open `admin.lireautour.ru/login.php` and click **Continue with passkey**.

## Updating later

Use `ZIP-UPLOADS/LIREAUTOUR-LIVE-UPDATE.zip` for an in-place update from the common `www/` parent. It includes all seven domain folders but excludes live content, passkeys, local auth configuration, and imported photographs.

Do not overwrite or delete these live files when uploading an update:

- `admin.lireautour.ru/data/store.json`
- `admin.lireautour.ru/data/passkeys.sqlite*`
- `admin.lireautour.ru/uploads/`
- `admin.lireautour.ru/auth/config.local.php`
- `admin.lireautour.ru/yandex.config.local.php`
- `admin.lireautour.ru/data/yandex-oauth.json`

They contain live content, passkeys, and photographs.

## What the virtual folders mean

No physical pitch or preview folder is created. Apache/Nginx routing maps clean URLs to PHP:

- `https://c2.lireautour.ru/client-name` → C2 pitch renderer
- `https://lireautour.ru/Client_Name` → protected preview renderer

This keeps every pitch connected to its parent C and every preview connected to the central admin storage.
