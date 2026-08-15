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
$assetVersion = (string) max(
    (int) (@filemtime(__DIR__ . '/m6-auth.css') ?: 0),
    (int) (@filemtime(__DIR__ . '/auth/passkey.js') ?: 0)
);
?><!doctype html>
<html lang="ru">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#0a0a0a" />
    <meta name="robots" content="noindex, nofollow" />
    <meta name="csrf-token" content="<?= auth_h($csrf) ?>" />
    <title>LIREAUTOUR Login</title>
    <link rel="stylesheet" href="./m6-auth.css?v=<?= auth_h($assetVersion) ?>" />
  </head>
  <body>
    <main class="m6-login"<?= $hasCredentials ? ' data-passkey-auto' : '' ?>>
      <a class="m6-login__brand" href="https://lireautour.ru/">Lireautour</a>
      <section class="m6-login__verification" aria-labelledby="login-title">
        <h1 id="login-title">Passkey verification</h1>
        <?php if ($hasCredentials): ?>
          <button type="button" class="m6-login__passkey" data-passkey-login aria-label="Retry passkey verification">Passkey verification</button>
        <?php else: ?>
          <a class="m6-login__setup" href="./auth/setup.php">Set up a passkey</a>
        <?php endif; ?>
        <div class="m6-login__status" data-auth-status aria-live="polite"></div>
      </section>
    </main>
    <script src="./auth/passkey.js?v=<?= auth_h($assetVersion) ?>" data-auth-base="./auth" defer></script>
  </body>
</html>
