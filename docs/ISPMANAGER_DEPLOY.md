# Deploying LIREAUTOUR on ISPmanager PHP Hosting

The current build is:

```text
plain HTML/CSS/JS admin
+ one simple PHP API
+ public PHP renderer
+ host filesystem storage
```

No Node.js runtime and no frontend build are required.

## 1. Hosting Requirements

Required:

- PHP 7.4+.
- PHP `gd` extension enabled for JPEG derivative generation.
- Writable folders:
  - `data/`
  - `uploads/originals/`
  - `uploads/derivatives/`
- HTTPS for `admin.lireautour.ru`.

Recommended:

- ISPmanager file manager or SSH access.
- Weekly backup for `data/` and `uploads/`.

## 2. DNS

Create DNS record:

```text
admin.lireautour.ru A <server-ip>
```

Wait until the domain opens from your browser before final testing.

For a quick test, you can skip the subdomain and upload the same files to:

```text
https://lireautour.ru/admin/
```

In that case, create an `admin/` folder inside the current `lireautour.ru` web root and put all production files there.

## 3. Create Website In ISPmanager

In ISPmanager:

1. Open `Sites`.
2. Create website: `admin.lireautour.ru`.
3. Use a normal PHP website, not Node.js.
4. Select PHP 7.4+ or newer.
5. Enable SSL certificate, ideally Let's Encrypt.
6. Enable redirect from HTTP to HTTPS.

## 4. Upload Files

Upload these files/folders into the web root. For a folder test, the web root means the `admin/` folder:

```text
.htaccess
AeonikTRIAL-SemiBold.otf
app.js
api.php
auth/
composer.json
data/
index.html
lib.php
main.html
main.php
login.php
logout.php
public.php
styles.css
uploads/
vendor/lbuchs/webauthn/
```

Final hosting structure should look like:

```text
admin.lireautour.ru/
  .htaccess
  index.html
  main.html
  main.php
  login.php
  logout.php
  app.js
  styles.css
  api.php
  lib.php
  public.php
  auth/
  data/
    .htaccess
    store.json
    passkeys.sqlite
  uploads/
    originals/
    derivatives/
  vendor/
    lbuchs/webauthn/
```

Do not upload:

```text
node_modules/
src/
dist/
api/
old screenshots
```

`src/`, `dist/`, and `node_modules/` are not part of the PHP production path.

## 5. File Permissions

In ISPmanager file manager, make these folders writable by the site PHP user:

```text
data/
uploads/
uploads/originals/
uploads/derivatives/
```

Usually `755` for folders works if the owner is the website user. If uploads fail, set these folders to `775`.

Avoid `777` unless your hosting support specifically tells you to use it.

## 6. First Open

Open:

```text
https://admin.lireautour.ru
```

For folder testing, open:

```text
https://lireautour.ru/admin/
```

`.htaccess` makes `main.php` the protected admin index. If your ISPmanager site uses Nginx-only rules and ignores `.htaccess`, set the site index file to `main.php` in hosting settings or open:

```text
https://admin.lireautour.ru/main.php
```

Folder-test fallback:

```text
https://lireautour.ru/admin/main.php
```

Before opening the admin app, configure `auth/config.local.php` and run `php auth/migrate.php`. See `PASSKEY_SETUP.md` for the passkey setup flow, registration deadline, setup password hash, recovery codes, and permanent registration lock.

If the domain is Nginx-only and ignores `.htaccess`, block web access to `/data` in ISPmanager or set the passkey database path outside the public folder before registering devices.

## 7. Check Uploads

In admin:

1. Open `Shot Bank`.
2. Upload one JPEG. Non-JPEG uploads are intentionally rejected.
3. Confirm it appears in the bank.
4. Link a client name to the shot.
5. Add the shot to `C1`, select the featured client checkbox, and save `C1`.
6. Check hosting folders:
   - original saved in `uploads/originals/`
   - generated JPEGs saved in `uploads/derivatives/`
7. If upload fails, check:
   - PHP upload limits
   - folder permissions
   - PHP `gd` extension

## 8. C Subdomains

Point C subdomains to the same document root or copy the same files there:

```text
c1.lireautour.ru
c2.lireautour.ru
c3.lireautour.ru
c4.lireautour.ru
c5.lireautour.ru
c6.lireautour.ru
```

With Apache `.htaccess`, C roots and pitch paths route to `public.php`:

```text
https://c1.lireautour.ru/
https://c3.lireautour.ru/123
```

If Nginx ignores `.htaccess`, add a site rewrite so all non-file requests on `c1-c6` go to `public.php`.

## 9. PHP Upload Limits

For photo uploads, set PHP limits high enough in ISPmanager PHP settings:

```ini
upload_max_filesize = 64M
post_max_size = 256M
max_file_uploads = 200
memory_limit = 512M
max_execution_time = 120
```

Restart PHP/website after changing limits if ISPmanager requires it.

## 10. Weekly Backup

Back up:

```text
data/
uploads/
```

`data/` and `uploads/` are production state. Back them up weekly.
