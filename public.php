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

if (preg_match('/^c([1-5])\./', $host, $matches)) {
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
$topic = '';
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
        $topic = (string) ($page['topic'] ?? '');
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
        $topic = (string) ($profile['topic'] ?? '');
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
$empty = !$disabled && count($shots) === 0;
$title = 'LIREAUTOUR ' . strtoupper($cId);
?><!doctype html>
<html lang="ru">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#080808" />
    <?php if ($noindex): ?><meta name="robots" content="noindex, nofollow" /><?php endif; ?>
    <title><?= la_h($title) ?></title>
    <style>
      @font-face {
        font-family: "Lire Aeonik";
        src: url("<?= la_h(la_public_path('/AeonikTRIAL-Medium.otf')) ?>") format("opentype");
        font-weight: 500;
        font-style: normal;
        font-display: swap;
      }

      @font-face {
        font-family: "Lire Aeonik";
        src: url("<?= la_h(la_public_path('/AeonikTRIAL-SemiBold.otf')) ?>") format("opentype");
        font-weight: 600;
        font-style: normal;
        font-display: swap;
      }

      :root {
        --dark: #080808;
        --white: #ffffff;
        --ink: #090909;
        --muted-dark: #9b9b96;
        --muted-light: #70706b;
        --hairline-dark: rgba(255, 255, 255, 0.16);
        --gutter: clamp(18px, 4vw, 64px);
        --image-width: min(100%, 1680px);
        --image-gap: clamp(124px, 17vw, 260px);
        --ease: cubic-bezier(0.2, 0, 0, 1);
      }

      * {
        box-sizing: border-box;
      }

      html {
        min-width: 320px;
        min-height: 100%;
        margin: 0;
        background: var(--dark);
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
      }

      body {
        min-width: 320px;
        min-height: 100%;
        margin: 0;
        background: var(--white);
        color: var(--ink);
        font-family: "Lire Aeonik", -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        font-weight: 500;
        letter-spacing: -0.015em;
      }

      ::selection {
        background: var(--white);
        color: var(--ink);
      }

      .stream ::selection,
      .state ::selection {
        background: var(--ink);
        color: var(--white);
      }

      a {
        color: currentColor;
        text-decoration: none;
        -webkit-tap-highlight-color: transparent;
      }

      a:focus-visible {
        outline: 2px solid currentColor;
        outline-offset: 5px;
      }

      p {
        margin: 0;
        text-wrap: pretty;
      }

      .identity {
        min-height: min(800px, 78vh);
        min-height: min(800px, 78svh);
        display: flex;
        background: var(--dark);
        color: var(--white);
      }

      .identity__inner {
        width: min(100%, 1760px);
        min-height: 100%;
        display: flex;
        flex: 1;
        flex-direction: column;
        justify-content: space-between;
        gap: clamp(74px, 12vw, 170px);
        margin-inline: auto;
        padding: max(22px, env(safe-area-inset-top)) var(--gutter) clamp(42px, 7vw, 94px);
      }

      .identity__top {
        min-height: 48px;
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 24px;
      }

      .identity__meta {
        color: var(--muted-dark);
        font-size: 11px;
        font-weight: 600;
        line-height: 1;
        letter-spacing: 0.1em;
        text-transform: uppercase;
      }

      .identity__links {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 8px;
      }

      .identity__links a {
        min-width: 44px;
        min-height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0 14px;
        box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.1);
        font-size: 11px;
        font-weight: 600;
        line-height: 1;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        transition-property: color, background-color, box-shadow, scale;
        transition-duration: 160ms;
        transition-timing-function: var(--ease);
      }

      .identity__links a:active {
        scale: 0.96;
      }

      .identity__content {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: clamp(28px, 5vw, 70px);
      }

      .mark {
        font-size: clamp(112px, 29vw, 360px);
        font-weight: 600;
        line-height: 0.68;
        letter-spacing: -0.095em;
        text-wrap: balance;
      }

      .identity__copy {
        max-width: 760px;
        display: grid;
        gap: 18px;
      }

      .topic {
        font-size: clamp(16px, 1.9vw, 28px);
        font-weight: 600;
        line-height: 1;
        letter-spacing: 0.04em;
        text-transform: uppercase;
      }

      .description {
        display: grid;
        gap: 0.42em;
        font-size: clamp(20px, 2.65vw, 42px);
        line-height: 1.02;
        letter-spacing: -0.04em;
      }

      .description-line {
        max-width: 31ch;
        white-space: pre-line;
      }

      .description-line:last-child:not(:first-child) {
        color: var(--muted-dark);
        font-size: 0.62em;
        line-height: 1.12;
        letter-spacing: -0.02em;
      }

      .stream,
      .state {
        background: var(--white);
        color: var(--ink);
      }

      .stream {
        padding: clamp(60px, 9vw, 140px) 0 max(28px, env(safe-area-inset-bottom));
      }

      .shot-card {
        width: var(--image-width);
        margin: 0 auto var(--image-gap);
      }

      .shot-card:last-of-type {
        margin-bottom: clamp(72px, 10vw, 150px);
      }

      .shot-card img {
        display: block;
        width: 100%;
        height: auto;
        background: #f0f0ed;
        outline: 1px solid rgba(0, 0, 0, 0.1);
        outline-offset: -1px;
      }

      .identity img {
        outline: 1px solid rgba(255, 255, 255, 0.1);
        outline-offset: -1px;
      }

      .client-caption {
        min-height: 40px;
        display: flex;
        align-items: flex-start;
        justify-content: center;
        padding: 8px var(--gutter) 0;
        font-size: 14px;
        line-height: 1;
        text-align: center;
        text-transform: lowercase;
        text-wrap: pretty;
      }

      .transition-mark {
        min-height: clamp(230px, 35vw, 510px);
        display: grid;
        place-items: center;
        margin: calc(var(--image-gap) * -0.38) auto calc(var(--image-gap) * 0.62);
        padding: 40px var(--gutter);
        text-align: center;
      }

      .transition-mark__text {
        font-size: clamp(17px, 2.3vw, 34px);
        font-weight: 600;
        line-height: 0.98;
        letter-spacing: -0.04em;
      }

      .transition-mark__text span {
        display: block;
      }

      .state {
        min-height: 52vh;
        min-height: 52svh;
        display: grid;
        place-items: center;
        padding: clamp(70px, 12vw, 180px) var(--gutter);
      }

      .state p {
        max-width: 28ch;
        color: var(--muted-light);
        font-size: clamp(18px, 2.1vw, 30px);
        line-height: 1.08;
        letter-spacing: -0.03em;
        text-align: center;
        text-wrap: balance;
      }

      @media (hover: hover) {
        .identity__links a:hover {
          background: var(--white);
          color: var(--ink);
          box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.16);
        }
      }

      @media (min-width: 760px) {
        :root {
          --image-width: min(90%, 1680px);
        }

        .identity__content {
          grid-template-columns: minmax(300px, 0.95fr) minmax(330px, 0.7fr);
          align-items: end;
        }

        .identity__copy {
          justify-self: end;
          padding-bottom: 4px;
        }
      }

      @media (max-width: 520px) {
        .identity__top {
          align-items: flex-start;
        }

        .identity__meta {
          max-width: 10ch;
          line-height: 1.1;
        }

        .identity__links {
          max-width: 190px;
        }

        .identity__links a {
          padding-inline: 11px;
          font-size: 10px;
        }
      }

      @media (prefers-reduced-motion: reduce) {
        *,
        *::before,
        *::after {
          transition-duration: 0.01ms !important;
          transition-delay: 0ms !important;
        }
      }
    </style>
  </head>
  <body>
    <header class="identity">
      <div class="identity__inner">
        <div class="identity__top">
          <span class="identity__meta">commercial portfolio</span>
          <?php if ($allowRootLink || ($isPitch && $allowCRootLink)): ?>
            <nav class="identity__links" aria-label="Навигация страницы">
              <?php if ($allowRootLink): ?>
                <a href="https://lireautour.ru/">LIREAUTOUR</a>
              <?php endif; ?>
              <?php if ($isPitch && $allowCRootLink): ?>
                <a href="/" aria-label="Открыть <?= la_h(strtoupper($cId)) ?>"><?= la_h(strtoupper($cId)) ?></a>
              <?php endif; ?>
            </nav>
          <?php endif; ?>
        </div>

        <div class="identity__content">
          <div class="mark"><?= la_h(strtoupper($cId)) ?></div>
          <?php if (trim($topic) !== '' || trim($description) !== '' || $clientLine !== ''): ?>
            <div class="identity__copy">
              <?php if (trim($topic) !== ''): ?><p class="topic"><?= la_h($topic) ?></p><?php endif; ?>
              <?php if (trim($description) !== '' || $clientLine !== ''): ?>
                <div class="description">
                  <?php if (trim($description) !== ''): ?><p class="description-line"><?= la_h($description) ?></p><?php endif; ?>
                  <?php if ($clientLine !== ''): ?><p class="description-line"><?= la_h($clientLine) ?></p><?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </header>

    <?php if ($disabled): ?>
      <main class="state"><p>Страница временно недоступна.</p></main>
    <?php elseif ($empty): ?>
      <main class="state"><p>Коллекция готовится к публикации.</p></main>
    <?php else: ?>
      <main class="stream" aria-label="<?= la_h($title) ?>">
        <?php foreach ($shots as $index => $shot): ?>
          <?php
            $clientName = la_client_name_for_shot($shot, $clientMap);
            $hasCaption = $clientName !== '';
            $showTransitionMark = $index < count($shots) - 1 && (($index + 1) % 4 === 0);
          ?>
          <article class="shot-card<?= $hasCaption ? ' has-caption' : '' ?>">
            <img
              src="<?= la_h($shot['imageUrl'] ?? '') ?>"
              alt=""
              loading="<?= $index === 0 ? 'eager' : 'lazy' ?>"
              decoding="async"
              <?= $index === 0 ? 'fetchpriority="high"' : '' ?>
            />
            <?php if ($hasCaption): ?>
              <div class="client-caption"><?= la_h(la_lower($clientName)) ?></div>
            <?php endif; ?>
          </article>
          <?php if ($showTransitionMark): ?>
            <div class="transition-mark" aria-label="LIREAUTOURDUMONDE commercial photography project">
              <div class="transition-mark__text">
                <span>LIREAUTOURDUMONDE</span>
                <span>commercial photography project</span>
              </div>
            </div>
          <?php endif; ?>
        <?php endforeach; ?>
      </main>
    <?php endif; ?>
  </body>
</html>
