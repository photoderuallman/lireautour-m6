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
header("Content-Security-Policy: default-src 'none'; img-src 'self'; font-src 'self'; style-src 'unsafe-inline'; script-src 'nonce-{$nonce}'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");

$appBase = la_base_path();
$pagePath = rtrim($appBase, '/') . '/' . rawurlencode($token);
$fontSemi = rtrim($appBase, '/') . '/AeonikTRIAL-SemiBold.otf';

$shots = [];
if ($status === 200 && $preview) {
    $shotMap = la_shot_map(la_read_store()['shots'] ?? []);
    foreach ($preview['shotIds'] ?? [] as $shotId) {
        $shot = $shotMap[$shotId] ?? null;
        if (is_array($shot) && !empty($shot['protected']) && ($shot['previewId'] ?? '') === ($preview['id'] ?? '')) {
            $shots[] = $shot;
        }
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

      .preview-photo img {
        display: block;
        width: 100vw;
        height: auto;
        pointer-events: none;
      }

      .preview-photo::after {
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
            <img
              src="<?= la_h($pagePath . '/media/' . $mediaKey . '.jpg') ?>"
              alt=""
              draggable="false"
              loading="<?= $index === 0 ? 'eager' : 'lazy' ?>"
              decoding="async"
              <?= $index === 0 ? 'fetchpriority="high"' : '' ?>
            />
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
              <a href="https://www.instagram.com/astaroh/">INSTAGRAM</a>
              <a href="mailto:inbox@lireautour.ru">EMAIL</a>
            </nav>
          </footer>
        </section>
      </main>
    <?php endif; ?>

    <script nonce="<?= la_h($nonce) ?>">
      (() => {
        const stop = (event) => event.preventDefault();
        document.addEventListener("contextmenu", stop);
        document.addEventListener("dragstart", stop);
        document.addEventListener("copy", stop);
        document.addEventListener("keydown", (event) => {
          const blocked = event.metaKey || event.ctrlKey;
          if (blocked && ["s", "u", "p"].includes(event.key.toLowerCase())) stop(event);
        });
      })();
    </script>
  </body>
</html>
