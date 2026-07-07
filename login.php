<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/bootstrap.php';

if (auth_is_authenticated()) {
    header('Location: ' . auth_safe_redirect_target((string) ($_GET['next'] ?? './main.php')), true, 302);
    exit;
}

$csrf = auth_csrf_token();
$hasCredentials = auth_public_credential_count() > 0;
$next = auth_safe_redirect_target((string) ($_GET['next'] ?? './main.php'));
?><!doctype html>
<html lang="ru">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#f5f5f7" />
    <meta name="robots" content="noindex, nofollow" />
    <meta name="csrf-token" content="<?= auth_h($csrf) ?>" />
    <title>LIREAUTOUR Login</title>
    <link rel="stylesheet" href="./styles.css" />
    <link rel="stylesheet" href="./auth/styles.css" />
  </head>
  <body>
    <main class="auth-page"<?= $hasCredentials ? ' data-passkey-conditional' : '' ?>>
      <section class="auth-card">
        <p class="overline">admin.lireautour.ru</p>
        <h1>LIREAUTOUR ADMIN</h1>
        <?php if ($hasCredentials): ?>
          <p>Continue with a registered passkey. Face ID, Touch ID, or device passcode stays on your device.</p>
          <button type="button" class="primary" data-passkey-login>Continue with Face ID / Touch ID</button>
        <?php else: ?>
          <p>No passkeys are registered yet. Open setup while registration is enabled.</p>
          <a class="auth-button primary" href="./auth/setup.php">Open setup</a>
        <?php endif; ?>
        <a class="auth-link" href="./auth/recovery.php?next=<?= rawurlencode($next) ?>">Use recovery code</a>
        <div class="auth-status" data-auth-status></div>
      </section>
    </main>
    <script src="./auth/passkey.js" defer></script>
  </body>
</html>
