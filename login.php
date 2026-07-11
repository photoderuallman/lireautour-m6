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
  </head>
  <body>
    <main class="login-minimal"<?= $hasCredentials ? ' data-passkey-auto-login' : '' ?>>
      <button type="button" class="login-mark"<?= $hasCredentials ? ' data-passkey-login' : '' ?>>
        <span>LIREAUTOURDUMONDE</span>
        <span>commercial photography project</span>
      </button>
      <nav class="login-links" aria-label="Login links">
        <a href="./auth/setup.php">setup</a>
        <a href="./auth/recovery.php?next=<?= rawurlencode($next) ?>">recovery</a>
      </nav>
      <div class="login-status" data-auth-status></div>
    </main>
    <script src="./auth/passkey.js" defer></script>
  </body>
</html>
