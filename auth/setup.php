<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$message = '';
$status = auth_registration_status();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    auth_require_csrf_page();
    if (!auth_rate_limit_allow('setup-secret', 8, 900)) {
        $message = 'Too many setup attempts. Try again later.';
    } elseif (auth_verify_setup_password((string) ($_POST['setup_password'] ?? ''))) {
        auth_grant_setup_session();
        auth_rate_limit_reset('setup-secret');
        header('Location: ./setup.php', true, 302);
        exit;
    } else {
        $message = 'Setup password was not accepted.';
    }
}

$csrf = auth_csrf_token();
$setupReady = auth_is_authenticated(false) || auth_setup_session_valid();
$canRegister = auth_can_register_passkey();
?><!doctype html>
<html lang="ru">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#f5f5f7" />
    <meta name="robots" content="noindex, nofollow" />
    <meta name="csrf-token" content="<?= auth_h($csrf) ?>" />
    <title>LIREAUTOUR Setup</title>
    <link rel="stylesheet" href="../styles.css" />
    <link rel="stylesheet" href="./styles.css" />
  </head>
  <body>
    <main class="auth-page">
      <section class="auth-card">
        <p class="overline">passkey setup</p>
        <h1>LIREAUTOUR ADMIN</h1>
        <p><?= auth_h($status['reason']) ?></p>
        <?php if ($message !== ''): ?><div class="auth-status" data-tone="error"><?= auth_h($message) ?></div><?php endif; ?>

        <?php if (!$status['open']): ?>
          <a class="auth-link" href="../login.php">Back to login</a>
        <?php elseif (!$setupReady): ?>
          <?php if (!auth_setup_password_configured()): ?>
            <div class="auth-status" data-tone="error">Setup password hash is not configured on the server.</div>
          <?php else: ?>
            <form method="post" class="auth-form">
              <input type="hidden" name="_csrf" value="<?= auth_h($csrf) ?>" />
              <label>
                Setup password
                <input type="password" name="setup_password" autocomplete="current-password" required />
              </label>
              <button type="submit" class="primary">Unlock setup</button>
            </form>
          <?php endif; ?>
        <?php elseif ($canRegister): ?>
          <form class="auth-form" data-passkey-register>
            <label>
              Display name
              <input name="displayName" autocomplete="name" value="LIREAUTOUR Admin" />
            </label>
            <label>
              Device label
              <input name="deviceLabel" placeholder="Personal iPhone" autocomplete="off" required />
            </label>
            <button type="submit" class="primary">Register passkey</button>
          </form>
          <p class="auth-note">Register at least two passkeys, for example iPhone and Mac. Device label is manually entered and is not a verified hardware identity.</p>
          <div class="auth-status" data-auth-status></div>
        <?php endif; ?>
      </section>
    </main>
    <script src="./passkey.js" defer></script>
  </body>
</html>
