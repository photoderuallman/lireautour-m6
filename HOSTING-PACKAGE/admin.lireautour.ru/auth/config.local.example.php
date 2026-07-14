<?php
declare(strict_types=1);

// Optional: copy this file to auth/config.local.php to change the defaults.
return [
    'rp_name' => 'LIREAUTOUR Admin',
    'rp_id' => 'admin.lireautour.ru',
    'origin' => 'https://admin.lireautour.ru',
    'allowed_origins' => ['https://admin.lireautour.ru'],
    'setup_password' => 'lireautour',
    'session_idle_seconds' => 2592000,
    'session_absolute_seconds' => 2592000,
];
