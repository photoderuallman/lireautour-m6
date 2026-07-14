<?php
declare(strict_types=1);

// Keep this legacy form safe even on Nginx hosts that ignore .htaccess.
$_GET['action'] = 'revoke-passkey';
$_GET['legacy'] = '1';
require dirname(__DIR__) . '/api.php';
