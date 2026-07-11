# LIREAUTOUR C Admin

PHP-hosted adaptive portfolio engine for LIREAUTOUR C1-C5 channels and one-off pitch pages.

No Node.js build is required for production. The deployable system is plain HTML/CSS/JS plus simple PHP files.

## Files That Matter

- `index.html` - root C1-C5 index page.
- `main.php` - protected admin interface.
- `main.html` - redirect stub for the old admin URL.
- `app.js` - admin behavior.
- `styles.css` - admin UI styles.
- `api.php` - one-file admin API router.
- `lib.php` - shared JSON/image helpers.
- `public.php` - C subdomain and pitch page renderer.
- `.htaccess` - Apache routing for `main.php`, old `main.html`, and C subdomains.
- `data/store.json` - portfolio state.
- `uploads/` - originals and generated JPEG derivatives.

## Backend

The PHP backend handles:

- reading/writing `data/store.json`
- uploading JPEGs
- creating large/thumb JPEG derivatives
- saving C1-C5 profiles
- creating/editing pitch pages
- hard deleting pitch pages while keeping images
- managing the global client bank
- linking one client caption to each shot
- deleting shots and affected assignments
- review reminders
- cleanup of unused shots after 14 days

## Local Preview

Static UI preview without PHP:

```bash
python3 -m http.server 8080
```

Open:

```text
http://localhost:8080/main.php
```

Admin saving/uploading needs PHP. If PHP is installed locally:

```bash
php -S 127.0.0.1:8080
```

This Mac currently does not expose PHP in shell, so full backend testing should happen on PHP hosting unless PHP is installed locally.

## Local C Folders

Production C pages are not stored as physical folders. They are rendered by `public.php` from `data/store.json` based on the hostname (`c1.lireautour.ru` ... `c5.lireautour.ru`) or `?c=c1`.

For a Mac-local static mirror with real folders, rebuild:

```bash
python3 tools/build-local-c-pages.py
```

Open:

```text
local/index.html
local/c1/index.html
...
local/c5/index.html
```

The generated pages reflect the current `data/store.json` and `uploads/` content. If the store has no assigned shots, C pages render as empty/disabled shells.

## Test Folder Deploy

For testing, the same files can live in:

```text
https://lireautour.ru/admin/
```

Upload the production files into the `admin/` folder. The API and uploaded image URLs adapt to that folder path.

See [docs/V1_TECH_ARCHITECTURE.md](/Users/photoderu/Desktop/M6/docs/V1_TECH_ARCHITECTURE.md).
See [docs/ISPMANAGER_DEPLOY.md](/Users/photoderu/Desktop/M6/docs/ISPMANAGER_DEPLOY.md).
