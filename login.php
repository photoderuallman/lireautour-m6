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
    <meta name="theme-color" content="#080808" />
    <meta name="robots" content="noindex, nofollow" />
    <meta name="csrf-token" content="<?= auth_h($csrf) ?>" />
    <title>LIREAUTOUR Login</title>
    <link rel="stylesheet" href="./styles.css" />
  </head>
  <body>
    <main class="login-minimal">
      <section class="login-stack" aria-labelledby="login-title">
        <div class="login-mark" id="login-title">
        <span>LIREAUTOURDUMONDE</span>
        <span>commercial photography project</span>
        </div>
        <?php if ($hasCredentials): ?>
          <button type="button" class="login-passkey-button" data-passkey-login>Continue with passkey</button>
          <p class="login-note">Face ID, Touch ID or your security key opens after this click.</p>
        <?php else: ?>
          <p class="login-note">No passkey is registered in this installation.</p>
          <a class="login-passkey-button" href="./auth/setup.php">Set up a passkey</a>
        <?php endif; ?>
        <div class="login-status" data-auth-status></div>
        <nav class="login-links" aria-label="Login links">
          <?php if (!$hasCredentials): ?><a href="./auth/setup.php">setup</a><?php endif; ?>
          <a href="./auth/recovery.php?next=<?= rawurlencode($next) ?>">recovery</a>
        </nav>
      </section>
    </main>
    <script src="./auth/passkey.js" data-auth-base="./auth" defer></script>
  </body>
</html>
