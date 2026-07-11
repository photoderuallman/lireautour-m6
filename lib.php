<?php
declare(strict_types=1);

date_default_timezone_set('UTC');

function la_c_ids(): array
{
    return ['c1', 'c2', 'c3', 'c4', 'c5'];
}

function la_default_c_topics(): array
{
    return [
        'c1' => 'INTERIORS',
        'c2' => 'ARCHITECTURE',
        'c3' => 'INDUSTRIAL',
        'c4' => 'HOSPITALITY',
        'c5' => 'OBJECTS',
    ];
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
    $topics = la_default_c_topics();
    foreach (la_c_ids() as $id) {
        $profiles[] = [
            'id' => $id,
            'label' => strtoupper($id),
            'topic' => $topics[$id] ?? '',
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
    foreach ([la_data_dir(), la_upload_dir(), la_originals_dir(), la_derivatives_dir(), la_preview_derivatives_dir()] as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
    }

    if (!file_exists(la_store_path())) {
        la_write_store([
            'shots' => [],
            'cProfiles' => la_default_c_profiles(),
            'pitches' => [],
            'previews' => [],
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
    $data['previews'] = array_values($data['previews'] ?? []);
    $data['cProfiles'] = array_values($data['cProfiles'] ?? []);
    $data['clients'] = array_values($data['clients'] ?? []);

    foreach (la_default_c_profiles() as $defaultProfile) {
        $exists = false;
        foreach ($data['cProfiles'] as &$profile) {
            if (($profile['id'] ?? '') === $defaultProfile['id']) {
                if (!array_key_exists('description', $profile)) {
                    $profile['description'] = (string) ($profile['vibe'] ?? $defaultProfile['description']);
                }
                if (!array_key_exists('topic', $profile)) {
                    $profile['topic'] = (string) ($defaultProfile['topic'] ?? '');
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

    $profileMap = [];
    foreach ($data['cProfiles'] as $profile) {
        $profileMap[(string) ($profile['id'] ?? '')] = $profile;
    }

    foreach ($data['pitches'] as &$pitch) {
        if (!array_key_exists('description', $pitch)) {
            $pitch['description'] = (string) ($pitch['contextNote'] ?? '');
        }
        if (!array_key_exists('featuredClientIds', $pitch)) {
            $pitch['featuredClientIds'] = [];
        }
        if (!array_key_exists('topic', $pitch)) {
            $parent = $profileMap[(string) ($pitch['parentC'] ?? '')] ?? [];
            $pitch['topic'] = (string) ($parent['topic'] ?? '');
        }
        unset($pitch['contextNote'], $pitch['bottomText'], $pitch['internalTitle']);
    }
    unset($pitch);

    foreach ($data['previews'] as &$preview) {
        $preview = la_normalize_preview($preview);
    }
    unset($preview);

    $clientMap = la_client_map($data['clients']);
    foreach ($data['shots'] as &$shot) {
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

function la_preview_token(): string
{
    return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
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
    $preview['token'] = trim((string) ($preview['token'] ?? '')) ?: la_preview_token();
    $preview['sourceYandexUrl'] = trim((string) ($preview['sourceYandexUrl'] ?? ($preview['folderUrl'] ?? '')));
    $preview['shotIds'] = la_unique_strings($preview['shotIds'] ?? []);
    $preview['createdAt'] = $createdAt;
    $preview['updatedAt'] = trim((string) ($preview['updatedAt'] ?? '')) ?: $createdAt;
    $preview['expiresAt'] = trim((string) ($preview['expiresAt'] ?? '')) ?: la_add_days($createdAt, 30);
    $preview['published'] = array_key_exists('published', $preview) ? (bool) $preview['published'] : true;
    $preview['revoked'] = (bool) ($preview['revoked'] ?? false);
    $preview['revokedAt'] = !empty($preview['revokedAt']) ? (string) $preview['revokedAt'] : null;
    $preview['watermarkLabel'] = trim((string) ($preview['watermarkLabel'] ?? '')) ?: 'LIREAUTOURDUMONDE';
    $preview['allowDownload'] = false;
    $preview['syncStatus'] = $status;
    $preview['syncError'] = trim((string) ($preview['syncError'] ?? ''));
    $preview['lastSyncedAt'] = !empty($preview['lastSyncedAt']) ? (string) $preview['lastSyncedAt'] : null;
    $preview['sourceItems'] = array_values(is_array($preview['sourceItems'] ?? null) ? $preview['sourceItems'] : []);
    unset($preview['folderUrl']);

    return $preview;
}

function la_public_preview(array $preview): array
{
    $preview = la_normalize_preview($preview);
    return [
        'id' => $preview['id'],
        'clientName' => $preview['clientName'],
        'token' => $preview['token'],
        'publicUrl' => la_public_url('/preview/' . rawurlencode((string) $preview['token'])),
        'sourceConfigured' => $preview['sourceYandexUrl'] !== '',
        'shotIds' => $preview['shotIds'],
        'createdAt' => $preview['createdAt'],
        'updatedAt' => $preview['updatedAt'],
        'expiresAt' => $preview['expiresAt'],
        'published' => $preview['published'],
        'revoked' => $preview['revoked'],
        'revokedAt' => $preview['revokedAt'],
        'watermarkLabel' => $preview['watermarkLabel'],
        'allowDownload' => false,
        'syncStatus' => $preview['syncStatus'],
        'syncError' => $preview['syncError'],
        'lastSyncedAt' => $preview['lastSyncedAt'],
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
        'featuredClientIds' => array_slice($parentProfile['featuredClientIds'] ?? [], 0, 5),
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

function la_clients_for_shots(array $shotIds, array $shotMap, array $clientMap): array
{
    $clients = [];
    $seen = [];
    foreach ($shotIds as $shotId) {
        $shot = $shotMap[(string) $shotId] ?? null;
        $clientId = is_array($shot) ? (string) ($shot['clientId'] ?? '') : '';
        $clientName = is_array($shot) ? trim((string) ($shot['clientName'] ?? '')) : '';

        if ($clientId !== '' && isset($clientMap[$clientId]) && !isset($seen[$clientId])) {
            $seen[$clientId] = true;
            $clients[] = $clientMap[$clientId];
        } elseif ($clientId !== '' && $clientName !== '' && !isset($seen[$clientId])) {
            $seen[$clientId] = true;
            $clients[] = [
                'id' => $clientId,
                'name' => $clientName,
                'removedFromBank' => true,
            ];
        }
    }
    return $clients;
}

function la_client_name_for_shot(array $shot, array $clientMap): string
{
    $clientId = (string) ($shot['clientId'] ?? '');
    if ($clientId !== '' && isset($clientMap[$clientId])) {
        return trim((string) ($clientMap[$clientId]['name'] ?? ''));
    }

    return trim((string) ($shot['clientName'] ?? ''));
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
    $path = la_local_upload_path($url);
    if ($path !== null) {
        unlink($path);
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

function la_preview_watermark_text(string $label): string
{
    $label = preg_replace('/\s+/u', ' ', trim($label)) ?: 'LIREAUTOURDUMONDE';
    if (function_exists('mb_strtoupper')) {
        $label = mb_strtoupper($label, 'UTF-8');
        return mb_substr($label, 0, 80, 'UTF-8');
    }
    return substr(strtoupper($label), 0, 80);
}

function la_apply_preview_watermark($canvas, string $label): void
{
    $width = imagesx($canvas);
    $height = imagesy($canvas);
    $text = la_preview_watermark_text($label);
    imagealphablending($canvas, true);

    $fontPath = la_root() . '/AeonikTRIAL-SemiBold.otf';
    $usedTtf = false;
    if (function_exists('imagettftext') && function_exists('imagettfbbox') && is_file($fontPath)) {
        $fontSize = max(15, min(38, (int) round($width / 50)));
        $box = @imagettfbbox($fontSize, 0, $fontPath, $text);
        while (is_array($box) && abs((int) $box[2] - (int) $box[0]) > ($width * 0.88) && $fontSize > 10) {
            $fontSize--;
            $box = @imagettfbbox($fontSize, 0, $fontPath, $text);
        }
        if (is_array($box)) {
            $textWidth = abs((int) $box[2] - (int) $box[0]);
            $textHeight = abs((int) $box[7] - (int) $box[1]);
            $x = max(16, (int) round(($width - $textWidth) / 2));
            $shadow = imagecolorallocatealpha($canvas, 0, 0, 0, 86);
            $white = imagecolorallocatealpha($canvas, 255, 255, 255, 76);
            $drawn = false;
            foreach ([0.28, 0.55, 0.82] as $position) {
                $y = max($textHeight + 10, (int) round($height * $position));
                @imagettftext($canvas, $fontSize, 0, $x + 2, $y + 2, $shadow, $fontPath, $text);
                if (@imagettftext($canvas, $fontSize, 0, $x, $y, $white, $fontPath, $text) !== false) {
                    $drawn = true;
                }
            }
            $usedTtf = $drawn;
        }
    }

    $bandHeight = max(30, (int) round($height * 0.038));
    $band = imagecolorallocatealpha($canvas, 0, 0, 0, 54);
    imagefilledrectangle($canvas, 0, $height - $bandHeight, $width, $height, $band);
    if (!$usedTtf) {
        $font = 5;
        $safeText = preg_replace('/[^A-Z0-9 ._-]/', '', $text) ?: 'LIREAUTOURDUMONDE';
        $maxCharacters = max(1, (int) floor(($width - 16) / imagefontwidth($font)));
        $safeText = substr($safeText, 0, $maxCharacters);
        $textWidth = imagefontwidth($font) * strlen($safeText);
        $x = max(8, (int) round(($width - $textWidth) / 2));
        $y = max(0, $height - $bandHeight + (int) round(($bandHeight - imagefontheight($font)) / 2));
        imagestring($canvas, $font, $x, $y, $safeText, imagecolorallocate($canvas, 255, 255, 255));
    }
}

function la_write_preview_derivative($source, string $target, int $maxWidth, int $quality, string $watermark): array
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
    la_apply_preview_watermark($canvas, $watermark);

    if (!imagejpeg($canvas, $target, $quality)) {
        imagedestroy($canvas);
        throw new RuntimeException('A protected preview derivative could not be written.');
    }
    imagedestroy($canvas);
    return ['width' => $targetWidth, 'height' => $targetHeight];
}

function la_create_preview_shot(string $bytes, string $filename, string $clientName, string $previewId, string $watermark): array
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
        $large = la_write_preview_derivative($source, $largePath, 2000, 84, $watermark);
        la_write_preview_derivative($source, $thumbPath, 560, 76, $watermark);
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

function la_yandex_item_version(array $item, string $watermark): string
{
    $version = [
        'sha256' => (string) ($item['sha256'] ?? ''),
        'md5' => (string) ($item['md5'] ?? ''),
        'revision' => (string) ($item['revision'] ?? ''),
        'modified' => (string) ($item['modified'] ?? ''),
        'size' => (int) ($item['size'] ?? 0),
        'watermark' => la_preview_watermark_text($watermark),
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
    $createdShots = [];

    try {
        foreach ($items as $item) {
            $sourceKey = la_yandex_item_key($item);
            $version = la_yandex_item_version($item, (string) $preview['watermarkLabel']);
            $existing = $existingItems[$sourceKey] ?? null;
            $shotId = is_array($existing) ? (string) ($existing['shotId'] ?? '') : '';

            if ($shotId === '' || ($existing['version'] ?? '') !== $version || !isset($shotMap[$shotId])) {
                $downloadUrl = la_yandex_download_url((string) $preview['sourceYandexUrl'], $item);
                $bytes = la_http_get_bytes($downloadUrl, 64 * 1024 * 1024, 90);
                $shot = la_create_preview_shot(
                    $bytes,
                    (string) ($item['name'] ?? 'preview-image'),
                    (string) $preview['clientName'],
                    (string) $preview['id'],
                    (string) $preview['watermarkLabel']
                );
                $data['shots'][] = $shot;
                $createdShots[] = $shot;
                $shotMap[$shot['id']] = $shot;
                $shotId = (string) $shot['id'];
            }

            $newShotIds[] = $shotId;
            $newSourceItems[] = [
                'sourceKey' => $sourceKey,
                'version' => $version,
                'shotId' => $shotId,
            ];
        }
    } catch (Throwable $error) {
        foreach ($createdShots as $createdShot) {
            la_delete_files_for_shot($createdShot);
        }
        throw $error;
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
    $preview['syncStatus'] = 'ready';
    $preview['syncError'] = '';
    $preview['lastSyncedAt'] = $now;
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
