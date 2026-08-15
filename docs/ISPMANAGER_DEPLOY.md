# ISPmanager deployment

Use the generated [`HOSTING-PACKAGE`](../HOSTING-PACKAGE), not the source repository root.

## 1. Create the seven websites

Create these sites under the same ISPmanager system user:

```text
lireautour.ru
admin.lireautour.ru
c1.lireautour.ru
c2.lireautour.ru
c3.lireautour.ru
c4.lireautour.ru
c5.lireautour.ru
```

Their physical document roots should be siblings. A typical layout is:

```text
/var/www/ACCOUNT/data/www/
├── lireautour.ru/
├── admin.lireautour.ru/
├── c1.lireautour.ru/
├── c2.lireautour.ru/
├── c3.lireautour.ru/
├── c4.lireautour.ru/
└── c5.lireautour.ru/
```

If ISPmanager creates another layout, edit `$storageRoot` in `config.deploy.php` after uploading.

## 2. Upload the matching ZIPs for a first installation

ZIPs are in `HOSTING-PACKAGE/ZIP-UPLOADS/`.

Extract each archive directly into its matching document root. The archives do not contain an extra domain folder, so their contents land at the root immediately.

For an existing live installation, do **not** use the per-domain archives or `LIREAUTOUR-ALL-DOMAINS.zip`: those contain the starter content store. Follow **Updating without losing data** below instead.

## 3. Choose PHP and extensions

Use PHP 8.0+ and enable:

- GD
- cURL
- PDO SQLite
- OpenSSL
- mbstring
- fileinfo

The photo-bank worker also uses the hosting ImageMagick CLI (`/usr/bin/convert`) for color-managed JPEG, PNG, and TIFF input. TIFF import is unavailable if neither that binary nor an equivalent configured converter exists.

For phone Gallery uploads, the admin package includes a `.user.ini` requesting PHP `upload_max_filesize = 200M`, `post_max_size = 205M`, and `max_file_uploads = 30`; confirm that the selected PHP handler honors it. If Nginx is in front of the admin site, also set `client_max_body_size 210m`; Nginx does not activate the packaged example automatically.

All seven sites should use the same PHP mode and system user. Add the physical `admin.lireautour.ru` path to `open_basedir` for `lireautour.ru` and C1–C5, otherwise they cannot read the central store.

Give the PHP user write permission to:

```text
admin.lireautour.ru/data/
admin.lireautour.ru/uploads/
```

Suggested permissions are directories `775` and ordinary files `664`, adjusted to the server's user/group model.

## 4. Install routing

If Apache processes the requests, the packaged `.htaccess` files are sufficient.

If Nginx serves the sites directly, `.htaccess` is ignored. Open each site's additional Nginx directives in ISPmanager and paste the contents of that domain's `nginx-routes.conf.example`, then reload Nginx.

Routing produces virtual folders:

```text
c3.lireautour.ru/client-project
lireautour.ru/Client_Name
```

Do not create those folders manually.

## 5. Configure the admin passkeys

1. Open `https://admin.lireautour.ru/auth/setup.php`.
2. Enter the setup password: `lireautour`.
3. Name the device and register the passkey.

The password is constant. There are no registration deadlines, hashes, or setup windows. To change it later, copy `auth/config.local.example.php` to `auth/config.local.php` and edit `setup_password`.

Normal login is `https://admin.lireautour.ru/login.php`. Click **Continue with passkey**; automatic passkey popups are not dependable across browsers.

## 6. Smoke test

Check:

1. `https://lireautour.ru/` shows the commercial homepage.
2. `https://admin.lireautour.ru/` redirects to login when logged out.
3. Login opens Face ID/Touch ID after the button click.
4. Admin → C1 saves a description and the Save button becomes disabled.
5. `https://c1.lireautour.ru/` shows the saved C1 data.
6. A C1 pitch opens at `https://c1.lireautour.ru/{pitch}`.
7. A preview created from a public Yandex Disk folder opens at `https://lireautour.ru/{preview_name}`; spaces become underscores and unsupported symbols are removed.
8. A direct request to `https://admin.lireautour.ru/uploads/derivatives/previews/...` returns forbidden.
9. Admin → Photos → Gallery accepts JPEG, PNG, and TIFF images, shows upload/queue status, and later adds desktop and mobile JPEG variants without keeping the browser open.

## Updating without losing data

Upload `HOSTING-PACKAGE/ZIP-UPLOADS/LIREAUTOUR-LIVE-UPDATE.zip` to the common `www/` parent and extract it there. It contains the seven domain folders and deliberately excludes live content, passkeys, local OAuth configuration, tokens, originals, and derivatives.

Do not use `admin.lireautour.ru.zip` or `LIREAUTOUR-ALL-DOMAINS.zip` for an in-place update.

Do not overwrite or delete:

```text
admin.lireautour.ru/data/store.json
admin.lireautour.ru/data/passkeys.sqlite*
admin.lireautour.ru/uploads/
admin.lireautour.ru/auth/config.local.php
```

Those are the live database, credentials, originals, and generated images.

## Background photo imports

In ISPmanager → **CRON scheduler**, run the import worker every minute under the same hosting user:

```text
* * * * * /usr/bin/php /var/www/ACCOUNT/data/www/admin.lireautour.ru/cron-yandex-import.php >> /var/www/ACCOUNT/data/www/admin.lireautour.ru/data/yandex-import.log 2>&1
```

This worker handles both private Yandex Disk imports and the Gallery fallback. It validates JPEG, PNG, and TIFF input from the actual file bytes, keeps originals private and unchanged, and creates only the desktop/mobile JPEG derivatives outside the browser request.

## Daily unused-photo cleanup

In ISPmanager → **CRON scheduler**, add this daily command under the same hosting user:

```text
/usr/bin/php /var/www/ACCOUNT/data/www/admin.lireautour.ru/cron-cleanup.php >> /var/www/ACCOUNT/data/www/admin.lireautour.ru/data/cleanup.log 2>&1
```

Replace `ACCOUNT` with the hosting account name. The command only removes photos that have had no C, pitch, or preview assignment for more than 14 days.
