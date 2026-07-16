# LIREAUTOUR web system

This repository is the editable source. The upload-ready domain folders are generated in [`HOSTING-PACKAGE`](./HOSTING-PACKAGE).

## Production domain map

- `lireautour.ru` — commercial homepage and protected `/{preview_name}` pages.
- `admin.lireautour.ru` — login, admin interface, API, passkey database, JSON content store, originals, and derivatives.
- `c1.lireautour.ru` … `c5.lireautour.ru` — public C pages; each `/{pitch}` path renders a C-scoped pitch.

The admin domain is the only writable source of content. The other six domains are read-only renderers connected to the admin storage.

## Files to edit

- `index.html` — commercial homepage copy and its embedded visual system.
- `app.js` + `styles.css` — admin interface.
- `api.php` + `lib.php` — content, upload, pitch, preview, and Yandex Disk logic.
- `public.php` — shared C/pitch renderer.
- `preview.php` — protected preview and token-gated image proxy.
- `auth/` — passkey and recovery flows.
- `data/store.json` — live structured content; normally edit this only through admin.

Open [`HOSTING-PACKAGE/CONTENT-EDITING.md`](./HOSTING-PACKAGE/CONTENT-EDITING.md) for hand-editing instructions.

## Local interface preview

No PHP is needed to review the new admin UI:

```bash
python3 -m http.server 8765
```

Open:

```text
http://127.0.0.1:8765/admin-prototype.html
http://127.0.0.1:8765/index.html
```

The prototype uses generated geometric placeholders because no finished project photographs are stored in this repository.

## Build the hosting package

```bash
python3 tools/build-hosting-package.py
```

This recreates:

```text
HOSTING-PACKAGE/
├── lireautour.ru/
├── admin.lireautour.ru/
├── c1.lireautour.ru/
├── c2.lireautour.ru/
├── c3.lireautour.ru/
├── c4.lireautour.ru/
├── c5.lireautour.ru/
└── ZIP-UPLOADS/
```

Read [`HOSTING-PACKAGE/UPLOAD-FIRST.md`](./HOSTING-PACKAGE/UPLOAD-FIRST.md) before uploading. Each ZIP contains files relative to that domain's document root.

## Runtime requirements

- PHP 8.0 or newer.
- PHP extensions: `gd`, `curl`, `pdo_sqlite`, `openssl`, `mbstring`, `fileinfo`; ImageMagick CLI (`/usr/bin/convert`) is used for JPEG/PNG/TIFF photo-bank conversion.
- HTTPS on all public domains; mandatory on `admin.lireautour.ru` for passkeys.
- The same hosting system user for all seven document roots.
- Main/C PHP processes must be allowed to read the sibling `admin.lireautour.ru` directory (`open_basedir`).
- PHP write permission on admin `data/` and `uploads/`.

Apache reads the packaged `.htaccess` files. Nginx-only hosting must use the packaged `nginx-routes.conf.example` snippets.

## Passkey login

The login page intentionally requires clicking **Continue with passkey**. Browsers do not guarantee an automatic Face ID/Touch ID prompt without a user gesture.

If the login page reports that no passkey is registered, open `auth/setup.php`, enter the setup password, and register one.

Never overwrite these during a routine update:

- `data/store.json`
- `data/passkeys.sqlite*`
- `uploads/`
- `auth/config.local.php`
