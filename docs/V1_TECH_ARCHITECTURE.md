# LIREAUTOUR Adaptive Portfolio V1 Architecture

## Product Model

The system is an adaptive portfolio engine, not a collection of hand-built websites.

The public unit is `Essential Shot`: a curated single image. Shoots/sessions remain internal source context later, but the visible web experience is a clean stream of essential shots.

V1 surfaces:

- `c1.lireautour.ru` ... `c5.lireautour.ru`: five evolving public C recipe channels.
- `c{n}.lireautour.ru/{slug}`: one-off pitch pages under a parent C.
- `admin.lireautour.ru`: manager interface.
- `lireautour.ru`: conceptual parent/root, linked from public C roots and optionally from pitch pages.

The old `interior.lireautour.ru` format is absorbed into C channels. Its strict image stream remains the template reference.

## Core Entities

### EssentialShot

Fields:

- `id`
- `filename`
- `originalStoredName`
- `clientId`
- `width`
- `height`
- `uploadedAt`
- `unusedSince`
- `imageUrl`
- `thumbUrl`
- future: source shoot/session, AI descriptors, embeddings, camera/export metadata

Rules:

- Every uploaded image is already essential.
- No global hidden status.
- A shot appears publicly only through assignment to a published C profile or pitch.
- A shot can be assigned to multiple C profiles and multiple pitches.
- If a shot becomes unused, set `unusedSince`.
- If it stays unused for 14 days, permanently delete original, derivatives, and DB record.
- If used in a C profile, keep original indefinitely.

### CProfile

Exactly five visible records: `c1` through `c5`. Older `c6` data can remain in storage for compatibility, but it is not exposed in the admin or public surfaces.

Fields:

- `id`
- `label`
- `published`
- `description`
- `featuredClientIds`
- `shotIds`

Rules:

- C roots are public evolving channels, not per-client pages.
- C roots always link to `lireautour.ru`.
- C roots are indexable when published.
- Disabled C roots show a generic disabled message and must be `noindex`.
- C identity should be visually clear, not tiny metadata.

### PitchPortfolio

One-off client-facing pages.

Fields:

- `id`
- `parentC`
- `slug`
- `published`
- `allowLireautourRootLink`
- `allowCRootLink`
- `description`
- `featuredClientIds`
- `shotIds`
- `launchedAt`
- `needsReview`
- `nextReviewAt`

Rules:

- URL shape: `https://c3.lireautour.ru/123`.
- Slugs are manual and unique under the parent C.
- The slug is visible only in the URL, not on the public page.
- No visible client title by default.
- Internal title/notes exist for admin management only.
- A pitch can use any essential shot from the full bank, not only parent-C shots.
- Pitch pages inherit parent C description and featured clients by default, then allow override.
- Pitch pages are `noindex`.
- Pitch navigation is controlled by:
  - `allowLireautourRootLink`
  - `allowCRootLink`
- Disabled pitches show a generic disabled message.

Pitch review lifecycle:

- 7 days after launch: set `needsReview`.
- Page remains active until admin answers.
- Admin options: keep, disable, delete.
- If kept: next review after 21 days.
- After every keep: repeat every 21 days.
- Deleting a pitch removes assignments only. Shot cleanup follows normal unused lifecycle.
- Hard deleting a pitch never deletes images.

### Client

Global bank of client/source names.

Fields:

- `id`
- `name`

Rules:

- Each shot can have one global client caption.
- Public captions render lowercase.
- C/pitch pages can feature up to 5 clients from clients actually linked to photos on that page.
- Public generated line format: `compiled from essentials for {clients}, etc.`

### Admin Access

Current PHP build:

- No app-level login.
- No Face ID/passkey layer.
- Admin opens directly at `admin.lireautour.ru`.
- If access protection is needed, use hosting-level controls:
  - ISPmanager directory password protection
  - IP restriction
  - private/unlinked admin subdomain

This removes Node/WebAuthn runtime requirements and keeps deployment compatible with common PHP hosting.

## Admin Workflows

### Upload

Admin uploads one or many images through the same interface.

Server actions:

1. Store original on host.
2. Generate JPEG derivatives.
3. Create `EssentialShot`.
4. Run AI visual analysis.
5. Store hidden descriptors/embeddings for search.

Current implementation handles steps 1-3. AI analysis/search embedding is represented by an API boundary and filename fallback, ready for model integration.

### C Editing

Admin can:

- enable/disable C page
- edit C description
- select up to 5 featured clients from clients linked to photos in that C page
- add shots from bank
- manually drag order
- use up/down order buttons
- remove shots from this C
- assign a global client caption to each shot
- preview the fixed stream
- save current live data

No draft/published version split. Saved changes apply immediately to published pages.

### Pitch Editing

Admin can:

- create manual slug under C1-C5
- publish/disable
- toggle root navigation
- toggle parent C navigation
- edit description inherited from parent C by default
- select up to 5 featured clients from clients linked to photos in that pitch
- add shots from full bank
- manually drag order
- use up/down order buttons
- remove shots
- delete pitch while keeping images
- answer review warnings
- save current live data

No visible pitch title or slug on public page.

### Search

V1 target:

- Admin-only AI visual search.
- Natural-language query required.
- Find-similar desirable if feasible.
- C/pitch description can lightly bias ranking.
- AI descriptors remain hidden.

Implementation note:

- Best architecture is upload-time analysis, not query-time heavy generation.
- Store image embeddings and hidden descriptors once.
- Query converts text to embedding and ranks existing image embeddings.
- An 8B model is likely too heavy for ordinary hosting; prefer a smaller image/text embedding model or remote inference worker only if hosting supports it.

## Public Template

One fixed template for all C roots and pitch pages.

Rules:

- Clean one-column image stream.
- Mobile images: 100% width.
- Desktop images: about 90% width.
- No layout weights.
- No masonry.
- Small client caption appears below an image only if a client is linked to that shot.
- Separator appears only between images:
  - `LIREAUTOURDUMONDE`
  - `commercial photography project`
- Separator spacing is calculated from image borders, ignoring client-caption height.
- No visible contact/action block.
- No menus.
- Minimal links only.
- C root always links to `lireautour.ru`.
- Pitch links follow per-page toggles.
- Header contains C id, manual description, and generated featured-client line.

## Subdomain Routing

Recommended routing:

- `lireautour.ru`: conceptual root and C index.
- `admin.lireautour.ru`: admin app.
- `c1.lireautour.ru` ... `c5.lireautour.ru`: public C roots.
- `c1.lireautour.ru/{slug}` ... `c5.lireautour.ru/{slug}`: pitch pages.

Server should parse hostname:

- `admin.*` -> admin app.
- `c[1-5].*` with `/` -> C root.
- `c[1-5].*` with `/{slug}` -> pitch page.

## Storage

V1 storage target:

- Originals on website host.
- JPEG derivatives on website host.
- Weekly backups include DB and image files.
- AI index/embeddings can be regenerated and do not need to be primary backup payload.

Current implementation:

- `data/store.json`
- `uploads/originals`
- `uploads/derivatives`

Production hardening path:

1. Move JSON store to SQLite or PostgreSQL.
2. Keep file paths compatible with existing model.
3. Add weekly backup job for DB + uploads.
4. Add cleanup job for unused shots.

## Deployment

The current backend is PHP, not Node.js.

Production target:

- plain `main.html`, `app.js`, and `styles.css`
- single admin API router in `api.php`
- shared helpers in `lib.php`
- public C/pitch renderer in `public.php`
- JSON state in `data/store.json`
- image files in `uploads/`
- PHP 7.4+ with GD enabled

HTTPS is still recommended for `admin.lireautour.ru`, but the current build does not depend on WebAuthn secure-context requirements.

## V1 Boundary

Implemented now:

- Admin UI shell.
- PHP API backend.
- Direct admin access without app login.
- C1-C5 profile editing.
- Client bank.
- Global per-shot client captions.
- Pitch creation/editing.
- Pitch delete that keeps images.
- Manual ordering with drag-and-drop and buttons.
- Upload endpoint with JPEG derivatives.
- Upload progress bar.
- Delete shot with assignment cleanup.
- Pitch review lifecycle data/actions.
- Public C/pitch stream renderer.

Still to build after this slice:

- Real AI image analysis and semantic search.
- Weekly backup command/job.
- Automatic unused cleanup scheduler.
- Production DB migration.
- Final footer after last image.
- Final written C descriptions.
