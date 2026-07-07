<?php
declare(strict_types=1);

date_default_timezone_set('UTC');

function la_c_ids(): array
{
    return ['c1', 'c2', 'c3', 'c4', 'c5', 'c6'];
}

function la_root(): string
{
    return __DIR__;
}

function la_base_path(): string
{
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = str_replace('\\', '/', dirname($scriptName));

    if ($dir === '/' || $dir === '.' || $dir === '') {
        return '';
    }

    return rtrim($dir, '/');
}

function la_public_path(string $path): string
{
    return la_base_path() . '/' . ltrim($path, '/');
}

function la_data_dir(): string
{
    return la_root() . '/data';
}

function la_upload_dir(): string
{
    return la_root() . '/uploads';
}

function la_originals_dir(): string
{
    return la_upload_dir() . '/originals';
}

function la_derivatives_dir(): string
{
    return la_upload_dir() . '/derivatives';
}

function la_store_path(): string
{
    return la_data_dir() . '/store.json';
}

function la_now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DateTimeInterface::ATOM);
}

function la_add_days($date, int $days): string
{
    $source = is_string($date) ? new DateTimeImmutable($date) : $date;
    return $source->modify('+' . $days . ' days')->format(DateTimeInterface::ATOM);
}

function la_default_c_profiles(): array
{
    $profiles = [];
    foreach (la_c_ids() as $id) {
        $profiles[] = [
            'id' => $id,
            'label' => strtoupper($id),
            'published' => $id === 'c1',
            'description' => $id === 'c1' ? 'interior photography collection' : '',
            'featuredClientIds' => [],
            'shotIds' => [],
        ];
    }
    return $profiles;
}

function la_default_clients(): array
{
    return [
        ['id' => 'client-sberbank', 'name' => 'sberbank'],
        ['id' => 'client-svetholl', 'name' => 'svetholl'],
        ['id' => 'client-saint-spring', 'name' => 'saint spring'],
        ['id' => 'client-sminex', 'name' => 'sminex'],
        ['id' => 'client-spief', 'name' => 'SPIEF'],
        ['id' => 'client-atlanteans-house', 'name' => 'Atlanteans House'],
        ['id' => 'client-dolgorukovskaya-25', 'name' => 'Dolgorukovskaya 25'],
    ];
}

function la_ensure_storage(): void
{
    foreach ([la_data_dir(), la_upload_dir(), la_originals_dir(), la_derivatives_dir()] as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
    }

    if (!file_exists(la_store_path())) {
        la_write_store([
            'shots' => [],
            'cProfiles' => la_default_c_profiles(),
            'pitches' => [],
            'clients' => la_default_clients(),
        ]);
    }
}

function la_read_store(): array
{
    la_ensure_storage();
    $raw = file_get_contents(la_store_path());
    $data = json_decode($raw ?: '', true);

    if (!is_array($data)) {
        $data = [];
    }

    $data['shots'] = array_values($data['shots'] ?? []);
    $data['pitches'] = array_values($data['pitches'] ?? []);
    $data['cProfiles'] = array_values($data['cProfiles'] ?? []);
    $data['clients'] = array_values($data['clients'] ?? []);

    foreach (la_default_c_profiles() as $defaultProfile) {
        $exists = false;
        foreach ($data['cProfiles'] as &$profile) {
            if (($profile['id'] ?? '') === $defaultProfile['id']) {
                if (!array_key_exists('description', $profile)) {
                    $profile['description'] = (string) ($profile['vibe'] ?? $defaultProfile['description']);
                }
                if (!array_key_exists('featuredClientIds', $profile)) {
                    $profile['featuredClientIds'] = [];
                }
                unset($profile['vibe'], $profile['bottomText']);
                $exists = true;
                break;
            }
        }
        unset($profile);

        if (!$exists) {
            $data['cProfiles'][] = $defaultProfile;
        }
    }

    foreach ($data['pitches'] as &$pitch) {
        if (!array_key_exists('description', $pitch)) {
            $pitch['description'] = (string) ($pitch['contextNote'] ?? '');
        }
        if (!array_key_exists('featuredClientIds', $pitch)) {
            $pitch['featuredClientIds'] = [];
        }
        unset($pitch['contextNote'], $pitch['bottomText'], $pitch['internalTitle']);
    }
    unset($pitch);

    foreach ($data['shots'] as &$shot) {
        if (!array_key_exists('clientId', $shot)) {
            $shot['clientId'] = '';
        }
    }
    unset($shot);

    if (count($data['clients']) === 0) {
        $data['clients'] = la_default_clients();
    }

    usort($data['cProfiles'], static function (array $a, array $b): int {
        return strcmp((string) ($a['id'] ?? ''), (string) ($b['id'] ?? ''));
    });

    return $data;
}

function la_write_store(array $data): void
{
    if (!is_dir(la_data_dir())) {
        mkdir(la_data_dir(), 0775, true);
    }

    unset($data['passkeys']);

    file_put_contents(
        la_store_path(),
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );
}

function la_public_state(array $data): array
{
    return [
        'shots' => array_values($data['shots'] ?? []),
        'cProfiles' => array_values($data['cProfiles'] ?? []),
        'pitches' => array_values($data['pitches'] ?? []),
        'clients' => array_values($data['clients'] ?? []),
    ];
}

function la_json($payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function la_error(string $message, int $status = 400): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

function la_read_json_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    if (!is_array($data)) {
        la_error('Invalid JSON body.');
    }
    return $data;
}

function la_unique_strings($items): array
{
    $seen = [];
    $result = [];
    if (!is_array($items)) {
        return $result;
    }

    foreach ($items as $item) {
        if (!is_string($item) || isset($seen[$item])) {
            continue;
        }
        $seen[$item] = true;
        $result[] = $item;
    }

    return $result;
}

function la_uuid(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function la_slug(string $slug): string
{
    $slug = trim($slug);
    $slug = preg_replace('/[^a-zA-Z0-9-]+/', '-', $slug) ?: '';
    $slug = trim($slug, '-');
    return $slug;
}

function la_normalize_assignments(array $data): array
{
    $used = [];

    foreach ($data['cProfiles'] ?? [] as $profile) {
        foreach (($profile['shotIds'] ?? []) as $shotId) {
            $used[(string) $shotId] = true;
        }
    }

    foreach ($data['pitches'] ?? [] as $pitch) {
        foreach (($pitch['shotIds'] ?? []) as $shotId) {
            $used[(string) $shotId] = true;
        }
    }

    $now = la_now();
    foreach ($data['shots'] as &$shot) {
        $id = (string) ($shot['id'] ?? '');
        if (isset($used[$id])) {
            $shot['unusedSince'] = null;
        } elseif (empty($shot['unusedSince'])) {
            $shot['unusedSince'] = $now;
        }
    }
    unset($shot);

    return $data;
}

function la_update_pitch_reviews(array $data): array
{
    $now = time();
    foreach ($data['pitches'] as &$pitch) {
        $nextReviewAt = (string) ($pitch['nextReviewAt'] ?? '');
        $nextReviewTime = $nextReviewAt !== '' ? strtotime($nextReviewAt) : false;

        if (!($pitch['needsReview'] ?? false) && $nextReviewTime !== false && $nextReviewTime <= $now) {
            $pitch['needsReview'] = true;
        }
    }
    unset($pitch);

    return $data;
}

function la_make_pitch(string $parentC, string $slug): array
{
    $now = la_now();
    $data = la_read_store();
    $parentProfile = null;
    foreach ($data['cProfiles'] as $profile) {
        if (($profile['id'] ?? '') === $parentC) {
            $parentProfile = $profile;
            break;
        }
    }

    return [
        'id' => la_uuid(),
        'parentC' => $parentC,
        'slug' => $slug,
        'published' => true,
        'allowLireautourRootLink' => true,
        'allowCRootLink' => true,
        'description' => (string) ($parentProfile['description'] ?? ''),
        'featuredClientIds' => array_slice($parentProfile['featuredClientIds'] ?? [], 0, 5),
        'shotIds' => [],
        'launchedAt' => $now,
        'needsReview' => false,
        'nextReviewAt' => la_add_days($now, 7),
    ];
}

function la_client_map(array $clients): array
{
    $map = [];
    foreach ($clients as $client) {
        $id = (string) ($client['id'] ?? '');
        if ($id !== '') {
            $map[$id] = $client;
        }
    }
    return $map;
}

function la_clients_for_shots(array $shotIds, array $shotMap, array $clientMap): array
{
    $clients = [];
    $seen = [];
    foreach ($shotIds as $shotId) {
        $shot = $shotMap[(string) $shotId] ?? null;
        $clientId = is_array($shot) ? (string) ($shot['clientId'] ?? '') : '';
        if ($clientId !== '' && isset($clientMap[$clientId]) && !isset($seen[$clientId])) {
            $seen[$clientId] = true;
            $clients[] = $clientMap[$clientId];
        }
    }
    return $clients;
}

function la_filter_featured_clients(array $featuredClientIds, array $availableClients): array
{
    $available = [];
    foreach ($availableClients as $client) {
        $available[(string) ($client['id'] ?? '')] = $client;
    }

    $result = [];
    foreach (la_unique_strings($featuredClientIds) as $clientId) {
        if (isset($available[$clientId])) {
            $result[] = $available[$clientId];
        }
        if (count($result) >= 5) {
            break;
        }
    }

    return $result;
}

function la_clients_line(array $clients): string
{
    if (count($clients) === 0) {
        return '';
    }

    $names = array_map(static function (array $client): string {
        return la_lower((string) ($client['name'] ?? ''));
    }, $clients);

    return 'compiled from essentials for ' . implode(', ', $names) . ', etc.';
}

function la_lower(string $value): string
{
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($value, 'UTF-8');
    }
    return strtolower($value);
}

function la_starts_with(string $value, string $prefix): bool
{
    return substr($value, 0, strlen($prefix)) === $prefix;
}

function la_delete_public_file($url): void
{
    if (!is_string($url)) {
        return;
    }

    $path = parse_url($url, PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
        return;
    }

    $basePath = la_base_path();
    if ($basePath !== '' && la_starts_with($path, $basePath . '/uploads/')) {
        $path = substr($path, strlen($basePath));
    }

    if (!la_starts_with($path, '/uploads/')) {
        return;
    }

    $root = realpath(la_root());
    $realPath = realpath(la_root() . $path);

    if ($root && $realPath && la_starts_with($realPath, $root) && is_file($realPath)) {
        unlink($realPath);
    }
}

function la_delete_files_for_shot(array $shot): void
{
    la_delete_public_file($shot['imageUrl'] ?? null);
    la_delete_public_file($shot['thumbUrl'] ?? null);

    $stored = $shot['originalStoredName'] ?? null;
    if (is_string($stored) && $stored !== '') {
        $path = la_originals_dir() . '/' . basename($stored);
        if (is_file($path)) {
            unlink($path);
        }
    }
}

function la_apply_exif_orientation($image, string $source)
{
    if (!function_exists('exif_read_data')) {
        return $image;
    }

    $exif = @exif_read_data($source);
    $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

    if ($orientation === 3) {
        $rotated = imagerotate($image, 180, 0);
        return $rotated ?: $image;
    }
    if ($orientation === 6) {
        $rotated = imagerotate($image, -90, 0);
        return $rotated ?: $image;
    }
    if ($orientation === 8) {
        $rotated = imagerotate($image, 90, 0);
        return $rotated ?: $image;
    }

    return $image;
}

function la_create_jpeg_derivative(string $source, string $target, int $maxWidth, int $jpegQuality): array
{
    if (!extension_loaded('gd') || !function_exists('imagecreatefromjpeg')) {
        la_error('PHP GD extension is required for image processing.', 500);
    }

    $info = getimagesize($source);
    if (!$info || ($info['mime'] ?? '') !== 'image/jpeg') {
        la_error('Only JPEG uploads are supported.');
    }

    $image = imagecreatefromjpeg($source);
    if (!$image) {
        la_error('Uploaded JPEG cannot be processed.');
    }

    $oriented = la_apply_exif_orientation($image, $source);
    if ($oriented !== $image) {
        imagedestroy($image);
        $image = $oriented;
    }

    $width = imagesx($image);
    $height = imagesy($image);
    $scale = min(1, $maxWidth / max(1, $width));
    $targetWidth = max(1, (int) round($width * $scale));
    $targetHeight = max(1, (int) round($height * $scale));

    $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefill($canvas, 0, 0, $white);
    imagecopyresampled($canvas, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
    imagejpeg($canvas, $target, $jpegQuality);

    imagedestroy($image);
    imagedestroy($canvas);

    return ['width' => $targetWidth, 'height' => $targetHeight];
}

function la_shot_map(array $shots): array
{
    $map = [];
    foreach ($shots as $shot) {
        $id = (string) ($shot['id'] ?? '');
        if ($id !== '') {
            $map[$id] = $shot;
        }
    }
    return $map;
}

function la_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
