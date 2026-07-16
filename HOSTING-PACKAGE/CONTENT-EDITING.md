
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
