#!/usr/bin/env python3
"""Build upload-ready document roots for the LIREAUTOUR domains."""

from __future__ import annotations

import shutil
import zipfile
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
OUTPUT = ROOT / "HOSTING-PACKAGE"
DOMAINS = ["lireautour.ru", "admin.lireautour.ru", *[f"c{i}.lireautour.ru" for i in range(1, 6)]]


def copy_file(source: str, destination: Path) -> None:
    destination.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(ROOT / source, destination)


def write_text(destination: Path, content: str) -> None:
    destination.parent.mkdir(parents=True, exist_ok=True)
    destination.write_text(content.rstrip() + "\n", encoding="utf-8")


def copy_tree(source: str, destination: Path, ignored: set[str] | None = None) -> None:
    ignored = ignored or set()

    def ignore(_directory: str, names: list[str]) -> set[str]:
        return {name for name in names if name in ignored}

    shutil.copytree(ROOT / source, destination, ignore=ignore, dirs_exist_ok=True)


def sibling_storage_config(*, media: bool) -> str:
    media_line = "define('LIREAUTOUR_MEDIA_BASE_URL', 'https://admin.lireautour.ru');" if media else ""
    return f"""<?php
declare(strict_types=1);

// All seven document roots are expected to be sibling folders.
// If your hosting uses another layout, change only this path.
$storageRoot = dirname(__DIR__) . '/admin.lireautour.ru';
if (!is_dir($storageRoot)) {{
    throw new RuntimeException('LIREAUTOUR storage root not found. Edit config.deploy.php.');
}}

define('LIREAUTOUR_STORAGE_ROOT', $storageRoot);
define('LIREAUTOUR_PREVIEW_BASE_URL', 'https://lireautour.ru');
{media_line}
"""


def build_main_site() -> None:
    target = OUTPUT / "lireautour.ru"
    for source in ["index.html", "preview.php", "lib.php", "AeonikTRIAL-Medium.otf", "AeonikTRIAL-SemiBold.otf"]:
        copy_file(source, target / Path(source).name)
    write_text(target / "config.deploy.php", sibling_storage_config(media=False))
    write_text(
        target / ".htaccess",
        r"""
DirectoryIndex index.html
Options -Indexes

<FilesMatch "^(config\.deploy\.php|lib\.php)$">
  Require all denied
</FilesMatch>

RewriteEngine On
RewriteRule ^([^/]+)/media/([A-Fa-f0-9]{40})\.jpg$ preview.php?token=$1&shot=$2 [L,QSA]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^([^/]+)/?$ preview.php?token=$1 [L,QSA]
""",
    )
    write_text(
        target / "nginx-routes.conf.example",
        r"""
# Paste inside the lireautour.ru server block when Nginx does not read .htaccess.
location ~ ^/(?<preview_name>[^/]+)/media/(?<media_key>[A-Fa-f0-9]{40})\.jpg$ {
    rewrite ^ /preview.php?token=$preview_name&shot=$media_key last;
}
location = / { try_files /index.html =404; }
location ~ ^/(?<preview_name>[^/]+)/?$ {
    try_files $uri $uri/ /preview.php?token=$preview_name&$query_string;
}
location ~ ^/(?:config\.deploy\.php|lib\.php)$ { deny all; }
""",
    )


def build_admin() -> None:
    target = OUTPUT / "admin.lireautour.ru"
    files = [
        "app.js",
        "styles.css",
        "main.php",
        "main.html",
        "login.php",
        "logout.php",
        "api.php",
        "lib.php",
        "yandex.php",
        "cron-cleanup.php",
        "cron-yandex-import.php",
        "yandex.config.local.example.php",
        "composer.json",
        "PASSKEY_SETUP.md",
        "AeonikTRIAL-Medium.otf",
        "AeonikTRIAL-SemiBold.otf",
    ]
    for source in files:
        copy_file(source, target / Path(source).name)
    copy_tree("auth", target / "auth", {"config.local.php"})
    copy_tree("vendor", target / "vendor")
    copy_tree("uploads", target / "uploads")
    (target / "uploads" / "originals").mkdir(parents=True, exist_ok=True)
    (target / "uploads" / "derivatives" / "previews").mkdir(parents=True, exist_ok=True)
    copy_file("data/store.json", target / "data" / "store.json")
    copy_file("data/.htaccess", target / "data" / ".htaccess")
    # Keep the first-install seed aligned with the five supported C pages even
    # when a developer's ignored local store still contains an old C6 record.
    seed_path = target / "data" / "store.json"
    try:
        import json

        seed = json.loads(seed_path.read_text(encoding="utf-8"))
        if isinstance(seed, dict) and isinstance(seed.get("cProfiles"), list):
            seed["cProfiles"] = [
                profile
                for profile in seed["cProfiles"]
                if isinstance(profile, dict) and profile.get("id") in {"c1", "c2", "c3", "c4", "c5"}
            ]
            seed_path.write_text(
                json.dumps(seed, ensure_ascii=False, indent=2) + "\n",
                encoding="utf-8",
            )
    except (OSError, ValueError):
        pass
    write_text(
        target / ".user.ini",
        """
upload_max_filesize = 200M
post_max_size = 205M
max_file_uploads = 30
""",
    )
    write_text(
        target / "config.deploy.php",
        """<?php
declare(strict_types=1);

// Client previews live on the main domain, not the admin domain.
define('LIREAUTOUR_PREVIEW_BASE_URL', 'https://lireautour.ru');
define('LIREAUTOUR_PREVIEW_ROOT', dirname(__DIR__) . '/lireautour.ru');
""",
    )
    write_text(target / "index.php", "<?php\ndeclare(strict_types=1);\nrequire __DIR__ . '/main.php';")
    write_text(
        target / ".htaccess",
        r"""
DirectoryIndex main.php
Options -Indexes

<IfModule mod_passenger.c>
  PassengerEnabled off
</IfModule>

<FilesMatch "^(\.env.*|\.user\.ini|composer\.(json|lock)|config\.deploy\.php|yandex\.config\.local\.php)$">
  Require all denied
</FilesMatch>

RewriteEngine On
RewriteRule ^data(?:/|$) - [F,L]
RewriteRule ^uploads/originals(?:/|$) - [F,L]
RewriteRule ^uploads/derivatives/previews(?:/|$) - [F,L]
RewriteRule ^auth/revoke-credential\.php$ api.php?action=revoke-passkey&legacy=1 [L,QSA]
RewriteRule ^main\.html$ main.php [R=302,L]
""",
    )
    write_text(
        target / "nginx-routes.conf.example",
        r"""
# Paste inside the admin.lireautour.ru server block when Nginx does not read .htaccess.
client_max_body_size 210m;
location ~ ^/data(?:/|$) { deny all; }
location ~ ^/uploads/originals(?:/|$) { deny all; }
location ~ ^/uploads/derivatives/previews(?:/|$) { deny all; }
location ~ ^/(?:\.env.*|\.user\.ini|composer\.(?:json|lock)|config\.deploy\.php|yandex\.config\.local\.php)$ { deny all; }
location = /main.html { return 302 /main.php; }
""",
    )


def build_c_domain(domain: str) -> None:
    target = OUTPUT / domain
    for source in ["public.php", "lib.php", "AeonikTRIAL-Medium.otf", "AeonikTRIAL-SemiBold.otf"]:
        copy_file(source, target / Path(source).name)
    write_text(target / "config.deploy.php", sibling_storage_config(media=True))
    write_text(target / "index.php", "<?php\ndeclare(strict_types=1);\nrequire __DIR__ . '/public.php';")
    write_text(
        target / ".htaccess",
        r"""
DirectoryIndex public.php
Options -Indexes

<FilesMatch "^(config\.deploy\.php|lib\.php)$">
  Require all denied
</FilesMatch>

RewriteEngine On
RewriteRule ^$ public.php [L,QSA]
RewriteRule ^([^/]+)/?$ public.php [L,QSA]
""",
    )
    write_text(
        target / "nginx-routes.conf.example",
        r"""
# Paste inside this C-domain server block when Nginx does not read .htaccess.
location ~ ^/(?:config\.deploy\.php|lib\.php)$ { deny all; }
location / {
    try_files $uri $uri/ /public.php?$query_string;
}
""",
    )


def write_instructions() -> None:
    write_text(
        OUTPUT / "UPLOAD-FIRST.md",
        """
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
4. The packaged `.user.ini` requests PHP `upload_max_filesize = 200M`, `post_max_size = 205M`, and `max_file_uploads = 30`. Confirm that the selected PHP handler honors it. For every Nginx layer in front of the admin site, activate `client_max_body_size 210m` from the packaged route example.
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
        """,
    )
    write_text(
        OUTPUT / "CONTENT-EDITING.md",
        """
# Editing content by hand

## Commercial homepage (`lireautour.ru`)

Open `lireautour.ru/index.html` in a code editor. The visible content begins after `<body>`; the large `<style>` block above it is the visual system.

Use search to jump to these exact phrases:

- `Фотография как точная` — hero headline
- `Коммерческие изображения` — hero explanation
- `Не набор кадров` — infrastructure section
- `Съёмка определяет` — production/post-production boundary
- `Последовательность` — process section
- `Пять тематических` — C1–C5 introduction
- `c1.lireautour.ru` … `c5.lireautour.ru` — C links and their descriptions
- `mailto:hello@lireautour.ru` — inquiry email; replace both the address and any visible wording you want changed

Keep the opening and closing HTML tags around the copy. For example:

```html
<h1 id="hero-title">Your new headline</h1>
<p class="hero__copy">Your new explanation.</p>
```

To change colours, spacing, or type scale, edit the CSS variables inside `:root` near the top of the same file. Keep the font filenames unchanged unless you also upload replacement licensed Aeonik Pro files with matching names.

## C pages and pitches

Do not edit `public.php` for normal content changes. Use the admin:

1. Open C1–C5 in the left navigation.
2. Change the description or photo order. C1-C5 topic labels are fixed by the system.
3. Save; the Save button becomes disabled again after the server confirms the change.
4. Create a pitch only inside its parent C. Enter the pitch address; it starts as an exact copy and can then be edited independently.

## Protected client previews

Use Admin → Previews → New preview. Enter only the client name and the public Yandex Disk folder link. The server imports protected derivatives and generates a `lireautour.ru/Client_Name` link. Spaces become underscores and unsupported symbols are removed. Do not hand-edit preview folders; they are secure virtual routes.

## Photo and client banks

Use Admin → Photos. Connect the private Yandex Disk once, browse folders, select JPEG, PNG, or TIFF images, and import them into the photo bank. **Gallery** is the manual fallback for selecting the same formats directly from a phone or computer; both sources enter the same background queue. The server keeps the private source unchanged and creates exactly two delivery files: a desktop JPEG of at most 5 MB and a mobile JPEG of at most 1 MB. The compact Clients list is at the top of Photos. Do not edit `data/store.json` by hand while the site is live; a malformed JSON edit can stop every C, pitch, and preview page at once.
""",
    )


def make_archives() -> None:
    archive_dir = OUTPUT / "ZIP-UPLOADS"
    archive_dir.mkdir(parents=True, exist_ok=True)
    for domain in DOMAINS:
        source = OUTPUT / domain
        archive = archive_dir / f"{domain}.zip"
        with zipfile.ZipFile(archive, "w", zipfile.ZIP_DEFLATED) as bundle:
            for path in sorted(source.rglob("*")):
                if path.is_file():
                    bundle.write(path, path.relative_to(source))
    all_archive = archive_dir / "LIREAUTOUR-ALL-DOMAINS.zip"
    with zipfile.ZipFile(all_archive, "w", zipfile.ZIP_DEFLATED) as bundle:
        for domain in DOMAINS:
            source = OUTPUT / domain
            for path in sorted(source.rglob("*")):
                if path.is_file():
                    bundle.write(path, Path(domain) / path.relative_to(source))
        bundle.write(OUTPUT / "UPLOAD-FIRST.md", "UPLOAD-FIRST.md")
        bundle.write(OUTPUT / "CONTENT-EDITING.md", "CONTENT-EDITING.md")

    # Safe in-place update for an existing installation. Live content,
    # passkeys, configuration, and imported images are intentionally omitted.
    live_archive = archive_dir / "LIREAUTOUR-LIVE-UPDATE.zip"
    with zipfile.ZipFile(live_archive, "w", zipfile.ZIP_DEFLATED) as bundle:
        for domain in DOMAINS:
            source = OUTPUT / domain
            for path in sorted(source.rglob("*")):
                if not path.is_file():
                    continue
                relative = path.relative_to(source)
                if domain == "admin.lireautour.ru":
                    if relative.parts and relative.parts[0] == "data":
                        continue
                    if relative.parts and relative.parts[0] == "uploads":
                        continue
                    if relative in {
                        Path("auth/config.local.php"),
                        Path("yandex.config.local.php"),
                        Path("config.deploy.php"),
                    }:
                        continue
                bundle.write(path, Path(domain) / relative)

    # Compact server patch used for verified ISPmanager updates. Shared C files
    # are stored once and copied to c1-c5 after server-side syntax checks.
    server_patch = archive_dir / "LIREAUTOUR-SERVER-PATCH.zip"
    with zipfile.ZipFile(server_patch, "w", zipfile.ZIP_DEFLATED) as bundle:
        admin_root = OUTPUT / "admin.lireautour.ru"
        for name in ["app.js", "styles.css", "main.php", "api.php", "lib.php", "yandex.php", "cron-cleanup.php", "cron-yandex-import.php", "yandex.config.local.example.php", ".htaccess", ".user.ini", "nginx-routes.conf.example"]:
            bundle.write(admin_root / name, Path("admin") / name)
        bundle.write(admin_root / "auth" / "yandex-connect.php", Path("admin") / "auth" / "yandex-connect.php")
        bundle.write(admin_root / "auth" / "yandex" / "callback.php", Path("admin") / "auth" / "yandex" / "callback.php")
        main_root = OUTPUT / "lireautour.ru"
        for name in ["preview.php", "lib.php", ".htaccess"]:
            bundle.write(main_root / name, Path("main") / name)
        c_root = OUTPUT / "c1.lireautour.ru"
        for name in ["public.php", "lib.php", ".htaccess"]:
            bundle.write(c_root / name, Path("c") / name)

    # Flat, data-safe patch for the live admin document root. It contains only
    # photo-import runtime code and cannot overwrite content, passkeys, OAuth
    # credentials, originals, derivatives, or local configuration.
    photo_patch = archive_dir / "LIREAUTOUR-PHOTO-IMPORT-PATCH.zip"
    with zipfile.ZipFile(photo_patch, "w", zipfile.ZIP_DEFLATED) as bundle:
        admin_root = OUTPUT / "admin.lireautour.ru"
        for name in [
            "app.js",
            "styles.css",
            "api.php",
            "lib.php",
            "yandex.php",
            "cron-cleanup.php",
            "cron-yandex-import.php",
            "composer.json",
            ".htaccess",
            ".user.ini",
            "nginx-routes.conf.example",
        ]:
            bundle.write(admin_root / name, name)


def main() -> None:
    if OUTPUT.exists():
        shutil.rmtree(OUTPUT)
    OUTPUT.mkdir(parents=True)
    build_main_site()
    build_admin()
    for domain in DOMAINS[2:]:
        build_c_domain(domain)
    write_instructions()
    make_archives()
    print(f"Built {OUTPUT}")


if __name__ == "__main__":
    main()
