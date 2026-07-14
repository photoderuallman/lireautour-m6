<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$message = '';
$csrf = auth_csrf_token();
$next = auth_safe_redirect_target((string) ($_GET['next'] ?? '../main.php'), '../main.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    auth_require_csrf_page();
    if (!auth_rate_limit_allow('recovery-code', 8, 900)) {
        $message = 'Too many attempts. Try again later.';
    } else {
        $userId = auth_consume_recovery_code((string) ($_POST['recovery_code'] ?? ''));
        if ($userId && auth_find_user($userId)) {
            auth_rate_limit_reset('recovery-code');
            auth_login($userId);
            header('Location: ' . $next, true, 302);
            exit;
        }
        $message = 'Recovery code was not accepted.';
    }
}
?><!doctype html>
<html lang="ru">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#080808" />
    <meta name="robots" content="noindex, nofollow" />
    <title>LIREAUTOUR Recovery</title>
    <link rel="stylesheet" href="../styles.css" />
    <link rel="stylesheet" href="./styles.css" />
  </head>
  <body>
    <main class="auth-page">
      <section class="auth-card">
        <p class="overline">recovery</p>
        <h1>RECOVERY</h1>
        <p>Use a one-time recovery code generated from the protected passkey page.</p>
        <?php if ($message !== ''): ?><div class="auth-status" data-tone="error"><?= auth_h($message) ?></div><?php endif; ?>
        <form method="post" class="auth-form">
          <input type="hidden" name="_csrf" value="<?= auth_h($csrf) ?>" />
          <label>
            Recovery code
            <input name="recovery_code" autocomplete="one-time-code" required />
          </label>
          <button type="submit" class="primary">Continue</button>
        </form>
        <a class="auth-link" href="../login.php">Back to login</a>
      </section>
    </main>
  </body>
</html>
