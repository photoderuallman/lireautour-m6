<?php
declare(strict_types=1);

// Copy this file to auth/config.local.php on the server and fill real values.
// Do not commit config.local.php. Do not put the raw setup password here.
return [
    'rp_name' => 'LIREAUTOUR Admin',
    'rp_id' => 'admin.lireautour.ru',
    'origin' => 'https://admin.lireautour.ru',
    'allowed_origins' => ['https://admin.lireautour.ru'],
    'registration_enabled' => true,
    'registration_deadline' => '2026-07-10T21:00:00+03:00',
    'registration_permanently_locked' => false,
    'setup_password_hash' => 'PASTE_PASSWORD_HASH_HERE',
    'session_idle_seconds' => 2592000,
    'session_absolute_seconds' => 2592000,
];
