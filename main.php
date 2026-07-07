<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/bootstrap.php';
auth_require_fresh_page_entry();
$csrf = auth_csrf_token();
?><!doctype html>
<html lang="ru">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#f5f5f7" />
    <meta name="robots" content="noindex, nofollow" />
    <meta name="csrf-token" content="<?= auth_h($csrf) ?>" />
    <title>LIREAUTOUR Admin</title>
    <link rel="stylesheet" href="./styles.css" />
  </head>
  <body>
    <div id="app">
      <div class="boot">LIREAUTOUR ADMIN</div>
    </div>
    <noscript>
      <div class="noscript">JavaScript is required for the admin interface.</div>
    </noscript>
    <script src="./app.js" defer></script>
  </body>
</html>
