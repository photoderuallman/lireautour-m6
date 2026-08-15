<?php
declare(strict_types=1);

$deploymentConfig = __DIR__ . '/config.deploy.php';
if (is_file($deploymentConfig)) {
    require_once $deploymentConfig;
}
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
$description = '';
$topic = (string) ($profile['topic'] ?? '');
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
        $description = (string) ($page['description'] ?? '');
        $shotIds = $page['shotIds'] ?? [];
    } else {
        $page = null;
    }
} elseif ($profile && ($profile['published'] ?? false)) {
    $description = (string) ($profile['description'] ?? '');
    $shotIds = $profile['shotIds'] ?? [];
} else {
    $noindex = true;
    $profile = null;
}

$shotMap = la_shot_map($data['shots']);
$clientMap = la_client_map($data['clients'] ?? []);
$shots = [];
foreach (la_unique_strings($shotIds) as $shotId) {
    if (isset($shotMap[$shotId])) {
        $shots[] = $shotMap[$shotId];
    }
}

$disabled = (!$isPitch && !$profile) || ($isPitch && !$page);
$empty = !$disabled && count($shots) === 0;
$cNumber = strtoupper($cId);
$displayTopic = $topic !== '' ? strtoupper($topic) : '';
$pitchLabel = '';
if ($isPitch && $page) {
    $rootShotIds = la_unique_strings($profile['shotIds'] ?? []);
    $pageShotIds = la_unique_strings($page['shotIds'] ?? []);
    $removed = count(array_diff($rootShotIds, $pageShotIds));
    $createdAt = strtotime((string) ($page['launchedAt'] ?? ''));
    $createdDate = $createdAt === false ? '--.--' : gmdate('d.m', $createdAt);
    $pitchLabel = 'PITCH ' . str_pad((string) $removed, 2, '0', STR_PAD_LEFT) . ' ' . $createdDate;
}
$title = 'LIREAUTOUR M6 ' . $cNumber . ($topic !== '' ? ' — ' . $topic : '');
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
        font-family: "Lire Aeonik";
        src: url("<?= la_h(la_public_path('/AeonikTRIAL-SemiBold.otf')) ?>") format("opentype");
        font-weight: 600;
        font-style: normal;
        font-display: swap;
      }

      :root {
        color-scheme: light;
        --bg: #fff;
        --text: #000;
        --tag-width: 15.25rem;
      }

      * {
        box-sizing: border-box;
      }

      html {
        min-width: 320px;
        min-height: 100%;
        background: var(--bg);
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
      }

      body {
        min-width: 320px;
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

      .collection,
      .tag-stage {
        width: 100%;
      }

      .tag-stage {
        position: relative;
      }

      .tag-stage--opening {
        height: calc(50vh + 22rem);
      }

      .tag-stage--final {
        height: calc(50vh + 11rem);
      }

      .tag-stage--between {
        height: 22rem;
      }

      .collection-heading {
        position: absolute;
        left: 50%;
        width: var(--tag-width);
        max-width: calc(100vw - 2rem);
        margin: 0;
        transform: translateX(-50%);
        text-align: center;
      }

      .collection-heading {
        top: 25vh;
      }

      .collection-heading h1 {
        margin: 0;
        font-size: 48px;
        font-weight: 600;
        line-height: 48px;
      }

      .collection-topic {
        display: block;
        margin-top: 0.25rem;
        font-size: 1rem;
        font-weight: 600;
        letter-spacing: normal;
        line-height: 1rem;
      }

      .collection-heading p {
        width: 100%;
        margin: 0.5rem auto 0;
        font-size: 1rem;
        font-weight: 600;
        line-height: 1rem;
        text-wrap: balance;
        white-space: pre-line;
      }

      .project-tag,
      .collection-final {
        position: absolute;
        left: 50%;
        width: max-content;
        max-width: calc(100vw - 2rem);
        margin: 0;
        transform: translateX(-50%);
        text-align: center;
        color: var(--text);
        font-size: 1rem;
        font-weight: 600;
        line-height: 1rem;
      }

      .project-tag span,
      .collection-final span {
        display: block;
      }

      .project-tag span {
        white-space: nowrap;
      }

      .tag-stage--opening .project-tag {
        top: calc(50vh - 1rem);
      }

      .tag-stage--between .project-tag,
      .tag-stage--final .collection-final {
        top: 10rem;
      }

      .collection-photo {
        position: relative;
        width: 100vw;
        margin: 0;
      }

      .collection-photo picture {
        display: block;
      }

      .collection-photo img {
        display: block;
        width: 100vw;
        height: auto;
        pointer-events: none;
      }

      .client-tag {
        margin: 0;
        padding: 1rem 1rem 0;
        font-size: 1rem;
        font-weight: 600;
        line-height: 1rem;
        text-align: center;
      }

      .collection-footer {
        position: absolute;
        top: 21rem;
        left: 50%;
        width: 30vw;
        padding: 0;
        transform: translateX(-50%);
      }

      .tag-stage--final.is-pitch .collection-footer {
        top: 22rem;
      }

      .collection-footer p {
        margin: 0;
        letter-spacing: -0.035em;
        white-space: nowrap;
        text-align: center;
      }

      .collection-footer a {
        color: inherit;
        text-decoration: none;
      }

      .collection-footer nav {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        width: 100%;
        margin-top: 1rem;
      }

      .collection-footer nav a:nth-child(1) {
        text-align: left;
      }

      .collection-footer nav a:nth-child(2) {
        text-align: center;
      }

      .collection-footer nav a:nth-child(3) {
        text-align: right;
      }

      @media (max-width: 768px) {
        .tag-stage--opening {
          height: calc(50vh + 11rem);
        }

        .collection-footer {
          width: 95vw;
        }
      }

      .state {
        min-height: 100vh;
        display: grid;
        place-items: center;
        padding: 1rem;
        text-align: center;
      }
    </style>
  </head>
  <body>
    <?php if ($disabled): ?>
      <main class="state">Страница временно недоступна.</main>
    <?php elseif ($empty): ?>
      <main class="state">Коллекция готовится к публикации.</main>
    <?php else: ?>
      <main class="collection" aria-label="<?= la_h($title) ?>">
        <section class="tag-stage tag-stage--opening" aria-label="<?= la_h($cNumber) ?>">
          <div class="collection-heading">
            <h1><?= la_h($cNumber) ?></h1>
            <?php if ($displayTopic !== ''): ?><span class="collection-topic"><?= la_h($displayTopic) ?></span><?php endif; ?>
          </div>
          <p class="project-tag"><span>LIREAUTOURDUMONDE</span><span>commercial photography project</span></p>
        </section>

        <?php foreach ($shots as $index => $shot): ?>
          <?php $clientName = la_client_name_for_shot($shot, $clientMap); ?>
          <figure class="collection-photo">
            <picture>
              <?php if (!empty($shot['mobileUrl'])): ?>
                <source media="(max-width: 767px)" srcset="<?= la_h(la_media_url($shot['mobileUrl'])) ?>" />
              <?php endif; ?>
              <img
                src="<?= la_h(la_media_url($shot['imageUrl'] ?? '')) ?>"
                alt=""
                draggable="false"
                loading="<?= $index === 0 ? 'eager' : 'lazy' ?>"
                decoding="async"
                <?= $index === 0 ? 'fetchpriority="high"' : '' ?>
              />
            </picture>
            <?php if ($clientName !== ''): ?><p class="client-tag"><?= la_h($clientName) ?></p><?php endif; ?>
          </figure>
          <?php if ($index < count($shots) - 1): ?>
            <section class="tag-stage tag-stage--between" aria-label="LIREAUTOURDUMONDE commercial photography project">
              <p class="project-tag"><span>LIREAUTOURDUMONDE</span><span>commercial photography project</span></p>
            </section>
          <?php endif; ?>
        <?php endforeach; ?>

        <section class="tag-stage tag-stage--final<?= $pitchLabel !== '' ? ' is-pitch' : '' ?>" aria-label="<?= la_h($title) ?>">
          <p class="collection-final"><span><?= la_h('LIREAUTOUR M6 ' . $cNumber) ?></span><?php if ($pitchLabel !== ''): ?><span><?= la_h($pitchLabel) ?></span><?php endif; ?></p>
          <footer class="collection-footer">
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
  </body>
</html>
