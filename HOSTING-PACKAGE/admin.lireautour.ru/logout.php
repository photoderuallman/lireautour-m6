<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/bootstrap.php';

auth_logout();
header('Location: ' . auth_path('/login.php'), true, 302);
exit;
