<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

$data = la_normalize_assignments(la_read_store());
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$path = trim(parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '', '/');
$scriptPath = trim(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/');
if ($scriptPath !== '' && $path === $scriptPath) {
    $path = '';
}
$slug = $path !== '' ? explode('/', $path)[0] : '';
$cId = '';

if (preg_match('/^c([1-6])\./', $host, $matches)) {
    $cId = 'c' . $matches[1];
} elseif (isset($_GET['c']) && in_array($_GET['c'], la_c_ids(), true)) {
    $cId = (string) $_GET['c'];
}

if ($cId === '') {
    http_response_code(404);
    echo 'Not found';
    exit;
}

$profile = null;
foreach ($data['cProfiles'] as $item) {
    if (($item['id'] ?? '') === $cId) {
        $profile = $item;
        break;
    }
}

$page = null;
$isPitch = false;
$noindex = false;
$allowRootLink = true;
$allowCRootLink = false;
$description = '';
$featuredClientIds = [];
$shotIds = [];

if ($slug !== '') {
    foreach ($data['pitches'] as $pitch) {
        if (($pitch['parentC'] ?? '') === $cId && ($pitch['slug'] ?? '') === $slug) {
            $page = $pitch;
            break;
        }
    }

    $isPitch = true;
    $noindex = true;
    if ($page && ($page['published'] ?? false)) {
        $allowRootLink = (bool) ($page['allowLireautourRootLink'] ?? false);
        $allowCRootLink = (bool) ($page['allowCRootLink'] ?? false);
        $description = (string) ($page['description'] ?? '');
        $featuredClientIds = $page['featuredClientIds'] ?? [];
        $shotIds = $page['shotIds'] ?? [];
    } else {
        $page = null;
    }
} else {
    $allowRootLink = true;
    $allowCRootLink = false;
    if ($profile && ($profile['published'] ?? false)) {
        $description = (string) ($profile['description'] ?? '');
        $featuredClientIds = $profile['featuredClientIds'] ?? [];
        $shotIds = $profile['shotIds'] ?? [];
    } else {
        $noindex = true;
        $profile = null;
    }
}

$shotMap = la_shot_map($data['shots']);
$clientMap = la_client_map($data['clients'] ?? []);
$availableClients = la_clients_for_shots($shotIds, $shotMap, $clientMap);
$featuredClients = la_filter_featured_clients($featuredClientIds, $availableClients);
$clientLine = la_clients_line($featuredClients);
$shots = [];
foreach ($shotIds as $shotId) {
    if (isset($shotMap[$shotId])) {
        $shots[] = $shotMap[$shotId];
    }
}

$disabled = (!$isPitch && !$profile) || ($isPitch && !$page);
$title = 'LIREAUTOUR ' . strtoupper($cId);
?><!doctype html>
<html lang="ru">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#ffffff" />
    <?php if ($noindex): ?><meta name="robots" content="noindex, nofollow" /><?php endif; ?>
    <title><?= la_h($title) ?></title>
    <style>
      @font-face {
        font-family: "Lire Aeonik Semi";
        src: url("<?= la_h(la_public_path('/AeonikTRIAL-SemiBold.otf')) ?>") format("opentype");
        font-weight: 600;
        font-style: normal;
        font-display: swap;
      }

      @font-face {
        font-family: "Lire Aeonik Medium";
        src: url("<?= la_h(la_public_path('/AeonikTRIAL-Medium.otf')) ?>") format("opentype");
        font-weight: 500;
        font-style: normal;
        font-display: swap;
      }

      :root {
        --text: #000;
        --muted: #747474;
        --x: clamp(16px, 3.8vw, 44px);
        --image-width: 100%;
        --separator-gap: clamp(174px, 24vw, 264px);
        --caption-space: 28px;
      }

      * {
        box-sizing: border-box;
      }

      html,
      body {
        min-height: 100%;
        margin: 0;
        background: #fff;
        color: var(--text);
        font-family: "Lire Aeonik Medium", -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        letter-spacing: 0;
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
      }

      a {
        color: currentColor;
        text-decoration: none;
      }

      a:focus-visible {
        outline: 2px solid currentColor;
        outline-offset: 6px;
      }

      .topline {
        min-height: clamp(314px, 37vw, 472px);
        padding: max(26px, env(safe-area-inset-top)) var(--x) 42px;
      }

      .mark {
        display: inline-block;
        font-family: "Lire Aeonik Semi", -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        font-size: clamp(84px, 23vw, 148px);
        font-weight: 600;
        line-height: 0.78;
      }

      .description {
        max-width: min(520px, calc(100vw - var(--x) * 2));
        margin-top: 15px;
        font-size: clamp(16px, 4.05vw, 23px);
        font-weight: 500;
        line-height: 1.05;
        letter-spacing: 0;
      }

      .description-line + .description-line {
        margin-top: 0.36em;
      }

      .stream {
        display: block;
        padding-bottom: max(18px, env(safe-area-inset-bottom));
      }

      .shot-card {
        --current-caption-space: 0px;
        width: var(--image-width);
        margin: 0 auto var(--separator-gap);
      }

      .shot-card.has-caption {
        --current-caption-space: var(--caption-space);
        margin-bottom: calc(var(--separator-gap) - var(--caption-space));
      }

      .shot-card img {
        display: block;
        width: 100%;
        height: auto;
        outline: 0;
      }

      .client-caption {
        min-height: var(--caption-space);
        padding-top: 6px;
        color: var(--text);
        font-size: 16px;
        font-weight: 500;
        line-height: 1;
        text-align: center;
        text-transform: lowercase;
      }

      .separator {
        margin: 0 auto var(--separator-gap);
        color: var(--text);
        font-family: "Lire Aeonik Semi", -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        font-size: clamp(16px, 3.8vw, 24px);
        font-weight: 600;
        line-height: 1.02;
        text-align: center;
      }

      .separator span {
        display: block;
      }

      .disabled {
        min-height: 70vh;
        display: grid;
        place-items: center;
        padding: 24px;
        color: var(--muted);
        font-size: 14px;
        text-align: center;
      }

      @media (min-width: 760px) {
        :root {
          --image-width: 90%;
        }
      }
    </style>
  </head>
  <body>
    <header class="topline">
      <?php if ($isPitch && !$allowCRootLink): ?>
        <div class="mark"><?= la_h(strtoupper($cId)) ?></div>
      <?php elseif (!$isPitch && $allowRootLink): ?>
        <a class="mark" href="https://lireautour.ru/" aria-label="LIREAUTOUR root"><?= la_h(strtoupper($cId)) ?></a>
      <?php else: ?>
        <a class="mark" href="/" aria-label="<?= la_h(strtoupper($cId)) ?> root"><?= la_h(strtoupper($cId)) ?></a>
      <?php endif; ?>
      <?php if (trim($description) !== '' || $clientLine !== ''): ?>
        <div class="description">
          <?php if (trim($description) !== ''): ?><div class="description-line"><?= la_h($description) ?></div><?php endif; ?>
          <?php if ($clientLine !== ''): ?><div class="description-line"><?= la_h($clientLine) ?></div><?php endif; ?>
        </div>
      <?php endif; ?>
    </header>

    <?php if ($disabled): ?>
      <main class="disabled">Page is currently disabled.</main>
    <?php else: ?>
      <main class="stream" aria-label="<?= la_h($title) ?>">
        <?php foreach ($shots as $index => $shot): ?>
          <?php
            $clientId = (string) ($shot['clientId'] ?? '');
            $client = $clientMap[$clientId] ?? null;
            $hasCaption = is_array($client) && trim((string) ($client['name'] ?? '')) !== '';
          ?>
          <article class="shot-card<?= $hasCaption ? ' has-caption' : '' ?>">
            <img src="<?= la_h($shot['imageUrl'] ?? '') ?>" alt="" loading="lazy" decoding="async" />
            <?php if ($hasCaption): ?>
              <div class="client-caption"><?= la_h(la_lower((string) ($client['name'] ?? ''))) ?></div>
            <?php endif; ?>
          </article>
          <?php if ($index < count($shots) - 1): ?>
            <div class="separator" aria-label="LIREAUTOURDUMONDE commercial photography project">
              <span>LIREAUTOURDUMONDE</span>
              <span>commercial photography project</span>
            </div>
          <?php endif; ?>
        <?php endforeach; ?>
      </main>
    <?php endif; ?>
  </body>
</html>
