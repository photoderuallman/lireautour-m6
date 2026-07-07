<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    auth_require_authenticated();
    header('Content-Type: text/plain; charset=utf-8');
}

auth_migrate();
auth_owner_user();

echo "Passkey database is ready.\n";
echo "Path: " . auth_config()['database_path'] . "\n";
echo "Active credentials: " . auth_public_credential_count() . "\n";

if ($isCli && in_array('--recovery-codes', $argv ?? [], true)) {
    $user = auth_owner_user();
    $codes = auth_generate_recovery_codes((string) $user['id'], 10);
    echo "\nRecovery codes. Store these now; they are not shown again.\n";
    foreach ($codes as $code) {
        echo $code . "\n";
    }
}
