<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';
auth_require_authenticated();
require_once dirname(__DIR__, 2) . '/lib.php';
require_once dirname(__DIR__, 2) . '/yandex.php';

try {
    $error = trim((string) ($_GET['error'] ?? ''));
    if ($error !== '') {
        throw new RuntimeException('Yandex Disk access was not granted.');
    }
    yd_exchange_authorization_code((string) ($_GET['code'] ?? ''), (string) ($_GET['state'] ?? ''));
    header('Location: ../../main.php#frames', true, 302);
    exit;
} catch (Throwable $error) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><title>Yandex Disk</title><body style="margin:0;background:#080808;color:#f4f4f0;font:16px Arial,sans-serif;display:grid;place-items:center;min-height:100vh"><main style="max-width:480px;padding:24px"><h1 style="margin-top:0">Could not connect Disk</h1><p>' . htmlspecialchars($error->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p><p><a style="color:inherit" href="../../main.php#frames">Back to Photos</a></p></main></body>';
}
