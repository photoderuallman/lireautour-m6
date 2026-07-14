<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

auth_require_authenticated();

$csrf = auth_csrf_token();
$userId = auth_current_user_id();
$credentials = $userId ? auth_active_credentials($userId) : [];
?><!doctype html>
<html lang="ru">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#080808" />
    <meta name="robots" content="noindex, nofollow" />
    <title>LIREAUTOUR Passkeys</title>
    <link rel="stylesheet" href="../styles.css" />
    <link rel="stylesheet" href="./styles.css" />
  </head>
  <body>
    <main class="auth-page">
      <section class="auth-card">
        <p class="overline">registered passkeys</p>
        <h1>PASSKEYS</h1>
        <?php if (count($credentials) < 2): ?>
          <div class="auth-status" data-tone="error">Register at least two passkeys to avoid lockout.</div>
        <?php endif; ?>
        <div class="credential-list">
          <?php foreach ($credentials as $credential): ?>
            <article class="credential-row">
              <div>
                <strong><?= auth_h($credential['device_label'] ?: 'Apple device') ?></strong>
                <small>created <?= auth_h($credential['created_at']) ?><?= $credential['last_used_at'] ? ' / used ' . auth_h($credential['last_used_at']) : '' ?></small>
              </div>
              <form method="post" action="./revoke-credential.php" onsubmit="return confirm('Revoke this passkey?');">
                <input type="hidden" name="_csrf" value="<?= auth_h($csrf) ?>" />
                <input type="hidden" name="id" value="<?= (int) $credential['id'] ?>" />
                <button type="submit" class="danger">Revoke</button>
              </form>
            </article>
          <?php endforeach; ?>
        </div>
        <a class="auth-button primary" href="./setup.php">Register another passkey</a>
        <a class="auth-link" href="./recovery-codes.php">Recovery codes</a>
        <a class="auth-link" href="../main.php#settings">Back to admin security</a>
      </section>
    </main>
  </body>
</html>
