<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$deploymentConfig = __DIR__ . '/config.deploy.php';
if (is_file($deploymentConfig)) {
    require_once $deploymentConfig;
}
require __DIR__ . '/lib.php';

try {
    [$data, $deleted] = la_cleanup_unused_shots(la_read_store());
    la_write_store($data);
    fwrite(STDOUT, 'LIREAUTOUR cleanup: ' . count($deleted) . " unused photos removed\n");
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, 'LIREAUTOUR cleanup failed: ' . $error->getMessage() . "\n");
    exit(1);
}
