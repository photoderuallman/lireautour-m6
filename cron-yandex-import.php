<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/yandex.php';

try {
    $storage = yd_refresh_storage_usage();
    if (!is_array($storage)) {
        throw new RuntimeException('Could not measure the ISPmanager account storage usage.');
    }
    echo 'Storage usage refreshed: ' . (int) $storage['usedBytes'] . " bytes.\n";
    $result = yd_process_import_queue(1);
    if (($result['processed'] ?? 0) > 0) {
        echo 'Processed ' . $result['processed'] . " photo import(s).\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Photo import failed: ' . $error->getMessage() . "\n");
    exit(1);
}
