<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

auth_require_authenticated();

$codes = [];
$csrf = auth_csrf_token();
$userId = auth_current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    auth_require_csrf_page();
    if ($userId) {
        $codes = auth_generate_recovery_codes($userId, 10);
    }
}
?><!doctype html>
<html lang="ru">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#080808" />
    <meta name="robots" content="noindex, nofollow" />
    <title>LIREAUTOUR Recovery Codes</title>
    <link rel="stylesheet" href="../styles.css" />
    <link rel="stylesheet" href="./styles.css" />
  </head>
  <body>
    <main class="auth-page">
      <section class="auth-card">
        <p class="overline">recovery</p>
        <h1>CODES</h1>
        <p>Each code works once and is stored only as a strong server-side hash. Generating new codes invalidates unused old codes.</p>
        <?php if ($codes): ?>
          <div class="recovery-list">
            <?php foreach ($codes as $code): ?><code><?= auth_h($code) ?></code><?php endforeach; ?>
          </div>
        <?php else: ?>
          <form method="post">
            <input type="hidden" name="_csrf" value="<?= auth_h($csrf) ?>" />
            <button type="submit" class="primary">Generate new recovery codes</button>
          </form>
        <?php endif; ?>
        <a class="auth-link" href="../main.php#settings">Back to admin security</a>
      </section>
    </main>
  </body>
</html>
