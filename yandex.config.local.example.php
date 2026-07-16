<?php
declare(strict_types=1);

// Copy this file to yandex.config.local.php on the server only. Never upload
// this file to a public document root or commit the actual values.
return [
    'client_id' => 'your-yandex-client-id',
    'client_secret' => 'your-yandex-client-secret',
    // API-access apps use Yandex's fixed confirmation-code page.
    'redirect_uri' => 'https://oauth.yandex.ru/verification_code',
    // Run once: php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
    'encryption_key' => 'base64-encoded-32-byte-secret',
    // Hosting-account quota and account root shown in ISPmanager.
    'hosting_quota_bytes' => 13000 * 1024 * 1024,
    'hosting_usage_root' => '/var/www/account/data',
];
