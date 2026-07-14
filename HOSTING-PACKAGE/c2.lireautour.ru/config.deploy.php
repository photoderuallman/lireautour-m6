<?php
declare(strict_types=1);

// All seven document roots are expected to be sibling folders.
// If your hosting uses another layout, change only this path.
$storageRoot = dirname(__DIR__) . '/admin.lireautour.ru';
if (!is_dir($storageRoot)) {
    throw new RuntimeException('LIREAUTOUR storage root not found. Edit config.deploy.php.');
}

define('LIREAUTOUR_STORAGE_ROOT', $storageRoot);
define('LIREAUTOUR_PREVIEW_BASE_URL', 'https://lireautour.ru');
define('LIREAUTOUR_MEDIA_BASE_URL', 'https://admin.lireautour.ru');
