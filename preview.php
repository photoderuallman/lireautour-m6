<?php
declare(strict_types=1);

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

if ($token !== '' && preg_match('/^[A-Za-z0-9_-]{20,128}$/', $token)) {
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

$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '';
$previewPosition = strpos($requestPath, '/preview/');
$appBase = $previewPosition !== false ? substr($requestPath, 0, $previewPosition) : la_base_path();
$pagePath = rtrim($appBase, '/') . '/preview/' . rawurlencode($token);
$fontMedium = rtrim($appBase, '/') . '/AeonikTRIAL-Medium.otf';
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

$watermark = $preview ? la_preview_watermark_text((string) ($preview['watermarkLabel'] ?? '')) : 'LIREAUTOURDUMONDE';
$clientName = $preview ? trim((string) ($preview['clientName'] ?? '')) : '';
?><!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#070707" />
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

      @font-face {
        font-family: "Lire Aeonik";
        src: url("<?= la_h($fontMedium) ?>") format("opentype");
        font-weight: 500;
        font-display: swap;
      }

      :root {
        color-scheme: dark;
        --bg: #070707;
        --text: #f5f5f3;
        --muted: rgba(255, 255, 255, 0.48);
        --x: clamp(16px, 3vw, 44px);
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
        user-select: none;
        -webkit-user-select: none;
        -webkit-touch-callout: none;
      }

      .topline {
        min-height: clamp(164px, 22vw, 292px);
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 32px;
        padding: max(20px, env(safe-area-inset-top)) var(--x) 48px;
      }

      .mark,
      .client {
        margin: 0;
        font-size: clamp(15px, 1.45vw, 20px);
        font-weight: 600;
        line-height: 0.98;
        text-wrap: balance;
      }

      .mark span {
        display: block;
      }

      .client {
        max-width: min(42vw, 420px);
        color: var(--muted);
        text-align: right;
      }

      .stream {
        display: grid;
        gap: clamp(112px, 17vw, 260px);
        padding: 0 0 max(72px, env(safe-area-inset-bottom));
      }

      .protected-frame {
        position: relative;
        width: min(94vw, 1680px);
        margin: 0 auto;
        overflow: hidden;
        background: #111;
        box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.1);
      }

      .protected-frame::after {
        content: attr(data-watermark);
        position: absolute;
        inset: 50% auto auto 50%;
        z-index: 2;
        max-width: 84%;
        transform: translate(-50%, -50%);
        color: rgba(255, 255, 255, 0.28);
        font-size: clamp(14px, 2vw, 30px);
        font-weight: 600;
        line-height: 1;
        overflow: hidden;
        text-align: center;
        text-shadow: 0 1px 12px rgba(0, 0, 0, 0.42);
        text-overflow: ellipsis;
        white-space: nowrap;
        pointer-events: none;
      }

      img {
        display: block;
        width: 100%;
        height: auto;
        pointer-events: none;
      }

      .empty,
      .unavailable {
        min-height: 58vh;
        display: grid;
        place-items: center;
        padding: 32px var(--x);
        color: var(--muted);
        font-size: 15px;
        line-height: 1.25;
        text-align: center;
        text-wrap: pretty;
      }

      @media (max-width: 640px) {
        .topline {
          min-height: 188px;
          display: grid;
          grid-template-columns: 1fr;
        }

        .client {
          max-width: 80vw;
          text-align: left;
        }

        .protected-frame {
          width: 100%;
          box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.1);
        }
      }
    </style>
  </head>
  <body>
    <header class="topline">
      <p class="mark"><span>LIREAUTOURDUMONDE</span><span>protected client preview</span></p>
      <?php if ($status === 200 && $clientName !== ''): ?><p class="client"><?= la_h($clientName) ?></p><?php endif; ?>
    </header>

    <?php if ($status !== 200): ?>
      <main class="unavailable"><?= la_h($unavailableMessage) ?></main>
    <?php elseif (count($shots) === 0): ?>
      <main class="empty">Images are being prepared. Please return shortly.</main>
    <?php else: ?>
      <main class="stream" aria-label="Protected client preview">
        <?php foreach ($shots as $index => $shot): ?>
          <?php $mediaKey = la_preview_media_key($token, (string) $shot['id']); ?>
          <figure class="protected-frame" data-watermark="<?= la_h($watermark) ?>">
            <img
              src="<?= la_h($pagePath . '/media/' . $mediaKey . '.jpg') ?>"
              alt=""
              draggable="false"
              loading="<?= $index === 0 ? 'eager' : 'lazy' ?>"
              decoding="async"
              <?= $index === 0 ? 'fetchpriority="high"' : '' ?>
            />
          </figure>
        <?php endforeach; ?>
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
