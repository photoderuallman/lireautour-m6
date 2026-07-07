# LIREAUTOUR Passkey Setup

This project protects the admin app with WebAuthn/passkeys. Face ID, Touch ID, and device passcode are handled by the browser and Apple OS locally. The website never receives biometric data and stores only public-key credential data.

## Requirements

- PHP 8.0 or newer.
- PHP extensions: `openssl`, `pdo`, `pdo_sqlite`, `mbstring`.
- HTTPS on the production domain.
- Apache `.htaccess` support, or equivalent Nginx/ISPmanager index/rewrite rules.
- The vendored maintained library in `vendor/lbuchs/webauthn`. Composer is optional because the source is included, but `composer install --no-dev --optimize-autoloader` is still recommended when Composer is available.

## Files

- Protected admin entry: `main.php`.
- Old static entry: `main.html`, now only redirects to `main.php`.
- Login and logout: `login.php`, `logout.php`.
- Passkey backend: `auth/*.php`.
- Browser passkey client: `auth/passkey.js`.
- SQLite database: `data/passkeys.sqlite`.
- Dependency: `vendor/lbuchs/webauthn`.

## Configure

Copy:

```bash
cp auth/config.local.example.php auth/config.local.php
```

Edit `auth/config.local.php` on the server:

```php
return [
    'rp_name' => 'LIREAUTOUR Admin',
    'rp_id' => 'admin.lireautour.ru',
    'origin' => 'https://admin.lireautour.ru',
    'allowed_origins' => ['https://admin.lireautour.ru'],
    'registration_enabled' => true,
    'registration_deadline' => '2026-07-10T21:00:00+03:00',
    'registration_permanently_locked' => false,
    'setup_password_hash' => 'PASTE_PASSWORD_HASH_HERE',
];
```

Generate the setup password hash on the hosting server:

```bash
php -r 'echo password_hash("REPLACE_WITH_LONG_RANDOM_SETUP_PASSWORD", PASSWORD_DEFAULT), PHP_EOL;'
```

Do not put the raw setup password in any project file.

For testing inside `https://lireautour.ru/admin/`, set:

```php
'rp_id' => 'lireautour.ru',
'origin' => 'https://lireautour.ru',
'allowed_origins' => ['https://lireautour.ru'],
```

Passkeys are scoped to RP ID and origin. A passkey registered for `lireautour.ru` will not be the same credential as one registered for `admin.lireautour.ru`.

## Deploy Commands

Upload all project files, including:

```text
auth/
vendor/lbuchs/webauthn/
main.php
main.html
login.php
logout.php
composer.json
data/.htaccess
```

Then run on the server:

```bash
php auth/migrate.php
```

Run a PHP syntax check after upload:

```bash
find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l
```

If Composer is available:

```bash
composer install --no-dev --optimize-autoloader
```

The system also auto-runs migrations when auth endpoints load, but running `auth/migrate.php` gives a clear readiness check.

## Register First Passkeys

1. Confirm HTTPS works for the final admin domain.
2. Open `https://admin.lireautour.ru/auth/setup.php`.
3. Enter the temporary setup password.
4. Register the first passkey on iPhone using Face ID or device passcode.
5. Set a manual label such as `Personal iPhone`.
6. Open the same setup page on Mac.
7. Register another passkey with label `Studio MacBook`.
8. Open `https://admin.lireautour.ru/auth/credentials.php` and confirm at least two passkeys exist.
9. Open `https://admin.lireautour.ru/auth/recovery-codes.php` and generate recovery codes. Store them offline.

Apple passkeys may sync through iCloud Keychain. The system authorizes registered credentials/passkeys, not guaranteed physical Apple device serials.

## Disable Registration

After required passkeys are registered, edit `auth/config.local.php`:

```php
'registration_enabled' => false,
```

Direct calls to `auth/register-options.php` and `auth/register-verify.php` will then return HTTP 403. Existing registered passkeys continue to work.

To permanently lock public registration:

```php
'registration_permanently_locked' => true,
```

There is no public endpoint that changes these values.

## Sessions

Successful passkey login regenerates the PHP session ID and stores:

- authenticated user ID
- auth timestamp
- last-activity timestamp

Defaults:

- idle timeout: 30 days
- absolute timeout: 30 days
- cookie: `Secure`, `HttpOnly`, `SameSite=Lax`, path `/`

Use `logout.php` to destroy the session and delete the cookie.

## Recovery

Recovery codes are one-time codes stored only as password hashes. They can authenticate the owner once through:

```text
auth/recovery.php
```

Generate new codes only from an authenticated session at:

```text
auth/recovery-codes.php
```

Generating new recovery codes invalidates unused old recovery codes.

## Revoke A Passkey

Open:

```text
auth/credentials.php
```

Use `Revoke` for the credential. Revoked credentials remain in the database with `revoked_at` set and cannot log in.

## Verification Checklist

After deployment:

1. `php auth/migrate.php` succeeds.
2. `php -l` passes for every changed PHP file.
3. `https://admin.lireautour.ru/main.html` redirects and cannot show the admin without auth.
4. `https://admin.lireautour.ru/main.php` redirects to login when logged out.
5. `https://admin.lireautour.ru/api.php?action=state` returns HTTP 401 when logged out.
6. Setup page accepts the setup password only during the configured registration window.
7. Setup page refuses registration after `registration_enabled=false`.
8. Direct POST to `auth/register-options.php` returns HTTP 403 after registration closes.
9. Existing passkeys still log in after registration closes.
10. Logout redirects to login and old session no longer opens admin.

## Local Development

WebAuthn requires a secure context. Browsers usually allow `localhost` for development. For local testing, configure:

```php
'rp_id' => 'localhost',
'origin' => 'http://localhost:8000',
'allowed_origins' => ['http://localhost:8000'],
```

Never use localhost RP/origin values in production.

## Security Notes

- No biometric data is stored or transmitted.
- No private keys are stored. Private keys remain in the authenticator/passkey provider.
- Credential IDs are unique.
- WebAuthn challenges are random, session-bound, short-lived, and single-use.
- Admin API POST requests require CSRF tokens and an authenticated PHP session.
- Setup password attempts and login attempts are rate-limited.
- `data/.htaccess` blocks direct database download when Apache rules are active.
- If ISPmanager is Nginx-only and ignores `.htaccess`, block web access to `/data` in the domain config or set `AUTH_DATABASE_PATH` / `database_path` to a folder outside the public document root.
- Keep `auth/config.local.php` out of public version control and backups shared with third parties.
