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
    <meta name="theme-color" content="#080808" />
    <meta name="robots" content="noindex, nofollow" />
    <meta name="csrf-token" content="<?= auth_h($csrf) ?>" />
    <title>LIREAUTOUR Admin</title>
    <link rel="stylesheet" href="./styles.css" />
  </head>
  <body>
    <div id="app">
      <div class="boot">
        <div class="boot-mark">
          <strong>LIREAUTOURDUMONDE</strong>
          <span>commercial photography project</span>
        </div>
        <i></i>
      </div>
    </div>
    <noscript>
      <div class="noscript">JavaScript is required for the admin interface.</div>
    </noscript>
    <script src="./app.js" defer></script>
    <script src="./auth/passkey.js" data-auth-base="./auth" defer></script>
  </body>
</html>
