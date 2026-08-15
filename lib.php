<?php
declare(strict_types=1);

date_default_timezone_set('UTC');

final class LaStoreConflictException extends RuntimeException
{
}

function la_c_ids(): array
{
    return ['c1', 'c2', 'c3', 'c4', 'c5'];
}

function la_default_c_topics(): array
{
    return [
        'c1' => 'INTERIOR',
        'c2' => 'ARCHITECTURE',
        'c3' => 'OUTDOOR',
        'c4' => 'FOOD',
        'c5' => 'PORTRAIT',
    ];
}

function la_default_c_descriptions(): array
{
    return [
        'c1' => 'Interiors shaped by space, material, light and exact perspective.',
        'c2' => 'Architecture read through form, scale, context and the life around it.',
        'c3' => 'Landscape, public space and structures in conversation with weather and place.',
        'c4' => 'Food, hospitality and the atmosphere around a table.',
        'c5' => 'Portraits of people at work, in place and without unnecessary performance.',
    ];
}

function la_root(): string
{
    $configured = defined('LIREAUTOUR_STORAGE_ROOT')
        ? (string) constant('LIREAUTOUR_STORAGE_ROOT')
        : (string) (getenv('LIREAUTOUR_STORAGE_ROOT') ?: '');
    if (trim($configured) !== '') {
        return rtrim(str_replace('\\', '/', $configured), '/');
    }
    return __DIR__;
}

function la_base_path(): string
{
    if (PHP_SAPI === 'cli') {
        return '';
    }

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

function la_public_url(string $path): string
{
    $publicPath = la_public_path($path);
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '' || !preg_match('/^[a-z0-9.-]+(?::\d+)?$/', $host)) {
        return $publicPath;
    }
    $forwarded = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') || $forwarded === 'https';
    return ($isHttps ? 'https://' : 'http://') . $host . $publicPath;
}

function la_media_url($value): string
{
    $url = trim((string) $value);
    if ($url === '' || preg_match('#^(?:https?:|data:)#i', $url)) {
        return $url;
    }

    $base = defined('LIREAUTOUR_MEDIA_BASE_URL')
        ? (string) constant('LIREAUTOUR_MEDIA_BASE_URL')
        : (string) (getenv('LIREAUTOUR_MEDIA_BASE_URL') ?: '');
    if (trim($base) === '') {
        return $url;
    }

    $path = '/' . ltrim($url, '/');
    if (!str_starts_with($path, '/uploads/')) {
        return $url;
    }

    return rtrim($base, '/') . $path;
}

function la_preview_public_url(string $token): string
{
    $base = defined('LIREAUTOUR_PREVIEW_BASE_URL')
        ? (string) constant('LIREAUTOUR_PREVIEW_BASE_URL')
        : (string) (getenv('LIREAUTOUR_PREVIEW_BASE_URL') ?: '');
    $path = '/preview.php?token=' . rawurlencode($token);
    if (trim($base) !== '') {
        return rtrim($base, '/') . $path;
    }
    return la_public_url($path);
}

function la_preview_publish_root(): string
{
    $configured = defined('LIREAUTOUR_PREVIEW_ROOT')
        ? (string) constant('LIREAUTOUR_PREVIEW_ROOT')
        : (string) (getenv('LIREAUTOUR_PREVIEW_ROOT') ?: '');
    return rtrim(str_replace('\\', '/', trim($configured)), '/');
}

function la_write_preview_route_file(string $routeDir, string $filename, string $source): void
{
    $routeFile = $routeDir . '/' . $filename;
    if (is_file($routeFile)) {
        $existing = file_get_contents($routeFile);
        if (is_string($existing) && hash_equals($source, $existing)) {
            return;
        }
        if (!is_string($existing) || !str_contains($existing, 'Managed automatically by LIREAUTOUR Admin.')) {
            throw new RuntimeException('The public Preview folder contains an unmanaged ' . $filename . ' file.');
        }
    }

    $temporary = tempnam($routeDir, '.preview-route-');
    if (!is_string($temporary)) {
        throw new RuntimeException('Could not prepare the public Preview route.');
    }
    try {
        if (file_put_contents($temporary, $source, LOCK_EX) === false) {
            throw new RuntimeException('Could not write the public Preview route.');
        }
        @chmod($temporary, 0644);
        if (!rename($temporary, $routeFile)) {
            throw new RuntimeException('Could not publish the public Preview route.');
        }
    } finally {
        if (is_file($temporary)) {
            @unlink($temporary);
        }
    }
}

function la_ensure_preview_route(string $token): void
{
    $root = la_preview_publish_root();
    if ($root === '') {
        return;
    }
    if (!preg_match('/^[\p{L}\p{N}_-]{1,120}$/u', $token)) {
        throw new RuntimeException('Preview URL contains unsupported characters.');
    }
    if (!is_dir($root)) {
        throw new RuntimeException('Public Preview root is not available.');
    }

    $routeDir = $root . '/' . $token;
    if (file_exists($routeDir) && !is_dir($routeDir)) {
        throw new RuntimeException('The public Preview URL conflicts with an existing file.');
    }
    if (!is_dir($routeDir) && !mkdir($routeDir, 0775, true) && !is_dir($routeDir)) {
        throw new RuntimeException('Could not create the public Preview folder.');
    }

    $routeSource = "<?php\n"
        . "declare(strict_types=1);\n\n"
        . "// Managed automatically by LIREAUTOUR Admin.\n"
        . '$_GET[\'token\'] = ' . var_export($token, true) . ";\n"
        . "require dirname(__DIR__) . '/preview.php';\n";
    la_write_preview_route_file($routeDir, 'index.php', $routeSource);

    $target = '/' . rawurlencode($token) . '/index.php';
    $escapedTarget = htmlspecialchars($target, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $htmlSource = "<!doctype html>\n"
        . "<!-- Managed automatically by LIREAUTOUR Admin. -->\n"
        . "<html lang=\"en\"><head><meta charset=\"utf-8\">\n"
        . "<meta name=\"robots\" content=\"noindex,nofollow,noarchive\">\n"
        . '<meta http-equiv="refresh" content="0;url=' . $escapedTarget . "\">\n"
        . "<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">\n"
        . "<title>LIREAUTOUR Preview</title></head><body>\n"
        . '<a href="' . $escapedTarget . "\">Open Preview</a>\n"
        . "</body></html>\n";
    la_write_preview_route_file($routeDir, 'index.html', $htmlSource);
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

function la_preview_derivatives_dir(): string
{
    return la_derivatives_dir() . '/previews';
}

function la_import_temp_dir(): string
{
    return la_data_dir() . '/imports';
}

function la_store_path(): string
{
    return la_data_dir() . '/store.json';
}

function la_store_lock_path(): string
{
    return la_data_dir() . '/.store.lock';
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

function la_add_hours($date, int $hours): string
{
    try {
        $value = new DateTimeImmutable((string) $date);
    } catch (Throwable $error) {
        $value = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
    return $value->modify(($hours >= 0 ? '+' : '') . $hours . ' hours')->format(DateTimeInterface::ATOM);
}

function la_add_seconds($date, int $seconds): string
{
    try {
        $value = new DateTimeImmutable((string) $date);
    } catch (Throwable $error) {
        $value = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
    return $value->modify(($seconds >= 0 ? '+' : '') . $seconds . ' seconds')->format(DateTimeInterface::ATOM);
}

function la_default_c_profiles(): array
{
    $profiles = [];
    $topics = la_default_c_topics();
    $descriptions = la_default_c_descriptions();
    foreach (la_c_ids() as $id) {
        $profiles[] = [
            'id' => $id,
            'label' => strtoupper($id),
            'topic' => $topics[$id] ?? '',
            'published' => $id === 'c1',
            'description' => $descriptions[$id] ?? '',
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
    foreach ([la_data_dir(), la_upload_dir(), la_originals_dir(), la_derivatives_dir(), la_preview_derivatives_dir(), la_import_temp_dir()] as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
    }

    if (!file_exists(la_store_path())) {
        try {
            la_write_store([
                'shots' => [],
                'cProfiles' => la_default_c_profiles(),
                'pitches' => [],
                'previews' => [],
                'clients' => la_default_clients(),
                'yandexImports' => [],
            ]);
        } catch (LaStoreConflictException $error) {
            // Another first request initialized the same store while this one
            // waited for the creation lock.
            if (!is_file(la_store_path())) {
                throw $error;
            }
        }
    }
}

function la_read_store(): array
{
    la_ensure_storage();
    $raw = file_get_contents(la_store_path());
    if (!is_string($raw)) {
        throw new RuntimeException('Could not read the content store.');
    }
    $data = json_decode($raw ?: '', true);

    if (!is_array($data)) {
        $data = [];
    }

    $data['shots'] = array_values($data['shots'] ?? []);
    $data['pitches'] = array_values($data['pitches'] ?? []);
    $data['previews'] = array_values($data['previews'] ?? []);
    $data['cProfiles'] = array_values($data['cProfiles'] ?? []);
    $data['clients'] = array_values($data['clients'] ?? []);
    $data['yandexImports'] = array_values($data['yandexImports'] ?? []);

    foreach (la_default_c_profiles() as $defaultProfile) {
        $exists = false;
        foreach ($data['cProfiles'] as &$profile) {
            if (($profile['id'] ?? '') === $defaultProfile['id']) {
                $storedTopic = strtoupper(trim((string) ($profile['topic'] ?? '')));
                $profile['topic'] = (string) ($defaultProfile['topic'] ?? '');
                if (($defaultProfile['id'] ?? '') === 'c5' && $storedTopic !== 'PORTRAIT') {
                    // One-way migration from the former ART/OBJECTS channel.
                    // Once saved, the stored topic is PORTRAIT and future custom
                    // portrait copy remains untouched.
                    $profile['description'] = (string) ($defaultProfile['description'] ?? '');
                } elseif (!array_key_exists('description', $profile) || trim((string) $profile['description']) === '') {
                    $profile['description'] = (string) ($profile['vibe'] ?? $defaultProfile['description']);
                }
                unset($profile['vibe'], $profile['bottomText'], $profile['featuredClientIds']);
                $exists = true;
                break;
            }
        }
        unset($profile);

        if (!$exists) {
            $data['cProfiles'][] = $defaultProfile;
        }
    }

    $profileMap = [];
    foreach ($data['cProfiles'] as $profile) {
        $profileMap[(string) ($profile['id'] ?? '')] = $profile;
    }

    foreach ($data['pitches'] as &$pitch) {
        $parent = $profileMap[(string) ($pitch['parentC'] ?? '')] ?? [];
        $pitch['topic'] = (string) ($parent['topic'] ?? '');
        if (!array_key_exists('description', $pitch)) {
            $pitch['description'] = (string) ($pitch['contextNote'] ?? '');
        }
        unset($pitch['contextNote'], $pitch['bottomText'], $pitch['internalTitle'], $pitch['featuredClientIds']);
    }
    unset($pitch);

    $usedPreviewNames = [];
    foreach ($data['previews'] as &$preview) {
        $preview = la_normalize_preview($preview);
        $baseName = la_preview_name((string) ($preview['clientName'] ?? ''));
        $previewName = $baseName;
        $suffix = 2;
        while (isset($usedPreviewNames[mb_strtolower($previewName, 'UTF-8')])) {
            $previewName = $baseName . '_' . $suffix;
            $suffix++;
        }
        $preview['token'] = $previewName;
        $usedPreviewNames[mb_strtolower($previewName, 'UTF-8')] = true;
    }
    unset($preview);

    $clientMap = la_client_map($data['clients']);
    foreach ($data['shots'] as &$shot) {
        foreach (['imageUrl', 'mobileUrl', 'thumbUrl'] as $mediaKey) {
            $mediaUrl = (string) ($shot[$mediaKey] ?? '');
            $uploadOffset = strpos($mediaUrl, '/uploads/');
            if ($uploadOffset !== false) {
                $shot[$mediaKey] = substr($mediaUrl, $uploadOffset);
            }
        }

        if (!array_key_exists('clientId', $shot)) {
            $shot['clientId'] = '';
        }
        if (!array_key_exists('clientName', $shot)) {
            $shot['clientName'] = '';
        }

        $clientId = (string) ($shot['clientId'] ?? '');
        if ($clientId !== '' && isset($clientMap[$clientId])) {
            $shot['clientName'] = (string) ($clientMap[$clientId]['name'] ?? '');
        }
    }
    unset($shot);

    usort($data['cProfiles'], static function (array $a, array $b): int {
        return strcmp((string) ($a['id'] ?? ''), (string) ($b['id'] ?? ''));
    });

    // Internal optimistic-concurrency token. Public state builders only expose
    // named fields, and la_write_store removes this key before serialization.
    $data['_storeRevision'] = hash('sha256', $raw);
    return $data;
}

function la_write_store(array $data): void
{
    if (!is_dir(la_data_dir())) {
        mkdir(la_data_dir(), 0775, true);
    }

    $expectedRevision = is_string($data['_storeRevision'] ?? null)
        ? (string) $data['_storeRevision']
        : null;
    unset($data['passkeys'], $data['_storeRevision']);
    $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($encoded)) {
        throw new RuntimeException('Could not encode the content store.');
    }

    $lock = fopen(la_store_lock_path(), 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) {
            fclose($lock);
        }
        throw new RuntimeException('Could not lock the content store.');
    }
    @chmod(la_store_lock_path(), 0640);

    $temporary = '';
    try {
        $storeExists = is_file(la_store_path());
        if ($expectedRevision === null && $storeExists) {
            throw new LaStoreConflictException('The content store changed. Retry the action.');
        }
        if ($expectedRevision !== null) {
            $currentRaw = file_get_contents(la_store_path());
            if (!is_string($currentRaw) || !hash_equals($expectedRevision, hash('sha256', $currentRaw))) {
                throw new LaStoreConflictException('The content store changed. Retry the action.');
            }
        }

        $temporary = la_data_dir() . '/.store-' . bin2hex(random_bytes(6)) . '.tmp';
        if (file_put_contents($temporary, $encoded, LOCK_EX) === false) {
            throw new RuntimeException('Could not write the content store.');
        }
        @chmod($temporary, 0640);
        if (!rename($temporary, la_store_path())) {
            throw new RuntimeException('Could not replace the content store.');
        }
        $temporary = '';
    } finally {
        if ($temporary !== '' && is_file($temporary)) {
            @unlink($temporary);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function la_public_state(array $data): array
{
    $visibleC = array_flip(la_c_ids());
    $previews = array_map('la_public_preview', array_values($data['previews'] ?? []));
    return [
        'shots' => array_values($data['shots'] ?? []),
        'cProfiles' => array_values(array_filter($data['cProfiles'] ?? [], static function (array $profile) use ($visibleC): bool {
            return isset($visibleC[(string) ($profile['id'] ?? '')]);
        })),
        'pitches' => array_values(array_filter($data['pitches'] ?? [], static function (array $pitch) use ($visibleC): bool {
            return isset($visibleC[(string) ($pitch['parentC'] ?? '')]);
        })),
        'previews' => $previews,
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

function la_preview_name(string $value): string
{
    $value = preg_replace('/\s+/u', '_', trim($value)) ?: '';
    $value = preg_replace('/[^\p{L}\p{N}_-]+/u', '', $value) ?: '';
    $value = preg_replace('/_+/u', '_', $value) ?: '';
    $value = trim($value, '_-');
    if ($value === '') {
        $value = 'Preview';
    }
    return mb_substr($value, 0, 100, 'UTF-8');
}

function la_unique_preview_name(string $clientName, array $previews, string $ignoreId = ''): string
{
    $baseName = la_preview_name($clientName);
    $used = [];
    foreach ($previews as $preview) {
        if ($ignoreId !== '' && (string) ($preview['id'] ?? '') === $ignoreId) {
            continue;
        }
        $name = la_preview_name((string) ($preview['clientName'] ?? ''));
        $used[mb_strtolower($name, 'UTF-8')] = true;
        $stored = trim((string) ($preview['token'] ?? ''));
        if ($stored !== '') {
            $used[mb_strtolower($stored, 'UTF-8')] = true;
        }
    }

    $candidate = $baseName;
    $suffix = 2;
    while (isset($used[mb_strtolower($candidate, 'UTF-8')])) {
        $candidate = $baseName . '_' . $suffix;
        $suffix++;
    }
    return $candidate;
}

function la_preview_token(): string
{
    return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
}

function la_normalize_preview_comments($comments): array
{
    if (!is_array($comments)) {
        return [];
    }

    $normalized = [];
    $seen = [];
    foreach ($comments as $comment) {
        if (!is_array($comment)) {
            continue;
        }
        $shotId = trim((string) ($comment['shotId'] ?? ''));
        $text = preg_replace('/\s+/u', ' ', trim((string) ($comment['text'] ?? '')));
        $text = is_string($text) ? $text : trim((string) ($comment['text'] ?? ''));
        if ($shotId === '' || $text === '') {
            continue;
        }
        if (function_exists('mb_substr')) {
            $text = mb_substr($text, 0, 1500, 'UTF-8');
        } else {
            $text = substr($text, 0, 1500);
        }
        $now = la_now();
        $createdAt = trim((string) ($comment['createdAt'] ?? '')) ?: $now;
        $normalizedComment = [
            'shotId' => $shotId,
            'text' => $text,
            'createdAt' => $createdAt,
            'updatedAt' => trim((string) ($comment['updatedAt'] ?? '')) ?: $createdAt,
        ];
        if (isset($seen[$shotId])) {
            $normalized[$seen[$shotId]] = $normalizedComment;
            continue;
        }
        $seen[$shotId] = count($normalized);
        $normalized[] = $normalizedComment;
    }
    return $normalized;
}

function la_normalize_preview(array $preview): array
{
    $now = la_now();
    $createdAt = trim((string) ($preview['createdAt'] ?? '')) ?: $now;
    $status = (string) ($preview['syncStatus'] ?? 'pending');
    if (!in_array($status, ['pending', 'syncing', 'ready', 'stale', 'error'], true)) {
        $status = 'pending';
    }

    $preview['id'] = trim((string) ($preview['id'] ?? '')) ?: la_uuid();
    $clientName = preg_replace('/\s+/u', ' ', trim((string) ($preview['clientName'] ?? '')));
    $preview['clientName'] = is_string($clientName) ? $clientName : trim((string) ($preview['clientName'] ?? ''));
    $preview['token'] = trim((string) ($preview['token'] ?? '')) ?: la_preview_name($preview['clientName']);
    $preview['sourceYandexUrl'] = trim((string) ($preview['sourceYandexUrl'] ?? ($preview['folderUrl'] ?? '')));
    $preview['shotIds'] = la_unique_strings($preview['shotIds'] ?? []);
    $preview['createdAt'] = $createdAt;
    $preview['updatedAt'] = trim((string) ($preview['updatedAt'] ?? '')) ?: $createdAt;
    $readyAt = trim((string) ($preview['readyAt'] ?? ''));
    $legacyReadyPreview = $readyAt === '' && $status === 'ready';
    if ($legacyReadyPreview) {
        $readyAt = trim((string) ($preview['lastSyncedAt'] ?? '')) ?: $createdAt;
    }
    $preview['readyAt'] = $readyAt !== '' ? $readyAt : null;
    $expiresAt = trim((string) ($preview['expiresAt'] ?? ''));
    if ($readyAt !== '' && ($expiresAt === '' || $legacyReadyPreview)) {
        $expiresAt = la_add_hours($readyAt, 24);
    }
    $preview['expiresAt'] = $expiresAt !== '' ? $expiresAt : null;
    $preview['published'] = array_key_exists('published', $preview) ? (bool) $preview['published'] : true;
    $pausedAt = trim((string) ($preview['expirationPausedAt'] ?? ''));
    if ($pausedAt === '' && !$preview['published'] && $readyAt !== '' && empty($preview['revoked'])) {
        $pausedAt = (string) $preview['updatedAt'];
    }
    $preview['expirationPausedAt'] = $pausedAt !== '' ? $pausedAt : null;
    $preview['showWatermark'] = array_key_exists('showWatermark', $preview) ? (bool) $preview['showWatermark'] : true;
    $preview['revoked'] = (bool) ($preview['revoked'] ?? false);
    $preview['revokedAt'] = !empty($preview['revokedAt']) ? (string) $preview['revokedAt'] : null;
    $preview['allowDownload'] = false;
    $preview['syncStatus'] = $status;
    $preview['syncError'] = trim((string) ($preview['syncError'] ?? ''));
    $preview['lastSyncedAt'] = !empty($preview['lastSyncedAt']) ? (string) $preview['lastSyncedAt'] : null;
    $preview['lastVisitedAt'] = !empty($preview['lastVisitedAt']) ? (string) $preview['lastVisitedAt'] : null;
    $preview['sourceItems'] = array_values(is_array($preview['sourceItems'] ?? null) ? $preview['sourceItems'] : []);
    $preview['comments'] = la_normalize_preview_comments($preview['comments'] ?? []);
    unset($preview['folderUrl'], $preview['watermarkLabel']);

    return $preview;
}

function la_public_preview(array $preview): array
{
    $preview = la_normalize_preview($preview);
    return [
        'id' => $preview['id'],
        'clientName' => $preview['clientName'],
        'token' => $preview['token'],
        'publicUrl' => la_preview_public_url((string) $preview['token']),
        'sourceConfigured' => $preview['sourceYandexUrl'] !== '',
        'shotIds' => $preview['shotIds'],
        'createdAt' => $preview['createdAt'],
        'updatedAt' => $preview['updatedAt'],
        'readyAt' => $preview['readyAt'],
        'expiresAt' => $preview['expiresAt'],
        'expirationPausedAt' => $preview['expirationPausedAt'],
        'published' => $preview['published'],
        'showWatermark' => $preview['showWatermark'],
        'revoked' => $preview['revoked'],
        'revokedAt' => $preview['revokedAt'],
        'allowDownload' => false,
        'syncStatus' => $preview['syncStatus'],
        'syncError' => $preview['syncError'],
        'lastSyncedAt' => $preview['lastSyncedAt'],
        'lastVisitedAt' => $preview['lastVisitedAt'],
        'comments' => $preview['comments'],
    ];
}

function la_preview_index(array $data, string $id): ?int
{
    foreach ($data['previews'] ?? [] as $index => $preview) {
        if (($preview['id'] ?? '') === $id) {
            return $index;
        }
    }
    return null;
}

function la_record_preview_visit(string $previewId, ?string $visitedAt = null): void
{
    $lastConflict = null;
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $data = la_read_store();
        $index = la_preview_index($data, $previewId);
        if ($index === null) {
            return;
        }
        $preview = la_normalize_preview($data['previews'][$index]);
        $preview['lastVisitedAt'] = $visitedAt ?: la_now();
        $data['previews'][$index] = $preview;
        try {
            la_write_store($data);
            return;
        } catch (LaStoreConflictException $error) {
            $lastConflict = $error;
        }
    }
    if ($lastConflict) {
        throw $lastConflict;
    }
}

function la_preview_by_token(array $data, string $token): ?array
{
    foreach ($data['previews'] ?? [] as $preview) {
        $candidate = (string) ($preview['token'] ?? '');
        if ($candidate !== '' && hash_equals($candidate, $token)) {
            return la_normalize_preview($preview);
        }
    }
    return null;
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

    foreach ($data['previews'] ?? [] as $preview) {
        foreach (($preview['shotIds'] ?? []) as $shotId) {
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

function la_cleanup_unused_shots(array $data, ?int $now = null): array
{
    $data = la_normalize_assignments($data);
    $threshold = ($now ?? time()) - 14 * 24 * 60 * 60;
    $keep = [];
    $deleted = [];
    $deletedShots = [];

    foreach ($data['shots'] as $shot) {
        $unusedSince = $shot['unusedSince'] ?? null;
        $unusedTimestamp = is_string($unusedSince) ? strtotime($unusedSince) : false;
        if ($unusedTimestamp !== false && $unusedTimestamp < $threshold) {
            $deleted[] = (string) ($shot['id'] ?? '');
            $deletedShots[] = $shot;
        } else {
            $keep[] = $shot;
        }
    }

    $data['shots'] = $keep;
    return [$data, $deleted, $deletedShots];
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

function la_make_pitch(string $parentC, string $slug, ?array $sourceData = null): array
{
    $now = la_now();
    $data = $sourceData ?? la_read_store();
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
        'topic' => (string) ($parentProfile['topic'] ?? ''),
        'published' => true,
        'allowLireautourRootLink' => (bool) ($parentProfile['allowLireautourRootLink'] ?? true),
        'allowCRootLink' => (bool) ($parentProfile['allowCRootLink'] ?? true),
        'description' => (string) ($parentProfile['description'] ?? ''),
        'shotIds' => la_unique_strings($parentProfile['shotIds'] ?? []),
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

function la_client_name_for_shot(array $shot, array $clientMap): string
{
    $clientId = (string) ($shot['clientId'] ?? '');
    if ($clientId !== '' && isset($clientMap[$clientId])) {
        return trim((string) ($clientMap[$clientId]['name'] ?? ''));
    }

    return trim((string) ($shot['clientName'] ?? ''));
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
    $path = la_local_upload_path($url);
    if ($path !== null) {
        unlink($path);
    }
}

function la_delete_files_for_shot(array $shot): void
{
    la_delete_public_file($shot['imageUrl'] ?? null);
    la_delete_public_file($shot['mobileUrl'] ?? null);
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

    if ($orientation === 2 && function_exists('imageflip')) {
        imageflip($image, IMG_FLIP_HORIZONTAL);
    } elseif ($orientation === 3) {
        $rotated = imagerotate($image, 180, 0);
        return $rotated ?: $image;
    } elseif ($orientation === 4 && function_exists('imageflip')) {
        imageflip($image, IMG_FLIP_VERTICAL);
    } elseif ($orientation === 5) {
        if (function_exists('imageflip')) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $rotated = imagerotate($image, -90, 0);
        return $rotated ?: $image;
    } elseif ($orientation === 6) {
        $rotated = imagerotate($image, -90, 0);
        return $rotated ?: $image;
    } elseif ($orientation === 7) {
        if (function_exists('imageflip')) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $rotated = imagerotate($image, 90, 0);
        return $rotated ?: $image;
    } elseif ($orientation === 8) {
        $rotated = imagerotate($image, 90, 0);
        return $rotated ?: $image;
    }

    return $image;
}

function la_normalize_photo_mime(string $mime): string
{
    $mime = strtolower(trim($mime));
    return match ($mime) {
        'image/jpg', 'image/pjpeg' => 'image/jpeg',
        'image/x-png' => 'image/png',
        'image/x-tiff', 'application/tiff' => 'image/tiff',
        default => $mime,
    };
}

function la_supported_photo_mimes(): array
{
    return ['image/jpeg', 'image/png', 'image/tiff'];
}

/**
 * Inspect source bytes instead of trusting a browser MIME or filename.
 */
function la_photo_source_info(string $source): array
{
    $info = @getimagesize($source);
    if (!is_array($info)) {
        throw new RuntimeException('The selected file is not a readable image.');
    }

    $mime = la_normalize_photo_mime((string) ($info['mime'] ?? ''));
    if (!in_array($mime, la_supported_photo_mimes(), true)) {
        throw new RuntimeException('Only JPEG, PNG, and TIFF images are supported.');
    }

    $width = (int) ($info[0] ?? 0);
    $height = (int) ($info[1] ?? 0);
    if ($width < 1 || $height < 1 || $height > intdiv(100_000_000, max(1, $width))) {
        throw new RuntimeException('The selected image has unsupported dimensions.');
    }

    return [
        'mime' => $mime,
        'width' => $width,
        'height' => $height,
    ];
}

function la_imagemagick_binary(): ?string
{
    static $binary = false;
    if ($binary !== false) {
        return $binary !== '' ? $binary : null;
    }
    $binary = '';
    if (!function_exists('exec')) {
        return null;
    }
    foreach (['/usr/bin/convert', '/usr/local/bin/convert', '/opt/homebrew/bin/convert'] as $candidate) {
        if (is_file($candidate) && is_executable($candidate)) {
            $binary = $candidate;
            break;
        }
    }
    return $binary !== '' ? $binary : null;
}

function la_assert_photo_decoder_available(string $mime): void
{
    $mime = la_normalize_photo_mime($mime);
    if (la_imagemagick_binary() !== null) {
        return;
    }
    if ($mime === 'image/jpeg' && extension_loaded('gd') && function_exists('imagecreatefromjpeg')) {
        return;
    }
    if ($mime === 'image/png' && extension_loaded('gd') && function_exists('imagecreatefrompng')) {
        return;
    }
    if ($mime === 'image/tiff') {
        throw new RuntimeException('TIFF processing requires ImageMagick on the server.');
    }
    throw new RuntimeException('The server cannot process this image format.');
}

function la_derivative_result(string $target, int $maxBytes): ?array
{
    clearstatcache(true, $target);
    $bytes = is_file($target) ? (int) filesize($target) : 0;
    $info = $bytes > 0 ? @getimagesize($target) : false;
    if (!is_array($info) || la_normalize_photo_mime((string) ($info['mime'] ?? '')) !== 'image/jpeg') {
        return null;
    }
    return [
        'width' => (int) ($info[0] ?? 0),
        'height' => (int) ($info[1] ?? 0),
        'bytes' => $bytes,
        'withinLimit' => $bytes <= $maxBytes,
    ];
}

function la_create_bounded_jpeg_with_imagemagick(
    string $binary,
    string $source,
    string $target,
    int $maxWidth,
    int $maxBytes,
    array $qualitySteps
): array {
    $sourceInfo = la_photo_source_info($source);
    $width = min((int) $sourceInfo['width'], max(1, $maxWidth));
    $lastError = '';
    $lastResult = null;
    @putenv('MAGICK_TMPDIR=' . la_import_temp_dir());

    for ($pass = 0; $pass < 6; $pass++) {
        foreach ($qualitySteps as $quality) {
            $temporary = $target . '.candidate-' . bin2hex(random_bytes(4));
            $command = implode(' ', [
                escapeshellarg($binary),
                '-limit memory 256MiB',
                '-limit map 768MiB',
                '-limit disk 2GiB',
                '-limit time 240',
                escapeshellarg($source . '[0]'),
                '-auto-orient',
                '-intent perceptual',
                '-black-point-compensation',
                '-colorspace sRGB',
                '-background white',
                '-alpha remove',
                '-alpha off',
                '-strip',
                '-resize ' . escapeshellarg($width . 'x>'),
                '-sampling-factor 4:2:0',
                '-interlace Plane',
                '-quality ' . (int) $quality,
                escapeshellarg('jpg:' . $temporary),
            ]);
            $output = [];
            $exitCode = 1;
            @exec($command . ' 2>&1', $output, $exitCode);
            $candidate = $exitCode === 0 ? la_derivative_result($temporary, $maxBytes) : null;
            if ($candidate !== null) {
                $candidate['quality'] = (int) $quality;
                $lastResult = $candidate;
            } elseif ($output) {
                $lastError = trim(implode(' ', $output));
            }

            if ($candidate !== null && $candidate['withinLimit']) {
                if (!@rename($temporary, $target)) {
                    @unlink($temporary);
                    throw new RuntimeException('Could not finish the JPEG derivative.');
                }
                unset($candidate['withinLimit']);
                return $candidate;
            }
            @unlink($temporary);
        }

        $nextWidth = (int) floor($width * 0.82);
        if ($nextWidth >= $width || $nextWidth < 320) {
            break;
        }
        $width = $nextWidth;
    }

    @unlink($target);
    $message = 'Could not create a JPEG derivative within its file-size limit.';
    if ($lastResult === null && $lastError !== '') {
        $message = 'ImageMagick could not process this image: ' . substr($lastError, 0, 220);
    }
    throw new RuntimeException($message);
}

function la_create_bounded_jpeg_with_gd(
    string $source,
    string $target,
    int $maxWidth,
    int $maxBytes,
    array $qualitySteps,
    string $mime
): array {
    if (!extension_loaded('gd')) {
        throw new RuntimeException('PHP GD extension is required for image processing.');
    }

    $image = $mime === 'image/png'
        ? (function_exists('imagecreatefrompng') ? @imagecreatefrompng($source) : false)
        : (function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($source) : false);
    if (!$image) {
        throw new RuntimeException('The image cannot be decoded.');
    }

    if ($mime === 'image/jpeg') {
        $oriented = la_apply_exif_orientation($image, $source);
        if ($oriented !== $image) {
            imagedestroy($image);
            $image = $oriented;
        }
    }

    $sourceWidth = imagesx($image);
    $sourceHeight = imagesy($image);
    $width = min($sourceWidth, max(1, $maxWidth));
    $height = max(1, (int) round($sourceHeight * ($width / max(1, $sourceWidth))));
    $result = null;

    for ($pass = 0; $pass < 6; $pass++) {
        $canvas = imagecreatetruecolor($width, $height);
        if (!$canvas) {
            imagedestroy($image);
            throw new RuntimeException('The image is too large for the server to process.');
        }
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);

        foreach ($qualitySteps as $quality) {
            $temporary = $target . '.candidate-' . bin2hex(random_bytes(4));
            $written = @imagejpeg($canvas, $temporary, (int) $quality);
            $candidate = $written ? la_derivative_result($temporary, $maxBytes) : null;
            if ($candidate !== null) {
                $candidate['quality'] = (int) $quality;
                $result = $candidate;
            }
            if ($candidate !== null && $candidate['withinLimit']) {
                imagedestroy($canvas);
                imagedestroy($image);
                if (!@rename($temporary, $target)) {
                    @unlink($temporary);
                    throw new RuntimeException('Could not finish the JPEG derivative.');
                }
                unset($candidate['withinLimit']);
                return $candidate;
            }
            @unlink($temporary);
        }

        imagedestroy($canvas);
        $nextWidth = (int) floor($width * 0.82);
        if ($nextWidth >= $width || $nextWidth < 320) {
            break;
        }
        $width = $nextWidth;
        $height = max(1, (int) round($sourceHeight * ($width / max(1, $sourceWidth))));
    }

    imagedestroy($image);
    @unlink($target);
    throw new RuntimeException('Could not create a JPEG derivative within its file-size limit.');
}

function la_create_jpeg_derivative(string $source, string $target, int $maxWidth, int $jpegQuality): array
{
    try {
        return la_create_bounded_jpeg_derivative($source, $target, $maxWidth, PHP_INT_MAX, [$jpegQuality]);
    } catch (Throwable $error) {
        la_error($error->getMessage(), 400);
    }
    return [];
}

/**
 * Create a JPEG derivative that is bounded by both pixel width and file size.
 * The original stays untouched in uploads/originals and is never public.
 */
function la_create_bounded_jpeg_derivative(
    string $source,
    string $target,
    int $maxWidth,
    int $maxBytes,
    ?array $qualitySteps = null
): array
{
    $qualitySteps = array_values(array_filter(
        $qualitySteps ?? [92, 88, 84, 80, 76, 72, 68, 64],
        static fn($quality): bool => is_int($quality) || ctype_digit((string) $quality)
    ));
    if (!$qualitySteps) {
        throw new RuntimeException('JPEG quality settings are invalid.');
    }
    $qualitySteps = array_map(static fn($quality): int => max(1, min(100, (int) $quality)), $qualitySteps);
    $info = la_photo_source_info($source);
    la_assert_photo_decoder_available((string) $info['mime']);
    @unlink($target);

    $binary = la_imagemagick_binary();
    if ($binary !== null) {
        return la_create_bounded_jpeg_with_imagemagick(
            $binary,
            $source,
            $target,
            $maxWidth,
            $maxBytes,
            $qualitySteps
        );
    }
    return la_create_bounded_jpeg_with_gd(
        $source,
        $target,
        $maxWidth,
        $maxBytes,
        $qualitySteps,
        (string) $info['mime']
    );
}

/**
 * Register an already-stored private original in the central photo bank.
 * $source is intentionally metadata only: browser clients never receive it.
 */
function la_create_photo_bank_shot(string $originalPath, string $filename, array $source = [], string $clientId = '', string $clientName = ''): array
{
    if (!is_file($originalPath)) {
        throw new RuntimeException('Original file is missing.');
    }

    $id = la_uuid();
    $baseName = $id . '.jpg';
    $desktop = la_create_bounded_jpeg_derivative($originalPath, la_derivatives_dir() . '/desktop-' . $baseName, 4600, 5_000_000);
    $mobile = la_create_bounded_jpeg_derivative($originalPath, la_derivatives_dir() . '/mobile-' . $baseName, 1600, 1_000_000);
    $mobileUrl = la_public_path('/uploads/derivatives/mobile-' . $baseName);

    return array_merge([
        'id' => $id,
        'filename' => $filename,
        'originalStoredName' => basename($originalPath),
        'width' => $desktop['width'],
        'height' => $desktop['height'],
        'desktopBytes' => $desktop['bytes'],
        'mobileBytes' => $mobile['bytes'],
        'originalBytes' => (int) filesize($originalPath),
        'uploadedAt' => la_now(),
        'unusedSince' => la_now(),
        'clientId' => $clientId,
        'clientName' => $clientName,
        'imageUrl' => la_public_path('/uploads/derivatives/desktop-' . $baseName),
        'mobileUrl' => $mobileUrl,
        'thumbUrl' => $mobileUrl,
    ], $source);
}

function la_is_yandex_public_url(string $url): bool
{
    if ($url === '' || strlen($url) > 2048) {
        return false;
    }

    $parts = parse_url($url);
    if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
        return false;
    }

    $host = strtolower((string) ($parts['host'] ?? ''));
    if ($host === 'yadi.sk') {
        return true;
    }

    return (bool) preg_match('/(^|\.)disk\.yandex\.(ru|com|by|kz|uz)$/', $host);
}

function la_is_yandex_download_url(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
        return false;
    }

    $host = strtolower((string) ($parts['host'] ?? ''));
    foreach (['yandex.net', 'yandex.ru', 'yandex.com', 'yandexcloud.net', 'yadi.sk'] as $suffix) {
        if ($host === $suffix || substr($host, -(strlen($suffix) + 1)) === '.' . $suffix) {
            return true;
        }
    }
    return false;
}

function la_http_get_bytes(string $url, int $maxBytes, int $timeoutSeconds = 45): string
{
    if ($maxBytes < 1) {
        throw new RuntimeException('Invalid remote download limit.');
    }

    if (function_exists('curl_init')) {
        $body = '';
        $tooLarge = false;
        $curl = curl_init($url);
        $options = [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_USERAGENT => 'LIREAUTOUR Preview Import/1.0',
            CURLOPT_HTTPHEADER => ['Accept: application/json, image/*;q=0.9, */*;q=0.5'],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge, $maxBytes): int {
                if (strlen($body) + strlen($chunk) > $maxBytes) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ];
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        if (defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        curl_setopt_array($curl, $options);

        $ok = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($tooLarge) {
            throw new RuntimeException('The remote response exceeds the allowed import size.');
        }
        if ($ok === false) {
            throw new RuntimeException('The remote source could not be reached' . ($error !== '' ? ': ' . $error : '.'));
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Yandex Disk returned HTTP ' . $status . '.');
        }
        return $body;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => $timeoutSeconds,
            'follow_location' => 1,
            'max_redirects' => 4,
            'ignore_errors' => true,
            'header' => "User-Agent: LIREAUTOUR Preview Import/1.0\r\nAccept: application/json, image/*;q=0.9, */*;q=0.5\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);

    $handle = @fopen($url, 'rb', false, $context);
    if (!$handle) {
        throw new RuntimeException('The remote source could not be reached.');
    }

    $body = '';
    while (!feof($handle)) {
        $chunk = fread($handle, 65536);
        if ($chunk === false) {
            fclose($handle);
            throw new RuntimeException('The remote source could not be read.');
        }
        if (strlen($body) + strlen($chunk) > $maxBytes) {
            fclose($handle);
            throw new RuntimeException('The remote response exceeds the allowed import size.');
        }
        $body .= $chunk;
    }
    $metadata = stream_get_meta_data($handle);
    fclose($handle);

    $status = 0;
    foreach (($metadata['wrapper_data'] ?? []) as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', (string) $header, $matches)) {
            $status = (int) $matches[1];
        }
    }
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException('Yandex Disk returned HTTP ' . ($status ?: 500) . '.');
    }
    return $body;
}

function la_yandex_json(string $url): array
{
    $raw = la_http_get_bytes($url, 2 * 1024 * 1024, 30);
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        throw new RuntimeException('Yandex Disk returned an invalid response.');
    }
    if (!empty($data['error'])) {
        $message = trim((string) ($data['message'] ?? $data['description'] ?? 'Yandex Disk rejected the request.'));
        throw new RuntimeException(substr($message, 0, 240));
    }
    return $data;
}

function la_yandex_metadata(string $publicUrl, string $path = '', int $offset = 0, int $limit = 200): array
{
    $query = [
        'public_key' => $publicUrl,
        'limit' => $limit,
        'offset' => $offset,
        'sort' => 'name',
    ];
    if ($path !== '') {
        $query['path'] = $path;
    }

    return la_yandex_json('https://cloud-api.yandex.net/v1/disk/public/resources?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
}

function la_yandex_supported_image(array $item): bool
{
    $mime = strtolower((string) ($item['mime_type'] ?? ''));
    if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return true;
    }

    $name = strtolower((string) ($item['name'] ?? ''));
    return (bool) preg_match('/\.(jpe?g|png|webp)$/', $name);
}

function la_yandex_collect_images(string $publicUrl, string $path, array &$result, array &$visited, int $depth = 0): void
{
    if ($depth > 8) {
        throw new RuntimeException('The Yandex Disk folder nesting is too deep.');
    }

    $visitKey = $path !== '' ? $path : '/';
    if (isset($visited[$visitKey])) {
        return;
    }
    $visited[$visitKey] = true;

    $offset = 0;
    $limit = 200;
    do {
        $resource = la_yandex_metadata($publicUrl, $path, $offset, $limit);

        if (($resource['type'] ?? '') === 'file') {
            if (la_yandex_supported_image($resource)) {
                $result[] = $resource;
            }
            return;
        }

        $embedded = is_array($resource['_embedded'] ?? null) ? $resource['_embedded'] : [];
        $items = array_values(is_array($embedded['items'] ?? null) ? $embedded['items'] : []);
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = (string) ($item['type'] ?? '');
            if ($type === 'dir') {
                $childPath = (string) ($item['path'] ?? '');
                if ($childPath === '') {
                    $childPath = ltrim($path . '/' . (string) ($item['name'] ?? ''), '/');
                }
                la_yandex_collect_images($publicUrl, $childPath, $result, $visited, $depth + 1);
            } elseif ($type === 'file' && la_yandex_supported_image($item)) {
                $result[] = $item;
            }

            if (count($result) > 300) {
                throw new RuntimeException('A preview can import at most 300 images.');
            }
        }

        $count = count($items);
        $offset += $count;
        $total = isset($embedded['total']) ? (int) $embedded['total'] : $offset;
    } while ($count > 0 && $offset < $total);
}

function la_yandex_public_images(string $publicUrl): array
{
    if (!la_is_yandex_public_url($publicUrl)) {
        throw new RuntimeException('Enter a valid public Yandex Disk folder link.');
    }

    $items = [];
    $visited = [];
    la_yandex_collect_images($publicUrl, '', $items, $visited);
    usort($items, static function (array $a, array $b): int {
        $left = (string) ($a['path'] ?? $a['name'] ?? '');
        $right = (string) ($b['path'] ?? $b['name'] ?? '');
        return strnatcasecmp($left, $right);
    });

    if (count($items) === 0) {
        throw new RuntimeException('No JPEG, PNG, or WebP images were found in the shared folder.');
    }
    return $items;
}

function la_yandex_download_url(string $publicUrl, array $item): string
{
    $direct = trim((string) ($item['file'] ?? ''));
    if ($direct !== '' && la_is_yandex_download_url($direct)) {
        return $direct;
    }

    $query = ['public_key' => $publicUrl];
    $path = trim((string) ($item['path'] ?? ''));
    if ($path !== '') {
        $query['path'] = $path;
    }
    $data = la_yandex_json('https://cloud-api.yandex.net/v1/disk/public/resources/download?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
    $href = trim((string) ($data['href'] ?? ''));
    if ($href === '' || !la_is_yandex_download_url($href)) {
        throw new RuntimeException('Yandex Disk did not provide a safe image download link.');
    }
    return $href;
}

function la_write_preview_derivative($source, string $target, int $maxWidth, int $quality): array
{
    $width = imagesx($source);
    $height = imagesy($source);
    $scale = min(1, $maxWidth / max(1, $width));
    $targetWidth = max(1, (int) round($width * $scale));
    $targetHeight = max(1, (int) round($height * $scale));

    $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefill($canvas, 0, 0, $white);
    imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
    if (!imagejpeg($canvas, $target, $quality)) {
        imagedestroy($canvas);
        throw new RuntimeException('A protected preview derivative could not be written.');
    }
    imagedestroy($canvas);
    return ['width' => $targetWidth, 'height' => $targetHeight];
}

function la_create_preview_shot(string $bytes, string $filename, string $clientName, string $previewId): array
{
    if (!extension_loaded('gd') || !function_exists('imagecreatefromstring')) {
        throw new RuntimeException('PHP GD is required to create protected preview images.');
    }

    $info = @getimagesizefromstring($bytes);
    $mime = is_array($info) ? strtolower((string) ($info['mime'] ?? '')) : '';
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        throw new RuntimeException('A shared file is not a supported JPEG, PNG, or WebP image.');
    }
    $sourceWidth = (int) ($info[0] ?? 0);
    $sourceHeight = (int) ($info[1] ?? 0);
    if ($sourceWidth < 1 || $sourceHeight < 1 || ($sourceWidth * $sourceHeight) > 100000000) {
        throw new RuntimeException('A shared image has unsupported dimensions.');
    }

    $source = @imagecreatefromstring($bytes);
    if (!$source) {
        throw new RuntimeException('A shared image could not be decoded.');
    }

    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $temporary = tempnam(sys_get_temp_dir(), 'la-preview-');
        if (is_string($temporary)) {
            if (@file_put_contents($temporary, $bytes) !== false) {
                $oriented = la_apply_exif_orientation($source, $temporary);
                if ($oriented !== $source) {
                    imagedestroy($source);
                    $source = $oriented;
                }
            }
            @unlink($temporary);
        }
    }

    $id = la_uuid();
    $largeName = 'large-' . $id . '.jpg';
    $thumbName = 'thumb-' . $id . '.jpg';
    $largePath = la_preview_derivatives_dir() . '/' . $largeName;
    $thumbPath = la_preview_derivatives_dir() . '/' . $thumbName;

    try {
        $large = la_write_preview_derivative($source, $largePath, 2000, 84);
        la_write_preview_derivative($source, $thumbPath, 560, 76);
    } catch (Throwable $error) {
        @unlink($largePath);
        @unlink($thumbPath);
        imagedestroy($source);
        throw $error;
    }
    imagedestroy($source);

    return [
        'id' => $id,
        'filename' => $filename,
        'originalStoredName' => '',
        'width' => $large['width'],
        'height' => $large['height'],
        'uploadedAt' => la_now(),
        'unusedSince' => la_now(),
        'clientId' => '',
        'clientName' => $clientName,
        'imageUrl' => la_public_path('/uploads/derivatives/previews/' . $largeName),
        'thumbUrl' => la_public_path('/uploads/derivatives/previews/' . $thumbName),
        'sourceType' => 'preview-yandex',
        'previewId' => $previewId,
        'protected' => true,
    ];
}

function la_yandex_item_key(array $item): string
{
    $path = (string) ($item['path'] ?? $item['name'] ?? '');
    return hash('sha256', $path);
}

function la_yandex_item_version(array $item): string
{
    $version = [
        'sha256' => (string) ($item['sha256'] ?? ''),
        'md5' => (string) ($item['md5'] ?? ''),
        'revision' => (string) ($item['revision'] ?? ''),
        'modified' => (string) ($item['modified'] ?? ''),
        'size' => (int) ($item['size'] ?? 0),
        'previewRenderer' => 'css-overlay-v1',
    ];
    return hash('sha256', json_encode($version, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function la_sync_preview_data(array $data, string $previewId): array
{
    $index = la_preview_index($data, $previewId);
    if ($index === null) {
        throw new RuntimeException('Unknown preview.');
    }

    $preview = la_normalize_preview($data['previews'][$index]);
    $items = la_yandex_public_images((string) $preview['sourceYandexUrl']);
    $shotMap = la_shot_map($data['shots'] ?? []);
    $existingItems = [];
    foreach ($preview['sourceItems'] as $sourceItem) {
        if (is_array($sourceItem) && !empty($sourceItem['sourceKey'])) {
            $existingItems[(string) $sourceItem['sourceKey']] = $sourceItem;
        }
    }

    $newShotIds = [];
    $newSourceItems = [];
    $skippedItems = 0;

    foreach ($items as $item) {
        try {
            $sourceKey = la_yandex_item_key($item);
            $version = la_yandex_item_version($item);
            $existing = $existingItems[$sourceKey] ?? null;
            $shotId = is_array($existing) ? (string) ($existing['shotId'] ?? '') : '';

            if ($shotId === '' || ($existing['version'] ?? '') !== $version || !isset($shotMap[$shotId])) {
                $downloadUrl = la_yandex_download_url((string) $preview['sourceYandexUrl'], $item);
                $bytes = la_http_get_bytes($downloadUrl, 64 * 1024 * 1024, 90);
                $shot = la_create_preview_shot(
                    $bytes,
                    (string) ($item['name'] ?? 'preview-image'),
                    (string) $preview['clientName'],
                    (string) $preview['id']
                );
                $data['shots'][] = $shot;
                $shotMap[$shot['id']] = $shot;
                $shotId = (string) $shot['id'];
            }

            $newShotIds[] = $shotId;
            $newSourceItems[] = [
                'sourceKey' => $sourceKey,
                'version' => $version,
                'shotId' => $shotId,
            ];
        } catch (Throwable $error) {
            $skippedItems++;
        }
    }

    if (count($newShotIds) === 0) {
        throw new RuntimeException('No supported images were found in this preview source.');
    }

    foreach ($data['shots'] as &$shot) {
        if (in_array((string) ($shot['id'] ?? ''), $newShotIds, true)) {
            $shot['clientName'] = (string) $preview['clientName'];
        }
    }
    unset($shot);

    $now = la_now();
    $preview['shotIds'] = la_unique_strings($newShotIds);
    $preview['sourceItems'] = $newSourceItems;
    $oldSourceKeyByShot = [];
    foreach ($existingItems as $sourceKey => $sourceItem) {
        $oldShotId = is_array($sourceItem) ? (string) ($sourceItem['shotId'] ?? '') : '';
        if ($oldShotId !== '') {
            $oldSourceKeyByShot[$oldShotId] = (string) $sourceKey;
        }
    }
    $newShotBySourceKey = [];
    foreach ($newSourceItems as $sourceItem) {
        if (is_array($sourceItem) && !empty($sourceItem['sourceKey']) && !empty($sourceItem['shotId'])) {
            $newShotBySourceKey[(string) $sourceItem['sourceKey']] = (string) $sourceItem['shotId'];
        }
    }
    foreach ($preview['comments'] as &$comment) {
        $oldShotId = (string) ($comment['shotId'] ?? '');
        $sourceKey = $oldSourceKeyByShot[$oldShotId] ?? '';
        if ($sourceKey !== '' && isset($newShotBySourceKey[$sourceKey])) {
            $comment['shotId'] = $newShotBySourceKey[$sourceKey];
        }
    }
    unset($comment);
    $preview['comments'] = la_normalize_preview_comments($preview['comments']);
    $preview['syncStatus'] = 'ready';
    $preview['syncError'] = $skippedItems > 0 ? 'Skipped ' . $skippedItems . ' unsupported source image' . ($skippedItems === 1 ? '' : 's') . '.' : '';
    $preview['lastSyncedAt'] = $now;
    if (empty($preview['readyAt'])) {
        $preview['readyAt'] = $now;
        $preview['expiresAt'] = la_add_hours($now, 24);
        $preview['expirationPausedAt'] = null;
        $preview['published'] = true;
    }
    $preview['updatedAt'] = $now;
    $data['previews'][$index] = $preview;

    return la_normalize_assignments($data);
}

function la_local_upload_path($url): ?string
{
    if (!is_string($url) || $url === '') {
        return null;
    }
    $path = parse_url($url, PHP_URL_PATH);
    if (!is_string($path)) {
        return null;
    }
    $uploadOffset = strpos($path, '/uploads/');
    if ($uploadOffset === false) {
        return null;
    }

    $relative = substr($path, $uploadOffset);
    $uploadRoot = realpath(la_upload_dir());
    $candidate = realpath(la_root() . $relative);
    if (!$uploadRoot || !$candidate || !la_starts_with($candidate, $uploadRoot . DIRECTORY_SEPARATOR) || !is_file($candidate)) {
        return null;
    }
    return $candidate;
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
