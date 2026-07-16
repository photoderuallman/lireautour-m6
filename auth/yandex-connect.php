<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
auth_require_authenticated();
require_once dirname(__DIR__) . '/lib.php';
require_once dirname(__DIR__) . '/yandex.php';

try {
    $url = yd_connect_url();
    session_write_close();
    header('Location: ' . $url, true, 302);
    exit;
} catch (Throwable $error) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Yandex Disk could not start: ' . $error->getMessage();
}
