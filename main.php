<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/bootstrap.php';
auth_require_fresh_page_entry();
$csrf = auth_csrf_token();
$assetVersion = (string) max(
    (int) (@filemtime(__DIR__ . '/m6.css') ?: 0),
    (int) (@filemtime(__DIR__ . '/m6-app.js') ?: 0)
);
?><!doctype html>
<html lang="ru">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#0a0a0a" />
    <meta name="robots" content="noindex, nofollow" />
    <meta name="csrf-token" content="<?= auth_h($csrf) ?>" />
    <title>LIREAUTOUR Admin</title>
    <link rel="stylesheet" href="./m6.css?v=<?= auth_h($assetVersion) ?>" />
  </head>
  <body>
    <div id="app">
      <div class="m6-boot">Lireautour</div>
    </div>
    <noscript>
      <div class="noscript">JavaScript is required for the admin interface.</div>
    </noscript>
    <script src="./m6-app.js?v=<?= auth_h($assetVersion) ?>" defer></script>
    <script src="./auth/passkey.js" data-auth-base="./auth" defer></script>
  </body>
</html>
