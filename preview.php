<?php
declare(strict_types=1);

$deploymentConfig = __DIR__ . '/config.deploy.php';
if (is_file($deploymentConfig)) {
    require_once $deploymentConfig;
}
require __DIR__ . '/lib.php';

function la_preview_media_key(string $token, string $shotId): string
{
    return substr(hash_hmac('sha256', $shotId, $token), 0, 40);
}

header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet');
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Cross-Origin-Resource-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');

$token = trim((string) ($_GET['token'] ?? ''));
$preview = null;
$status = 404;
$unavailableMessage = 'This preview is not available.';

if ($token !== '' && preg_match('/^[\p{L}\p{N}_-]{1,120}$/u', $token)) {
    $preview = la_preview_by_token(la_read_store(), $token);
}

if ($preview) {
    $expiresAt = strtotime((string) ($preview['expiresAt'] ?? ''));
    if (!empty($preview['revoked'])) {
        $status = 410;
        $unavailableMessage = 'This preview has been revoked.';
    } elseif (empty($preview['published'])) {
        $status = 404;
    } elseif ($expiresAt === false || $expiresAt <= time()) {
        $status = 410;
        $unavailableMessage = 'This preview has expired.';
    } else {
        $status = 200;
    }
}

if (
    $status === 200
    && $preview
    && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET'
    && !isset($_GET['shot'])
) {
    $visitedAt = la_now();
    try {
        la_record_preview_visit((string) $preview['id'], $visitedAt);
        $preview['lastVisitedAt'] = $visitedAt;
    } catch (Throwable $error) {
        // A view must never fail because the lightweight activity marker raced.
    }
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if ($status !== 200 || !$preview) {
        la_error('This preview is not available.', $status === 410 ? 410 : 404);
    }
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (!str_contains($contentType, 'application/json')) {
        la_error('JSON required.', 415);
    }
    $input = la_read_json_body();
    $shotId = trim((string) ($input['shotId'] ?? ''));
    $text = preg_replace('/\s+/u', ' ', trim((string) ($input['text'] ?? '')));
    $text = is_string($text) ? $text : trim((string) ($input['text'] ?? ''));
    $textLength = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    if ($textLength > 1500) {
        la_error('Keep the comment under 1,500 characters.', 422);
    }

    $savedComment = null;
    $saved = false;
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $data = la_read_store();
        $current = la_preview_by_token($data, $token);
        if (!$current || !in_array($shotId, $current['shotIds'] ?? [], true)) {
            la_error('Unknown preview photo.', 404);
        }
        $index = la_preview_index($data, (string) ($current['id'] ?? ''));
        if ($index === null) {
            la_error('Unknown preview.', 404);
        }

        $comments = la_normalize_preview_comments($current['comments'] ?? []);
        $existingIndex = null;
        foreach ($comments as $commentIndex => $comment) {
            if (($comment['shotId'] ?? '') === $shotId) {
                $existingIndex = $commentIndex;
                break;
            }
        }
        $now = la_now();
        if ($text === '') {
            if ($existingIndex !== null) {
                array_splice($comments, $existingIndex, 1);
            }
        } else {
            $createdAt = $existingIndex !== null
                ? (string) ($comments[$existingIndex]['createdAt'] ?? $now)
                : $now;
            $savedComment = [
                'shotId' => $shotId,
                'text' => $text,
                'createdAt' => $createdAt,
                'updatedAt' => $now,
            ];
            if ($existingIndex === null) {
                $comments[] = $savedComment;
            } else {
                $comments[$existingIndex] = $savedComment;
            }
        }

        $current['comments'] = $comments;
        $current['updatedAt'] = $now;
        $data['previews'][$index] = la_normalize_preview($current);
        try {
            la_write_store($data);
            $saved = true;
            break;
        } catch (LaStoreConflictException $error) {
            if ($attempt === 2) {
                la_error('The gallery changed at the same time. Please save once more.', 409);
            }
        }
    }

    if (!$saved) {
        la_error('Could not save the comment.', 500);
    }
    la_json([
        'saved' => $text !== '',
        'comment' => $savedComment,
    ]);
}

$mediaKey = trim((string) ($_GET['shot'] ?? ''));
if ($mediaKey !== '') {
    if ($status !== 200 || !$preview || !preg_match('/^[A-Fa-f0-9]{40}$/', $mediaKey)) {
        http_response_code(404);
        exit;
    }

    $mediaShotId = '';
    foreach ($preview['shotIds'] ?? [] as $candidateShotId) {
        if (hash_equals(la_preview_media_key($token, (string) $candidateShotId), strtolower($mediaKey))) {
            $mediaShotId = (string) $candidateShotId;
            break;
        }
    }
    if ($mediaShotId === '') {
        http_response_code(404);
        exit;
    }

    $shot = la_shot_map(la_read_store()['shots'] ?? [])[$mediaShotId] ?? null;
    $path = is_array($shot) ? la_local_upload_path($shot['imageUrl'] ?? null) : null;
    if (!$path || empty($shot['protected']) || ($shot['previewId'] ?? '') !== ($preview['id'] ?? '')) {
        http_response_code(404);
        exit;
    }

    header('Content-Type: image/jpeg');
    header('Content-Disposition: inline; filename="protected-preview.jpg"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

http_response_code($status);
$nonce = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; font-src 'self'; style-src 'unsafe-inline'; script-src 'nonce-{$nonce}'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");

$documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
$previewFile = realpath(__FILE__);
$previewScriptPath = '/preview.php';
if (is_string($documentRoot) && is_string($previewFile)) {
    $rootPrefix = rtrim(str_replace('\\', '/', $documentRoot), '/') . '/';
    $normalizedPreviewFile = str_replace('\\', '/', $previewFile);
    if (str_starts_with($normalizedPreviewFile, $rootPrefix)) {
        $previewScriptPath = '/' . ltrim(substr($normalizedPreviewFile, strlen($rootPrefix)), '/');
    }
}
$assetBase = str_replace('\\', '/', dirname($previewScriptPath));
$assetBase = $assetBase === '/' || $assetBase === '.' ? '' : rtrim($assetBase, '/');
$previewEndpoint = $previewScriptPath . '?token=' . rawurlencode($token);
$fontSemi = $assetBase . '/AeonikTRIAL-SemiBold.otf';

$shots = [];
$commentsByShot = [];
if ($status === 200 && $preview) {
    $shotMap = la_shot_map(la_read_store()['shots'] ?? []);
    foreach ($preview['shotIds'] ?? [] as $shotId) {
        $shot = $shotMap[$shotId] ?? null;
        if (is_array($shot) && !empty($shot['protected']) && ($shot['previewId'] ?? '') === ($preview['id'] ?? '')) {
            $shots[] = $shot;
        }
    }
    foreach (la_normalize_preview_comments($preview['comments'] ?? []) as $comment) {
        $commentsByShot[(string) ($comment['shotId'] ?? '')] = $comment;
    }
}

?><!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#ffffff" />
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet, noimageindex" />
    <meta name="referrer" content="no-referrer" />
    <title>LIREAUTOUR Preview</title>
    <style>
      @font-face {
        font-family: "Lire Aeonik";
        src: url("<?= la_h($fontSemi) ?>") format("opentype");
        font-weight: 600;
        font-display: swap;
      }

      :root {
        color-scheme: dark;
        --bg: #fff;
        --text: #000;
      }

      * {
        box-sizing: border-box;
      }

      html {
        min-height: 100%;
        background: var(--bg);
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
      }

      body {
        min-height: 100%;
        margin: 0;
        overflow-x: hidden;
        background: var(--bg);
        color: var(--text);
        font-family: "Lire Aeonik", -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        font-size: 1rem;
        font-weight: 600;
        line-height: 1rem;
        user-select: none;
        -webkit-user-select: none;
        -webkit-touch-callout: none;
      }

      .preview,
      .tag-stage {
        width: 100%;
      }

      .tag-stage {
        position: relative;
      }

      .tag-stage--opening {
        height: calc(50vh + 11rem);
      }

      .tag-stage--final {
        height: calc(50vh + 11rem);
      }

      .tag-stage--between {
        height: 22rem;
      }

      .project-tag {
        position: absolute;
        left: 50%;
        width: max-content;
        max-width: calc(100vw - 2rem);
        margin: 0;
        transform: translateX(-50%);
        color: var(--text);
        font-size: 1rem;
        font-weight: 600;
        line-height: 1rem;
        text-align: center;
        text-wrap: balance;
      }

      .project-tag span {
        display: block;
      }

      .tag-stage--opening .project-tag {
        top: calc(50vh - 1rem);
      }

      .tag-stage--final .project-tag {
        top: 10rem;
      }

      .tag-stage--between .project-tag {
        top: 10rem;
      }

      .preview-photo {
        position: relative;
        width: 100vw;
        margin: 0;
      }

      .preview-image {
        position: relative;
        width: 100%;
      }

      .preview-image img {
        display: block;
        width: 100vw;
        height: auto;
        pointer-events: none;
      }

      .preview-image.has-watermark::after {
        content: "LIREAUTOURDUMONDE";
        position: absolute;
        top: 50%;
        left: 50%;
        z-index: 1;
        margin: 0;
        transform: translate(-50%, -50%);
        color: #fff;
        font-size: 1rem;
        font-weight: 600;
        line-height: 1rem;
        mix-blend-mode: difference;
        opacity: 0.2;
        pointer-events: none;
        white-space: nowrap;
      }

      .photo-comment {
        width: calc(100vw - 16px);
        margin: 8px 8px 4rem;
        user-select: text;
        -webkit-user-select: text;
      }

      .photo-comment label {
        display: block;
      }

      .photo-comment label > span {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        clip-path: inset(50%);
        white-space: nowrap;
      }

      .photo-comment textarea {
        display: block;
        width: 100%;
        min-height: 38px;
        resize: none;
        overflow: hidden;
        border: 1px solid rgb(200 200 200);
        border-radius: 20px;
        outline: none;
        background: #fff;
        color: #000;
        padding: 8px 16px;
        font: inherit;
        font-size: 1rem;
        font-weight: 600;
        line-height: 1.25rem;
        transition: border-color 160ms ease;
      }

      .photo-comment textarea::placeholder {
        color: rgb(200 200 200);
        opacity: 1;
      }

      .photo-comment textarea:focus,
      .photo-comment.is-filled textarea {
        border-color: #000;
      }

      .photo-comment__status {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        clip-path: inset(50%);
        white-space: nowrap;
      }

      .preview-footer {
        position: absolute;
        top: 22rem;
        left: 50%;
        width: 30vw;
        padding: 0;
        transform: translateX(-50%);
      }

      .preview-footer p {
        margin: 0;
        text-align: center;
      }

      .preview-footer a {
        color: inherit;
        text-decoration: none;
      }

      .preview-footer nav {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        width: 100%;
        margin-top: 1rem;
      }

      .preview-footer nav a:nth-child(1) {
        text-align: left;
      }

      .preview-footer nav a:nth-child(2) {
        text-align: center;
      }

      .preview-footer nav a:nth-child(3) {
        text-align: right;
      }

      @media (max-width: 768px) {
        .preview-footer {
          width: 95vw;
        }

        .photo-comment {
          margin-bottom: 3rem;
        }
      }

      .preview-notice {
        min-height: 100vh;
        display: grid;
        place-items: center;
        padding: 1rem;
        font-size: 1rem;
        line-height: 1rem;
        text-align: center;
      }
    </style>
  </head>
  <body>
    <?php if ($status !== 200): ?>
      <main class="preview-notice"><?= la_h($unavailableMessage) ?></main>
    <?php elseif (count($shots) === 0): ?>
      <main class="preview-notice">Images are being prepared. Please return shortly.</main>
    <?php else: ?>
      <main class="preview" aria-label="Protected client preview">
        <section class="tag-stage tag-stage--opening" aria-label="LIREAUTOURDUMONDE commercial photography project">
          <p class="project-tag"><span>LIREAUTOURDUMONDE</span><span>commercial photography project</span></p>
        </section>

        <?php foreach ($shots as $index => $shot): ?>
          <?php $mediaKey = la_preview_media_key($token, (string) $shot['id']); ?>
          <figure class="preview-photo">
            <div class="preview-image<?= !empty($preview['showWatermark']) ? ' has-watermark' : '' ?>">
              <img
                src="<?= la_h($previewEndpoint . '&shot=' . rawurlencode($mediaKey)) ?>"
                alt=""
                draggable="false"
                loading="<?= $index === 0 ? 'eager' : 'lazy' ?>"
                decoding="async"
                <?= $index === 0 ? 'fetchpriority="high"' : '' ?>
              />
            </div>
            <?php $existingComment = $commentsByShot[(string) $shot['id']] ?? []; ?>
            <form class="photo-comment<?= trim((string) ($existingComment['text'] ?? '')) !== '' ? ' is-filled' : '' ?>" data-comment-form data-shot-id="<?= la_h((string) $shot['id']) ?>">
                <label>
                  <span>Comment edits for this photo</span>
                  <textarea
                    name="comment"
                    rows="1"
                    maxlength="1500"
                    placeholder="Комментарий или правка"
                    aria-label="Comment edits for photo <?= $index + 1 ?>"
                  ><?= la_h((string) ($existingComment['text'] ?? '')) ?></textarea>
                </label>
                <p class="photo-comment__status" role="status" aria-live="polite"></p>
            </form>
          </figure>
          <?php if ($index < count($shots) - 1): ?>
            <section class="tag-stage tag-stage--between" aria-label="LIREAUTOURDUMONDE commercial photography project">
              <p class="project-tag"><span>LIREAUTOURDUMONDE</span><span>commercial photography project</span></p>
            </section>
          <?php endif; ?>
        <?php endforeach; ?>

        <section class="tag-stage tag-stage--final" aria-label="LIREAUTOURDUMONDE commercial photography project">
          <p class="project-tag"><span>LIREAUTOURDUMONDE</span><span>commercial photography project</span></p>
          <footer class="preview-footer">
            <p>LAUNCHED AND CURATED BY ANTON AND <a href="https://photode.ru/">LUCIUS P.</a></p>
            <nav aria-label="LIREAUTOURDUMONDE contact links">
              <a href="https://t.me/lireautourdu">TELEGRAM</a>
              <a href="https://www.instagram.com/_astaroh_/">INSTAGRAM</a>
              <a href="mailto:inbox@lireautour.ru">EMAIL</a>
            </nav>
          </footer>
        </section>
      </main>
    <?php endif; ?>

    <script nonce="<?= la_h($nonce) ?>">
      (() => {
        const stop = (event) => event.preventDefault();
        const commentEndpoint = <?= json_encode($previewEndpoint, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
        const commentStates = new WeakMap();
        const normalizedComment = (value) => String(value || "").trim().replace(/\s+/g, " ");
        const resizeComment = (textarea) => {
          textarea.style.height = "auto";
          textarea.style.height = `${Math.max(38, textarea.scrollHeight)}px`;
        };
        const syncCommentAppearance = (form, textarea) => {
          form.classList.toggle("is-filled", normalizedComment(textarea.value) !== "");
          resizeComment(textarea);
        };
        const saveComment = async (form, { keepalive = false } = {}) => {
          const textarea = form.querySelector("textarea");
          const status = form.querySelector("[role='status']");
          const state = commentStates.get(form);
          if (!textarea || !status || !state) return;
          window.clearTimeout(state.timer);
          state.timer = 0;
          const text = textarea.value;
          const normalized = normalizedComment(text);
          if (normalized === state.savedText && !state.failed) return;
          if (state.saving) {
            state.queued = true;
            return;
          }
          state.saving = true;
          state.queued = false;
          state.failed = false;
          form.dataset.saveState = "saving";
          status.textContent = "Saving comment";
          try {
            const response = await fetch(commentEndpoint, {
              method: "POST",
              credentials: "same-origin",
              keepalive,
              headers: { "Content-Type": "application/json" },
              body: JSON.stringify({
                shotId: form.dataset.shotId,
                text
              })
            });
            const raw = await response.text();
            let payload = {};
            try {
              payload = JSON.parse(raw);
            } catch {
              payload = { message: raw };
            }
            if (!response.ok) throw new Error(payload?.message || "Could not save the comment.");
            state.savedText = normalized;
            form.dataset.saveState = "saved";
            status.textContent = payload.saved ? "Comment saved" : "Comment cleared";
          } catch (error) {
            state.failed = true;
            form.dataset.saveState = "error";
            status.textContent = error?.message || "Could not save comment";
          } finally {
            state.saving = false;
            if (state.queued || (!state.failed && normalizedComment(textarea.value) !== state.savedText)) {
              state.timer = window.setTimeout(() => saveComment(form), 350);
            }
          }
        };
        const scheduleCommentSave = (form, delay = 700) => {
          const state = commentStates.get(form);
          if (!state) return;
          window.clearTimeout(state.timer);
          state.timer = window.setTimeout(() => saveComment(form), delay);
        };
        document.querySelectorAll("[data-comment-form]").forEach((form) => {
          const textarea = form.querySelector("textarea");
          if (!textarea) return;
          commentStates.set(form, {
            timer: 0,
            saving: false,
            queued: false,
            failed: false,
            savedText: normalizedComment(textarea.value)
          });
          syncCommentAppearance(form, textarea);
        });
        document.addEventListener("contextmenu", stop);
        document.addEventListener("dragstart", stop);
        document.addEventListener("copy", stop);
        document.addEventListener("keydown", (event) => {
          const blocked = event.metaKey || event.ctrlKey;
          if (blocked && ["s", "u", "p"].includes(event.key.toLowerCase())) stop(event);
        });
        document.addEventListener("input", (event) => {
          const textarea = event.target.closest("[data-comment-form] textarea");
          if (!textarea) return;
          const form = textarea.closest("[data-comment-form]");
          if (!form) return;
          syncCommentAppearance(form, textarea);
          scheduleCommentSave(form);
        });
        document.addEventListener("focusout", (event) => {
          const textarea = event.target.closest("[data-comment-form] textarea");
          if (!textarea) return;
          const form = textarea.closest("[data-comment-form]");
          if (form) void saveComment(form);
        });
        document.addEventListener("submit", (event) => {
          const form = event.target.closest("[data-comment-form]");
          if (!form) return;
          event.preventDefault();
          void saveComment(form);
        });
        window.addEventListener("pagehide", () => {
          document.querySelectorAll("[data-comment-form]").forEach((form) => {
            const textarea = form.querySelector("textarea");
            const state = commentStates.get(form);
            if (textarea && state && normalizedComment(textarea.value) !== state.savedText) {
              void saveComment(form, { keepalive: true });
            }
          });
        });
      })();
    </script>
  </body>
</html>
