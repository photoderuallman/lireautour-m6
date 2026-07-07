<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

auth_require_authenticated();
auth_require_method('POST');
auth_require_csrf_page();

$id = (int) ($_POST['id'] ?? 0);
if ($id > 0) {
    auth_revoke_credential($id);
}

header('Location: ./credentials.php', true, 302);
exit;
