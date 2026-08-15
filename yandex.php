<?php
declare(strict_types=1);

/** Private Yandex Disk integration for the admin photo bank. */

function yd_config_path(): string
{
    return la_root() . '/yandex.config.local.php';
}

function yd_config(): array
{
    static $config = null;
    if (is_array($config)) {
        return $config;
    }

    $path = yd_config_path();
    if (!is_file($path)) {
        return $config = [];
    }
    $loaded = require $path;
    if (!is_array($loaded)) {
        throw new RuntimeException('Yandex Disk configuration is invalid.');
    }
    return $config = $loaded;
}

function yd_is_configured(): bool
{
    $config = yd_config();
    return trim((string) ($config['client_id'] ?? '')) !== ''
        && trim((string) ($config['client_secret'] ?? '')) !== ''
        && trim((string) ($config['redirect_uri'] ?? '')) !== ''
        && trim((string) ($config['encryption_key'] ?? '')) !== '';
}

function yd_token_path(): string
{
    return la_data_dir() . '/yandex-oauth.json';
}

function yd_oauth_pending_path(): string
{
    return la_data_dir() . '/yandex-oauth-pending.json';
}

function yd_write_pending_oauth(string $verifier): void
{
    $payload = json_encode([
        'verifier' => $verifier,
        'startedAt' => time(),
    ], JSON_UNESCAPED_SLASHES);
    if (!is_string($payload) || file_put_contents(yd_oauth_pending_path(), $payload, LOCK_EX) === false) {
        throw new RuntimeException('Could not start Yandex Disk authorization.');
    }
    @chmod(yd_oauth_pending_path(), 0600);
}

function yd_read_pending_oauth(): ?array
{
    $path = yd_oauth_pending_path();
    if (!is_file($path)) {
        return null;
    }
    $payload = json_decode((string) file_get_contents($path), true);
    return is_array($payload) ? $payload : null;
}

function yd_clear_pending_oauth(): void
{
    if (is_file(yd_oauth_pending_path())) {
        @unlink(yd_oauth_pending_path());
    }
}

function yd_crypto_key(): string
{
    $value = trim((string) (yd_config()['encryption_key'] ?? ''));
    $decoded = base64_decode($value, true);
    if ($decoded !== false && strlen($decoded) >= 32) {
        return substr($decoded, 0, 32);
    }
    if (strlen($value) >= 32) {
        return substr(hash('sha256', $value, true), 0, 32);
    }
    throw new RuntimeException('Yandex Disk encryption key is missing or too short.');
}

function yd_read_token(): ?array
{
    $path = yd_token_path();
    if (!is_file($path)) {
        return null;
    }
    $payload = json_decode((string) file_get_contents($path), true);
    if (!is_array($payload) || empty($payload['ciphertext']) || empty($payload['iv']) || empty($payload['tag'])) {
        return null;
    }
    $ciphertext = base64_decode((string) $payload['ciphertext'], true);
    if ($ciphertext === false) {
        return null;
    }
    $plaintext = openssl_decrypt(
        $ciphertext,
        'aes-256-gcm',
        yd_crypto_key(),
        OPENSSL_RAW_DATA,
        base64_decode((string) $payload['iv'], true) ?: '',
        base64_decode((string) $payload['tag'], true) ?: ''
    );
    $token = is_string($plaintext) ? json_decode($plaintext, true) : null;
    return is_array($token) ? $token : null;
}

function yd_write_token(array $token): void
{
    if (!extension_loaded('openssl')) {
        throw new RuntimeException('PHP OpenSSL extension is required for Yandex Disk.');
    }
    $iv = random_bytes(12);
    $tag = '';
    $plaintext = json_encode($token, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $ciphertext = openssl_encrypt($plaintext ?: '{}', 'aes-256-gcm', yd_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($ciphertext === false) {
        throw new RuntimeException('Could not encrypt Yandex Disk credentials.');
    }
    file_put_contents(yd_token_path(), json_encode([
        'ciphertext' => base64_encode($ciphertext),
        'iv' => base64_encode($iv),
        'tag' => base64_encode($tag),
        'savedAt' => la_now(),
    ], JSON_UNESCAPED_SLASHES), LOCK_EX);
    @chmod(yd_token_path(), 0600);
}

function yd_disconnect(): void
{
    if (is_file(yd_token_path())) {
        unlink(yd_token_path());
    }
    yd_clear_pending_oauth();
}

function yd_access_token(): string
{
    $token = yd_read_token();
    $expiresAt = (int) ($token['expires_at'] ?? 0);
    if (is_array($token) && $expiresAt > 0 && $expiresAt <= (time() + 60) && trim((string) ($token['refresh_token'] ?? '')) !== '') {
        $token = yd_refresh_access_token($token);
    }
    $value = trim((string) ($token['access_token'] ?? ''));
    if ($value === '') {
        throw new RuntimeException('Connect Yandex Disk before importing photos.');
    }
    return $value;
}

function yd_refresh_access_token(array $token): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL extension is required for Yandex Disk.');
    }
    $config = yd_config();
    $curl = curl_init('https://oauth.yandex.ru/token');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'refresh_token',
            'refresh_token' => (string) ($token['refresh_token'] ?? ''),
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
        ], '', '&', PHP_QUERY_RFC3986),
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 45,
    ]);
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    $fresh = is_string($body) ? json_decode($body, true) : null;
    if ($status < 200 || $status >= 300 || !is_array($fresh) || empty($fresh['access_token'])) {
        throw new RuntimeException('Yandex Disk authorization expired. Connect Disk again.');
    }
    $expiresIn = max(0, (int) ($fresh['expires_in'] ?? 0));
    $saved = [
        'access_token' => (string) $fresh['access_token'],
        'refresh_token' => (string) ($fresh['refresh_token'] ?? $token['refresh_token'] ?? ''),
        'expires_in' => $expiresIn,
        'expires_at' => $expiresIn > 0 ? time() + $expiresIn : 0,
        'scope' => (string) ($fresh['scope'] ?? $token['scope'] ?? ''),
        'connectedAt' => (string) ($token['connectedAt'] ?? la_now()),
        'refreshedAt' => la_now(),
    ];
    yd_write_token($saved);
    return $saved;
}

function yd_http_json(string $method, string $url, array $query = [], ?array $form = null): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL extension is required for Yandex Disk.');
    }
    if ($query) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
    $curl = curl_init($url);
    $headers = ['Accept: application/json', 'Authorization: OAuth ' . yd_access_token()];
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_FAILONERROR => false,
    ]);
    if ($form !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($form, '', '&', PHP_QUERY_RFC3986));
    }
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    $decoded = is_string($body) ? json_decode($body, true) : null;
    if ($body === false || $status < 200 || $status >= 300 || !is_array($decoded)) {
        $message = is_array($decoded) ? (string) ($decoded['message'] ?? $decoded['description'] ?? '') : '';
        throw new RuntimeException($message !== '' ? 'Yandex Disk: ' . $message : 'Yandex Disk request failed' . ($error ? ': ' . $error : '.') );
    }
    return $decoded;
}

function yd_disk_api(string $endpoint, array $query = []): array
{
    return yd_http_json('GET', 'https://cloud-api.yandex.net/v1/disk' . $endpoint, $query);
}

function yd_path(string $path): string
{
    if ($path === '' || $path === 'disk:') {
        return 'disk:/';
    }
    if (!str_starts_with($path, 'disk:/') || str_contains($path, "\0") || strlen($path) > 2048) {
        throw new RuntimeException('Invalid Disk path.');
    }
    return $path;
}

function yd_resource(string $path, bool $includeChildren = false, int $offset = 0, int $limit = 200): array
{
    $fields = 'name,path,resource_id,type,mime_type,size,created,modified,md5,preview';
    if ($includeChildren) {
        $childFields = ['name', 'path', 'resource_id', 'type', 'mime_type', 'size', 'created', 'modified', 'md5', 'preview'];
        $fields .= ',' . implode(',', array_map(
            static fn(string $field): string => '_embedded.items.' . $field,
            $childFields
        ));
        $fields .= ',_embedded.offset,_embedded.limit,_embedded.total';
    }
    return yd_disk_api('/resources', [
        'path' => yd_path($path),
        'fields' => $fields,
        'limit' => max(1, min(200, $limit)),
        'offset' => max(0, $offset),
        'sort' => 'name',
        'preview_size' => 'XL',
        'preview_crop' => 'false',
    ]);
}

function yd_is_supported_photo(array $resource): bool
{
    $mime = la_normalize_photo_mime((string) ($resource['mime_type'] ?? ($resource['sourceMime'] ?? '')));
    $name = strtolower((string) ($resource['name'] ?? ''));
    return in_array($mime, la_supported_photo_mimes(), true)
        || (bool) preg_match('/\.(?:jpe?g|png|tiff?)$/i', $name);
}

function yd_public_entry(array $item): ?array
{
    $type = (string) ($item['type'] ?? '');
    if ($type !== 'dir' && !yd_is_supported_photo($item)) {
        return null;
    }
    return [
        'name' => (string) ($item['name'] ?? ''),
        'path' => (string) ($item['path'] ?? ''),
        'resourceId' => (string) ($item['resource_id'] ?? ''),
        'type' => $type === 'dir' ? 'dir' : 'file',
        'size' => (int) ($item['size'] ?? 0),
        'created' => (string) ($item['created'] ?? ''),
        'modified' => (string) ($item['modified'] ?? ''),
        'md5' => (string) ($item['md5'] ?? ''),
        'sourceMime' => la_normalize_photo_mime((string) ($item['mime_type'] ?? '')),
        'thumbnailUrl' => la_public_path('/api.php?action=yandex-thumbnail&path=' . rawurlencode((string) ($item['path'] ?? ''))),
    ];
}

function yd_list(string $path, int $offset = 0): array
{
    $path = yd_path($path);
    $resource = [];
    $entries = [];
    $cursor = max(0, $offset);
    $remoteTotal = null;

    do {
        $page = yd_resource($path, true, $cursor, 200);
        if (!$resource) {
            $resource = $page;
        }
        if (($page['type'] ?? '') !== 'dir') {
            throw new RuntimeException('This Disk item is not a folder.');
        }

        $embedded = is_array($page['_embedded'] ?? null) ? $page['_embedded'] : [];
        $items = is_array($embedded['items'] ?? null) ? $embedded['items'] : [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $entry = yd_public_entry($item);
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        $pageOffset = (int) ($embedded['offset'] ?? $cursor);
        $remoteTotal = max(0, (int) ($embedded['total'] ?? count($items)));
        $nextCursor = $pageOffset + count($items);
        if ($nextCursor <= $cursor || count($items) === 0) {
            break;
        }
        $cursor = $nextCursor;
    } while ($cursor < $remoteTotal);

    usort($entries, static function (array $a, array $b): int {
        if ($a['type'] !== $b['type']) {
            return $a['type'] === 'dir' ? -1 : 1;
        }
        return strnatcasecmp($a['name'], $b['name']);
    });
    return [
        'path' => (string) ($resource['path'] ?? yd_path($path)),
        'name' => (string) ($resource['name'] ?? 'Disk'),
        'entries' => $entries,
        'offset' => 0,
        'total' => count($entries),
        'remoteTotal' => $remoteTotal ?? count($entries),
        'nextOffset' => count($entries),
    ];
}

function yd_thumbnail_response(string $path): void
{
    $resource = yd_resource($path);
    if (!yd_is_supported_photo($resource)) {
        la_error('Yandex thumbnail is unavailable.', 404);
    }

    $preview = trim((string) ($resource['preview'] ?? ''));
    if ($preview === '') {
        $preview = yd_download_href($path);
    }
    yd_binary_response($preview);
}

function yd_http_download_to_file(string $url, string $target, int $maxBytes): void
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL extension is required for Yandex Disk.');
    }
    $file = fopen($target, 'wb');
    if ($file === false) {
        throw new RuntimeException('Could not create temporary import file.');
    }
    $received = 0;
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_FILE => $file,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 180,
        CURLOPT_FAILONERROR => false,
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use ($file, &$received, $maxBytes): int {
            $received += strlen($chunk);
            if ($received > $maxBytes) {
                return 0;
            }
            return fwrite($file, $chunk) ?: 0;
        },
    ]);
    $ok = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    fclose($file);
    if ($ok === false || $status < 200 || $status >= 300 || $received < 1) {
        @unlink($target);
        throw new RuntimeException('Could not download original from Yandex Disk' . ($error ? ': ' . $error : '.'));
    }
}

function yd_binary_response(string $url): void
{
    if (!function_exists('curl_init')) {
        la_error('PHP cURL extension is required for Yandex Disk.', 500);
    }
    $accessToken = yd_access_token();
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 35,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FAILONERROR => false,
        CURLOPT_HTTPHEADER => ['Authorization: OAuth ' . $accessToken],
        CURLOPT_USERAGENT => 'LIREAUTOUR/1.0',
    ]);
    $bytes = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $contentType = (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    curl_close($curl);
    if (!is_string($bytes) || $status < 200 || $status >= 300) {
        la_error('Yandex thumbnail is unavailable.', 404);
    }
    header('Content-Type: ' . (str_starts_with($contentType, 'image/') ? $contentType : 'image/jpeg'));
    header('Cache-Control: private, max-age=900');
    echo $bytes;
    exit;
}

function yd_download_href(string $path): string
{
    $result = yd_disk_api('/resources/download', ['path' => yd_path($path)]);
    $href = (string) ($result['href'] ?? '');
    if ($href === '') {
        throw new RuntimeException('Yandex Disk did not return a download link.');
    }
    return $href;
}

function yd_collect_images(string $path, int $limit = 500): array
{
    $queue = [yd_path($path)];
    $files = [];
    while ($queue && count($files) <= $limit) {
        $current = array_shift($queue);
        $offset = 0;
        do {
            $listing = yd_list($current, $offset);
            foreach ($listing['entries'] as $entry) {
                if ($entry['type'] === 'dir') {
                    $queue[] = $entry['path'];
                } else {
                    $files[] = $entry;
                    if (count($files) > $limit) {
                        break 2;
                    }
                }
            }
            $offset = $listing['nextOffset'];
        } while ($offset < $listing['total']);
    }
    if (count($files) > $limit) {
        throw new RuntimeException('Folder contains more than ' . $limit . ' supported images. Import a smaller folder.');
    }
    return $files;
}

function yd_existing_shot(array $data, array $entry): ?array
{
    $resourceId = (string) ($entry['resourceId'] ?? '');
    $md5 = (string) ($entry['md5'] ?? '');
    foreach (($data['shots'] ?? []) as $shot) {
        $source = is_array($shot['sourceYandex'] ?? null) ? $shot['sourceYandex'] : [];
        if ($resourceId !== '' && hash_equals($resourceId, (string) ($source['resourceId'] ?? ''))) {
            return $shot;
        }
        if ($md5 !== '' && hash_equals($md5, (string) ($source['md5'] ?? ''))) {
            return $shot;
        }
    }
    return null;
}

function yd_storage_cache_path(): string
{
    return la_data_dir() . '/storage-usage.json';
}

function yd_yandex_storage_cache_path(): string
{
    return la_data_dir() . '/yandex-storage-usage.json';
}

function yd_yandex_storage_status(): ?array
{
    $connected = trim((string) ((yd_read_token() ?? [])['access_token'] ?? '')) !== '';
    if (!$connected) {
        return null;
    }

    $cachePath = yd_yandex_storage_cache_path();
    $cache = is_file($cachePath) ? json_decode((string) file_get_contents($cachePath), true) : null;
    $measuredAt = is_array($cache) ? strtotime((string) ($cache['measuredAt'] ?? '')) : false;
    if ($measuredAt !== false && (time() - $measuredAt) <= 120) {
        return $cache;
    }

    try {
        $disk = yd_disk_api('', ['fields' => 'total_space,used_space,trash_size']);
        $total = max(0, (int) ($disk['total_space'] ?? 0));
        $used = max(0, (int) ($disk['used_space'] ?? 0));
        $status = [
            'totalBytes' => $total,
            'usedBytes' => $used,
            'freeBytes' => max(0, $total - $used),
            'trashBytes' => max(0, (int) ($disk['trash_size'] ?? 0)),
            'measuredAt' => la_now(),
        ];
        $encoded = json_encode($status, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($encoded)) {
            file_put_contents($cachePath, $encoded, LOCK_EX);
            @chmod($cachePath, 0600);
        }
        return $status;
    } catch (Throwable $error) {
        return is_array($cache) ? $cache : null;
    }
}

function yd_measure_directory_usage(string $root): ?int
{
    $root = rtrim($root, '/');
    if ($root === '' || !is_dir($root)) {
        return null;
    }

    if (function_exists('exec')) {
        // Hosting quotas are based on allocated disk blocks, not apparent file
        // length. This matters for sparse originals such as some TIFF files.
        $commands = [
            ['/usr/bin/du -sB1 -- ' . escapeshellarg($root) . ' 2>/dev/null', 1],
            ['/usr/bin/du -sk -- ' . escapeshellarg($root) . ' 2>/dev/null', 1024],
        ];
        foreach ($commands as [$command, $multiplier]) {
            $output = [];
            $status = 1;
            @exec($command, $output, $status);
            if ($status === 0 && isset($output[0]) && preg_match('/^\s*(\d+)/', (string) $output[0], $match)) {
                return (int) $match[1] * $multiplier;
            }
        }
    }

    try {
        $bytes = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && !$file->isLink()) {
                $bytes += $file->getSize();
            }
        }
        return $bytes;
    } catch (Throwable $error) {
        return null;
    }
}

function yd_read_storage_cache(): ?array
{
    $path = yd_storage_cache_path();
    if (!is_file($path)) {
        return null;
    }
    $cache = json_decode((string) file_get_contents($path), true);
    return is_array($cache) && isset($cache['usedBytes'], $cache['measuredAt']) ? $cache : null;
}

function yd_refresh_storage_usage(): ?array
{
    $config = yd_config();
    $root = rtrim((string) ($config['hosting_usage_root'] ?? ''), '/');
    $limit = (int) ($config['hosting_quota_bytes'] ?? 0);
    if ($root === '' || $limit < 1) {
        return null;
    }

    $used = yd_measure_directory_usage($root);
    if ($used === null) {
        return null;
    }
    $cache = [
        'usedBytes' => max(0, $used),
        'measuredAt' => la_now(),
        'source' => 'ispmanager-account-quota',
    ];
    $encoded = json_encode($cache, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($encoded) || file_put_contents(yd_storage_cache_path(), $encoded, LOCK_EX) === false) {
        return null;
    }
    @chmod(yd_storage_cache_path(), 0600);
    return $cache;
}

function yd_storage_status(bool $refresh = false): array
{
    $config = yd_config();
    $limit = max(0, (int) ($config['hosting_quota_bytes'] ?? 0));
    $cache = yd_read_storage_cache();
    $measuredAt = is_array($cache) ? strtotime((string) ($cache['measuredAt'] ?? '')) : false;
    $stale = $measuredAt === false || (time() - $measuredAt) > 180;
    if ($refresh || $stale) {
        $measured = yd_refresh_storage_usage();
        if (is_array($measured)) {
            $cache = $measured;
            $measuredAt = strtotime((string) ($cache['measuredAt'] ?? ''));
            $stale = $measuredAt === false || (time() - $measuredAt) > 180;
        }
    }

    $used = is_array($cache) ? max(0, (int) ($cache['usedBytes'] ?? 0)) : 0;
    $free = $limit > 0 ? max(0, $limit - $used) : 0;
    $reserve = $limit > 0 ? (int) ceil($limit * 0.15) : 0;
    return [
        'limitBytes' => $limit,
        'totalBytes' => $limit,
        'usedBytes' => $used,
        'freeBytes' => $free,
        'reserveBytes' => $reserve,
        'usedPercent' => $limit > 0 ? round(min(100, ($used / $limit) * 100), 1) : null,
        'freePercent' => $limit > 0 ? round(max(0, ($free / $limit) * 100), 1) : null,
        'measuredAt' => is_array($cache) ? (string) ($cache['measuredAt'] ?? '') : '',
        'source' => is_array($cache) ? (string) ($cache['source'] ?? 'ispmanager-account-quota') : 'ispmanager-account-quota',
        'stale' => $stale,
        'safe' => $limit > 0 && is_array($cache) && !$stale && $free > $reserve,
    ];
}

function yd_assert_storage(int $sourceBytes, bool $sourceAlreadyStored = false, bool $refresh = false): void
{
    $storage = yd_storage_status($refresh);
    $expectedSourceBytes = $sourceBytes > 0 ? $sourceBytes : 200 * 1024 * 1024;
    $workingHeadroom = max(
        12 * 1024 * 1024,
        ($sourceAlreadyStored ? 0 : $expectedSourceBytes) + 7 * 1024 * 1024
    );
    if (!$storage['safe'] || ((int) $storage['freeBytes'] - $workingHeadroom) < (int) $storage['reserveBytes']) {
        throw new RuntimeException('Import paused: hosting storage could not be verified or is below the 15% safety reserve.');
    }
}

function yd_import_lock_path(): string
{
    return la_data_dir() . '/yandex-import.lock';
}

function yd_enqueue_lock_path(): string
{
    return la_data_dir() . '/photo-enqueue.lock';
}

function yd_acquire_enqueue_lock()
{
    $lock = fopen(yd_enqueue_lock_path(), 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) {
            fclose($lock);
        }
        throw new RuntimeException('Could not lock the photo import queue.');
    }
    @chmod(yd_enqueue_lock_path(), 0640);
    return $lock;
}

function yd_release_lock($lock): void
{
    if (is_resource($lock)) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/**
 * Apply a short store mutation and retry only optimistic-concurrency clashes.
 * The callback mutates $data by reference and returns changed/value metadata.
 */
function yd_mutate_store(callable $mutator, int $maxAttempts = 5)
{
    $lastConflict = null;
    for ($attempt = 0; $attempt < max(1, $maxAttempts); $attempt++) {
        $data = la_read_store();
        $mutation = $mutator($data);
        if (!is_array($mutation) || !array_key_exists('changed', $mutation)) {
            throw new RuntimeException('Invalid photo import store mutation.');
        }
        if (!$mutation['changed']) {
            return $mutation['value'] ?? null;
        }
        try {
            la_write_store($data);
            return $mutation['value'] ?? null;
        } catch (LaStoreConflictException $error) {
            $lastConflict = $error;
        }
    }
    throw $lastConflict ?? new LaStoreConflictException('The content store changed. Retry the action.');
}

function yd_gallery_upload_error(int $error): string
{
    return match ($error) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'A selected image exceeds the server upload limit.',
        UPLOAD_ERR_PARTIAL => 'A selected image was only partially uploaded. Try again.',
        UPLOAD_ERR_NO_FILE => 'A selected file could not be read.',
        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'The server could not receive a selected image.',
        default => 'A selected image could not be uploaded.',
    };
}

/**
 * Move browser-selected images into private temporary storage and enqueue them.
 * Derivatives are created later by the same persistent worker used by Disk imports.
 */
function yd_queue_gallery_uploads(array $files, string $targetC = ''): array
{
    if ($targetC !== '' && !in_array($targetC, la_c_ids(), true)) {
        throw new RuntimeException('Unknown C-page upload target.');
    }
    if (empty($files['name']) || !isset($files['tmp_name'], $files['error'])) {
        throw new RuntimeException('Choose one or more JPEG, PNG, or TIFF images.');
    }

    $names = is_array($files['name']) ? array_values($files['name']) : [$files['name']];
    $temporaryPaths = is_array($files['tmp_name']) ? array_values($files['tmp_name']) : [$files['tmp_name']];
    $errors = is_array($files['error']) ? array_values($files['error']) : [$files['error']];
    $sizes = is_array($files['size'] ?? null) ? array_values($files['size']) : [($files['size'] ?? 0)];
    $count = count($names);
    if ($count < 1) {
        throw new RuntimeException('Choose one or more JPEG, PNG, or TIFF images.');
    }
    if ($count > 30) {
        throw new RuntimeException('Upload no more than 30 images at once.');
    }

    $pending = [];
    $totalBytes = 0;
    for ($index = 0; $index < $count; $index++) {
        $name = trim((string) ($names[$index] ?? ''));
        $temporary = (string) ($temporaryPaths[$index] ?? '');
        $error = (int) ($errors[$index] ?? UPLOAD_ERR_NO_FILE);
        $bytes = max(0, (int) ($sizes[$index] ?? 0));
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException(yd_gallery_upload_error($error));
        }
        if ($temporary === '' || !is_uploaded_file($temporary)) {
            throw new RuntimeException('A selected image could not be verified as an upload.');
        }
        if ($bytes < 1 || $bytes > 200 * 1024 * 1024) {
            throw new RuntimeException('Each image must be no larger than 200 MB.');
        }
        $info = la_photo_source_info($temporary);
        la_assert_photo_decoder_available((string) $info['mime']);

        $pending[] = [
            'name' => $name !== '' ? basename($name) : 'photo.jpg',
            'temporary' => $temporary,
            'size' => $bytes,
            'sourceMime' => (string) $info['mime'],
        ];
        $totalBytes += $bytes;
    }

    $lock = yd_acquire_enqueue_lock();
    $moved = [];
    $jobs = [];
    try {
        // Reserve every original plus the desktop and mobile JPEG outputs.
        // The forced refresh and short enqueue lock make sequential phone
        // uploads account for files staged by the preceding request.
        yd_assert_storage(
            $totalBytes + max(0, count($pending) - 1) * 7 * 1024 * 1024,
            false,
            true
        );
        foreach ($pending as $file) {
            $id = 'gallery-' . la_uuid();
            $temporaryStoredName = $id . '.source';
            $target = la_import_temp_dir() . '/' . $temporaryStoredName;
            if (!move_uploaded_file((string) $file['temporary'], $target)) {
                throw new RuntimeException('The server could not store a selected image.');
            }
            @chmod($target, 0640);
            $moved[] = $target;
            $job = [
                'id' => $id,
                'sourceType' => 'gallery',
                'name' => (string) $file['name'],
                'path' => '',
                'size' => (int) $file['size'],
                'sourceMime' => (string) $file['sourceMime'],
                'temporaryStoredName' => $temporaryStoredName,
                'status' => 'Queued',
                'clientId' => '',
                'clientName' => '',
                'targetC' => $targetC,
                'createdAt' => la_now(),
                'updatedAt' => la_now(),
            ];
            $jobs[] = $job;
        }
        yd_mutate_store(static function (array &$data) use ($jobs): array {
            foreach ($jobs as $job) {
                $data['yandexImports'][] = $job;
            }
            return ['changed' => count($jobs) > 0, 'value' => count($jobs)];
        });
    } catch (Throwable $error) {
        foreach ($moved as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        throw $error;
    } finally {
        yd_release_lock($lock);
    }

    return ['queued' => count($jobs)];
}

function yd_queue_jobs(array $items, string $clientId = ''): array
{
    $lock = yd_acquire_enqueue_lock();
    try {
        return yd_mutate_store(static function (array &$data) use ($items, $clientId): array {
            $clientName = '';
            if ($clientId !== '') {
                foreach (($data['clients'] ?? []) as $client) {
                    if (($client['id'] ?? '') === $clientId) {
                        $clientName = (string) ($client['name'] ?? '');
                        break;
                    }
                }
                if ($clientName === '') {
                    throw new RuntimeException('Selected client no longer exists.');
                }
            }

            $shotIds = [];
            foreach (($data['shots'] ?? []) as $shot) {
                $shotIds[(string) ($shot['id'] ?? '')] = true;
            }
            $jobs = [];
            $skipped = 0;
            foreach ($items as $item) {
                if (!is_array($item) || !yd_is_supported_photo($item) || empty($item['path'])) {
                    continue;
                }
                $entry = [
                    'name' => (string) ($item['name'] ?? basename((string) $item['path'])),
                    'path' => yd_path((string) $item['path']),
                    'resourceId' => (string) ($item['resourceId'] ?? ''),
                    'size' => (int) ($item['size'] ?? 0),
                    'md5' => (string) ($item['md5'] ?? ''),
                    'modified' => (string) ($item['modified'] ?? ''),
                    'sourceMime' => la_normalize_photo_mime((string) ($item['sourceMime'] ?? ($item['mime_type'] ?? ''))),
                ];
                if (yd_existing_shot($data, $entry) !== null) {
                    $skipped++;
                    continue;
                }
                $alreadyQueued = false;
                foreach (($data['yandexImports'] ?? []) as $job) {
                    if (($job['path'] ?? '') !== $entry['path']) {
                        continue;
                    }
                    $status = (string) ($job['status'] ?? 'Queued');
                    if ($status === 'Error') {
                        continue;
                    }
                    if ($status === 'Ready') {
                        $readyShotId = (string) ($job['shotId'] ?? '');
                        if ($readyShotId === '' || !isset($shotIds[$readyShotId])) {
                            continue;
                        }
                    }
                    $alreadyQueued = true;
                    break;
                }
                if ($alreadyQueued) {
                    $skipped++;
                    continue;
                }
                $job = array_merge($entry, [
                    'id' => 'yd-' . la_uuid(),
                    'sourceType' => 'yandex',
                    'status' => 'Queued',
                    'clientId' => $clientId,
                    'clientName' => $clientName,
                    'createdAt' => la_now(),
                    'updatedAt' => la_now(),
                ]);
                $data['yandexImports'][] = $job;
                $jobs[] = $job;
            }
            $result = ['queued' => count($jobs), 'skipped' => $skipped];
            return ['changed' => count($jobs) > 0, 'value' => $result];
        });
    } finally {
        yd_release_lock($lock);
    }
}

function yd_safe_filename(string $name): string
{
    $safe = preg_replace('/[^a-zA-Z0-9._-]+/', '-', basename($name)) ?: 'photo.jpg';
    $safe = trim($safe, '.-');
    return substr($safe !== '' ? $safe : 'photo.jpg', 0, 160);
}

function yd_job_paths(array $job): array
{
    $shotId = (string) ($job['shotId'] ?? '');
    $stagedName = (string) ($job['stagedName'] ?? ($job['temporaryStoredName'] ?? ''));
    $originalStoredName = (string) ($job['originalStoredName'] ?? '');
    if ($shotId === '' || basename($shotId) !== $shotId) {
        throw new RuntimeException('Photo import work metadata is invalid.');
    }
    if ($stagedName !== '' && basename($stagedName) !== $stagedName) {
        throw new RuntimeException('Photo import staging metadata is invalid.');
    }
    if ($originalStoredName === '' || basename($originalStoredName) !== $originalStoredName) {
        throw new RuntimeException('Photo import original metadata is invalid.');
    }
    $baseName = $shotId . '.jpg';
    return [
        'staged' => $stagedName !== '' ? la_import_temp_dir() . '/' . $stagedName : '',
        'original' => la_originals_dir() . '/' . $originalStoredName,
        'desktop' => la_derivatives_dir() . '/desktop-' . $baseName,
        'mobile' => la_derivatives_dir() . '/mobile-' . $baseName,
        'thumb' => la_derivatives_dir() . '/thumb-' . $baseName,
    ];
}

function yd_cleanup_job_files(array $job): void
{
    $paths = [];
    try {
        $paths = array_values(yd_job_paths($job));
    } catch (Throwable $error) {
        // Fall through to the legacy staging names below. Unsafe names are
        // deliberately ignored instead of being joined to a private path.
    }
    foreach (['stagedName', 'temporaryStoredName'] as $key) {
        $name = (string) ($job[$key] ?? '');
        if ($name !== '' && basename($name) === $name) {
            $paths[] = la_import_temp_dir() . '/' . $name;
        }
    }
    $jobId = (string) ($job['id'] ?? '');
    if ($jobId !== '' && basename($jobId) === $jobId) {
        $paths[] = la_import_temp_dir() . '/' . $jobId . '.download';
    }
    foreach (array_unique(array_filter($paths)) as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

function yd_update_job(string $jobId, string $status, array $extra = []): array
{
    $updated = yd_mutate_store(static function (array &$data) use ($jobId, $status, $extra): array {
        foreach ($data['yandexImports'] as &$job) {
            if (!is_array($job) || (string) ($job['id'] ?? '') !== $jobId) {
                continue;
            }
            $now = la_now();
            $job = array_merge($job, $extra, [
                'status' => $status,
                'updatedAt' => $now,
            ]);
            if ($status === 'Queued' || in_array($status, ['Ready', 'Error'], true)) {
                unset($job['leaseAt']);
            } else {
                $job['leaseAt'] = $now;
            }
            $value = $job;
            unset($job);
            return ['changed' => true, 'value' => $value];
        }
        unset($job);
        return ['changed' => false, 'value' => null];
    });
    if (!is_array($updated)) {
        throw new RuntimeException('Photo import job no longer exists.');
    }
    return $updated;
}

function yd_finish_job_cleanup(array $job): void
{
    yd_cleanup_job_files($job);
    yd_update_job((string) ($job['id'] ?? ''), 'Error', ['cleanupPending' => false]);
}

function yd_cleanup_pending_jobs(): void
{
    $jobs = la_read_store()['yandexImports'] ?? [];
    foreach ($jobs as $job) {
        if (!is_array($job) || ($job['status'] ?? '') !== 'Error' || empty($job['cleanupPending'])) {
            continue;
        }
        yd_finish_job_cleanup($job);
    }
}

function yd_claim_next_job(): ?array
{
    $result = yd_mutate_store(static function (array &$data): array {
        $now = time();
        $nowString = la_now();
        $cleanup = [];
        $claimed = null;
        $changed = false;
        foreach ($data['yandexImports'] as &$job) {
            if (!is_array($job)) {
                continue;
            }
            $status = (string) ($job['status'] ?? 'Queued');
            if (in_array($status, ['Ready', 'Error'], true)) {
                continue;
            }
            $queued = $status === 'Queued';
            $leaseValue = (string) ($job['leaseAt'] ?? ($job['updatedAt'] ?? ''));
            $leaseTime = $leaseValue !== '' ? strtotime($leaseValue) : false;
            $stale = !$queued && ($leaseTime === false || $leaseTime <= ($now - 15 * 60));
            if (!$queued && !$stale) {
                continue;
            }
            $attempts = max(0, (int) ($job['attempts'] ?? 0));
            $interruptions = max(0, (int) ($job['interruptions'] ?? 0));
            if ($stale) {
                $interruptions++;
            }
            if ($stale && $interruptions >= 3) {
                $job['status'] = 'Error';
                $job['error'] = 'Import stopped after three interrupted processing attempts.';
                $job['interruptions'] = $interruptions;
                $job['cleanupPending'] = true;
                $job['finishedAt'] = $nowString;
                $job['updatedAt'] = $nowString;
                unset($job['leaseAt']);
                $cleanup[] = $job;
                $changed = true;
                continue;
            }

            $sourceType = (string) ($job['sourceType'] ?? 'yandex');
            $shotId = trim((string) ($job['shotId'] ?? '')) ?: la_uuid();
            $stagedName = (string) ($job['stagedName'] ?? '');
            if ($stagedName === '') {
                if ($sourceType === 'gallery') {
                    $stagedName = (string) ($job['temporaryStoredName'] ?? '');
                } else {
                    $legacyName = (string) ($job['id'] ?? '') . '.download';
                    $legacyJpegName = (string) ($job['id'] ?? '') . '.jpg';
                    if (is_file(la_import_temp_dir() . '/' . $legacyName)) {
                        $stagedName = $legacyName;
                    } elseif (is_file(la_import_temp_dir() . '/' . $legacyJpegName)) {
                        $stagedName = $legacyJpegName;
                    } else {
                        $stagedName = (string) ($job['id'] ?? 'yd-import') . '.source';
                    }
                }
            }
            $originalStoredName = trim((string) ($job['originalStoredName'] ?? ''));
            if ($originalStoredName === '') {
                $originalStoredName = $shotId . '-' . yd_safe_filename((string) ($job['name'] ?? 'photo.jpg'));
            }
            $job = array_merge($job, [
                'sourceType' => $sourceType,
                'shotId' => $shotId,
                'stagedName' => $stagedName,
                'originalStoredName' => $originalStoredName,
                'status' => 'Processing',
                'attempts' => $attempts + 1,
                'interruptions' => $interruptions,
                'leaseAt' => $nowString,
                'updatedAt' => $nowString,
                'error' => '',
                'cleanupPending' => false,
            ]);
            $claimed = $job;
            $changed = true;
            break;
        }
        unset($job);
        return [
            'changed' => $changed,
            'value' => ['job' => $claimed, 'cleanup' => $cleanup],
        ];
    });
    if (!is_array($result)) {
        return null;
    }
    foreach (($result['cleanup'] ?? []) as $job) {
        if (is_array($job)) {
            yd_finish_job_cleanup($job);
        }
    }
    return is_array($result['job'] ?? null) ? $result['job'] : null;
}

function yd_make_shot_from_original(array $job, string $sourcePath): array
{
    $paths = yd_job_paths($job);
    try {
        yd_update_job((string) $job['id'], 'Creating desktop');
        $desktop = la_create_bounded_jpeg_derivative($sourcePath, $paths['desktop'], 4600, 5_000_000);
        yd_update_job((string) $job['id'], 'Creating mobile');
        $mobile = la_create_bounded_jpeg_derivative($sourcePath, $paths['mobile'], 1600, 1_000_000);
    } catch (Throwable $error) {
        foreach ([$paths['desktop'], $paths['mobile'], $paths['thumb']] as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        throw $error;
    }

    $id = (string) $job['shotId'];
    $baseName = $id . '.jpg';
    $mobileUrl = la_public_path('/uploads/derivatives/mobile-' . $baseName);
    $shot = [
        'id' => $id,
        'filename' => (string) ($job['name'] ?? 'photo.jpg'),
        'originalStoredName' => (string) $job['originalStoredName'],
        'width' => $desktop['width'],
        'height' => $desktop['height'],
        'desktopBytes' => $desktop['bytes'],
        'mobileBytes' => $mobile['bytes'],
        'originalBytes' => (int) filesize($sourcePath),
        'uploadedAt' => la_now(),
        'unusedSince' => la_now(),
        'clientId' => (string) ($job['clientId'] ?? ''),
        'clientName' => (string) ($job['clientName'] ?? ''),
        'imageUrl' => la_public_path('/uploads/derivatives/desktop-' . $baseName),
        'mobileUrl' => $mobileUrl,
        'thumbUrl' => $mobileUrl,
    ];
    if (($job['sourceType'] ?? 'yandex') === 'gallery') {
        $shot['sourceType'] = 'gallery';
    } else {
        $shot['sourceYandex'] = [
            'resourceId' => (string) ($job['resourceId'] ?? ''),
            'path' => (string) ($job['path'] ?? ''),
            'md5' => (string) ($job['md5'] ?? ''),
            'modified' => (string) ($job['modified'] ?? ''),
        ];
    }
    return $shot;
}

function yd_finalize_job(string $jobId, array $shot): void
{
    $result = yd_mutate_store(static function (array &$data) use ($jobId, $shot): array {
        $jobIndex = null;
        foreach ($data['yandexImports'] as $index => $job) {
            if (is_array($job) && (string) ($job['id'] ?? '') === $jobId) {
                $jobIndex = (int) $index;
                break;
            }
        }
        if ($jobIndex === null) {
            return ['changed' => false, 'value' => false];
        }
        $shotExists = false;
        foreach ($data['shots'] as $existingShot) {
            if (is_array($existingShot) && (string) ($existingShot['id'] ?? '') === (string) ($shot['id'] ?? '')) {
                $shotExists = true;
                break;
            }
        }
        if (!$shotExists) {
            array_unshift($data['shots'], $shot);
        }
        $targetC = (string) ($data['yandexImports'][$jobIndex]['targetC'] ?? '');
        if ($targetC !== '' && in_array($targetC, la_c_ids(), true)) {
            foreach ($data['cProfiles'] as &$profile) {
                if ((string) ($profile['id'] ?? '') !== $targetC) {
                    continue;
                }
                $profile['shotIds'] = la_unique_strings(array_merge(
                    is_array($profile['shotIds'] ?? null) ? $profile['shotIds'] : [],
                    [(string) ($shot['id'] ?? '')]
                ));
                break;
            }
            unset($profile);
        }
        $now = la_now();
        $data['yandexImports'][$jobIndex] = array_merge($data['yandexImports'][$jobIndex], [
            'status' => 'Ready',
            'shotId' => (string) ($shot['id'] ?? ''),
            'finishedAt' => $now,
            'updatedAt' => $now,
            'error' => '',
            'cleanupPending' => false,
        ]);
        unset(
            $data['yandexImports'][$jobIndex]['leaseAt'],
            $data['yandexImports'][$jobIndex]['temporaryStoredName'],
            $data['yandexImports'][$jobIndex]['stagedName']
        );
        $data = la_normalize_assignments($data);
        return ['changed' => true, 'value' => true];
    });
    if ($result !== true) {
        throw new RuntimeException('Photo import job no longer exists.');
    }
}

function yd_process_import_queue(int $maxJobs = 1): array
{
    $lock = fopen(yd_import_lock_path(), 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        if (is_resource($lock)) {
            fclose($lock);
        }
        return ['processed' => 0, 'locked' => true];
    }
    @chmod(yd_import_lock_path(), 0640);
    $processed = 0;
    try {
        yd_cleanup_pending_jobs();
        while ($processed < $maxJobs) {
            $job = yd_claim_next_job();
            if ($job === null) {
                break;
            }
            try {
                $paths = yd_job_paths($job);
                $sourceType = (string) ($job['sourceType'] ?? 'yandex');
                $sourceAlreadyStored = is_file($paths['staged']) || is_file($paths['original']);
                yd_assert_storage((int) ($job['size'] ?? 0), $sourceAlreadyStored);

                if (is_file($paths['original'])) {
                    $sourcePath = $paths['original'];
                } elseif ($sourceType === 'gallery') {
                    yd_update_job((string) $job['id'], 'Validating');
                    if ($paths['staged'] === '' || !is_file($paths['staged'])) {
                        throw new RuntimeException('Gallery upload expired before it could be processed.');
                    }
                    $sourcePath = $paths['staged'];
                } else {
                    yd_update_job((string) $job['id'], 'Downloading');
                    if ($paths['staged'] === '') {
                        throw new RuntimeException('Yandex Disk import staging metadata is invalid.');
                    }
                    yd_http_download_to_file(
                        yd_download_href((string) ($job['path'] ?? '')),
                        $paths['staged'],
                        200 * 1024 * 1024
                    );
                    @chmod($paths['staged'], 0640);
                    $sourcePath = $paths['staged'];
                }

                $info = la_photo_source_info($sourcePath);
                la_assert_photo_decoder_available((string) $info['mime']);
                yd_update_job((string) $job['id'], 'Validating', [
                    'sourceMime' => (string) $info['mime'],
                ]);
                $shot = yd_make_shot_from_original($job, $sourcePath);

                if (!is_file($paths['original'])) {
                    if (!rename($sourcePath, $paths['original'])) {
                        throw new RuntimeException('Could not move original into private storage.');
                    }
                    @chmod($paths['original'], 0640);
                }
                yd_finalize_job((string) $job['id'], $shot);
                if ($paths['staged'] !== '' && is_file($paths['staged'])) {
                    @unlink($paths['staged']);
                }
            } catch (Throwable $error) {
                $message = substr($error->getMessage(), 0, 320);
                $retryable = $error instanceof LaStoreConflictException
                    || str_starts_with($message, 'Import paused:');
                try {
                    if ($retryable) {
                        yd_update_job((string) $job['id'], 'Queued', [
                            'error' => $message,
                            'cleanupPending' => false,
                        ]);
                    } else {
                        // Commit the cleanup intent before deleting anything.
                        // If this state update conflicts repeatedly, every file
                        // remains available for stale-lease recovery.
                        $failedJob = yd_update_job((string) $job['id'], 'Error', [
                            'error' => $message,
                            'finishedAt' => la_now(),
                            'cleanupPending' => true,
                        ]);
                        yd_finish_job_cleanup($failedJob);
                    }
                } catch (Throwable $stateError) {
                    throw new RuntimeException(
                        'Photo import files were preserved because recovery state could not be recorded: '
                        . substr($stateError->getMessage(), 0, 220),
                        0,
                        $stateError
                    );
                }
            }
            $processed++;
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    return ['processed' => $processed, 'locked' => false];
}

function yd_import_status(): array
{
    $storedJobs = la_read_store()['yandexImports'] ?? [];
    $storedJobs = array_values(array_filter($storedJobs, 'is_array'));
    $activeJobs = array_values(array_filter($storedJobs, static fn(array $job): bool => !in_array((string) ($job['status'] ?? 'Queued'), ['Ready', 'Error'], true)));
    $terminalJobs = array_values(array_filter($storedJobs, static fn(array $job): bool => in_array((string) ($job['status'] ?? 'Queued'), ['Ready', 'Error'], true)));
    $sortNewest = static fn(array $a, array $b): int => strcmp((string) ($b['updatedAt'] ?? ''), (string) ($a['updatedAt'] ?? ''));
    usort($activeJobs, $sortNewest);
    usort($terminalJobs, $sortNewest);
    $readyCount = count(array_filter($terminalJobs, static fn(array $job): bool => ($job['status'] ?? '') === 'Ready'));
    $jobs = array_map(static function (array $job): array {
        return [
            'id' => (string) ($job['id'] ?? ''),
            'sourceType' => (string) ($job['sourceType'] ?? 'yandex'),
            'name' => (string) ($job['name'] ?? 'Image'),
            'status' => (string) ($job['status'] ?? 'Queued'),
            'clientName' => (string) ($job['clientName'] ?? ''),
            'createdAt' => (string) ($job['createdAt'] ?? ''),
            'updatedAt' => (string) ($job['updatedAt'] ?? ''),
            'finishedAt' => (string) ($job['finishedAt'] ?? ''),
            'error' => (string) ($job['error'] ?? ''),
        ];
    }, array_slice(array_merge($activeJobs, $terminalJobs), 0, 12));
    return [
        'configured' => yd_is_configured(),
        'connected' => trim((string) ((yd_read_token() ?? [])['access_token'] ?? '')) !== '',
        'connectionMode' => 'verification-code',
        'storage' => yd_storage_status(),
        'yandexStorage' => yd_yandex_storage_status(),
        'activeCount' => count($activeJobs),
        'readyCount' => $readyCount,
        'jobs' => $jobs,
    ];
}

function yd_connect_url(): string
{
    if (!yd_is_configured()) {
        throw new RuntimeException('Yandex Disk setup is incomplete.');
    }
    $config = yd_config();
    $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    $_SESSION['yandex_oauth_verifier'] = $verifier;
    $_SESSION['yandex_oauth_started_at'] = time();
    yd_write_pending_oauth($verifier);
    return 'https://oauth.yandex.ru/authorize?' . http_build_query([
        'response_type' => 'code',
        'client_id' => $config['client_id'],
        'redirect_uri' => $config['redirect_uri'],
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
    ], '', '&', PHP_QUERY_RFC3986);
}

function yd_exchange_code_for_token(string $code, string $verifier): void
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL extension is required for Yandex Disk.');
    }
    $config = yd_config();
    $curl = curl_init('https://oauth.yandex.ru/token');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'code_verifier' => $verifier,
        ], '', '&', PHP_QUERY_RFC3986),
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 45,
    ]);
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);
    $token = is_string($body) ? json_decode($body, true) : null;
    if ($status < 200 || $status >= 300 || !is_array($token) || empty($token['access_token'])) {
        $description = is_array($token) ? trim((string) ($token['error_description'] ?? '')) : '';
        throw new RuntimeException($description !== '' ? 'Yandex Disk: ' . $description : 'Yandex Disk did not return an access token' . ($curlError !== '' ? ': ' . $curlError : '.'));
    }
    $expiresIn = max(0, (int) ($token['expires_in'] ?? 0));
    yd_write_token([
        'access_token' => (string) $token['access_token'],
        'refresh_token' => (string) ($token['refresh_token'] ?? ''),
        'expires_in' => $expiresIn,
        'expires_at' => $expiresIn > 0 ? time() + $expiresIn : 0,
        'scope' => (string) ($token['scope'] ?? ''),
        'connectedAt' => la_now(),
    ]);
}

function yd_exchange_verification_code(string $code): void
{
    if (!yd_is_configured()) {
        throw new RuntimeException('Yandex Disk setup is incomplete.');
    }
    $code = trim($code);
    $pending = yd_read_pending_oauth();
    $verifier = (string) ($pending['verifier'] ?? ($_SESSION['yandex_oauth_verifier'] ?? ''));
    $startedAt = (int) ($pending['startedAt'] ?? ($_SESSION['yandex_oauth_started_at'] ?? 0));
    if (!preg_match('/^[A-Za-z0-9_-]{16}$/', $code)) {
        throw new RuntimeException('Paste the 16-character code shown by Yandex.');
    }
    if ($verifier === '' || $startedAt < 1 || (time() - $startedAt) > 600) {
        unset($_SESSION['yandex_oauth_verifier'], $_SESSION['yandex_oauth_started_at']);
        yd_clear_pending_oauth();
        throw new RuntimeException('The Yandex code request expired. Request a new code.');
    }
    yd_exchange_code_for_token($code, $verifier);
    unset($_SESSION['yandex_oauth_verifier'], $_SESSION['yandex_oauth_started_at']);
    yd_clear_pending_oauth();
}

function yd_exchange_authorization_code(string $code, string $state): void
{
    if (!yd_is_configured()) {
        throw new RuntimeException('Yandex Disk setup is incomplete.');
    }
    if (!hash_equals((string) ($_SESSION['yandex_oauth_state'] ?? ''), $state)) {
        throw new RuntimeException('Yandex Disk authorization state did not match.');
    }
    $verifier = (string) ($_SESSION['yandex_oauth_verifier'] ?? '');
    unset($_SESSION['yandex_oauth_state'], $_SESSION['yandex_oauth_verifier']);
    if ($code === '' || $verifier === '') {
        throw new RuntimeException('Yandex Disk authorization was cancelled.');
    }
    yd_exchange_code_for_token($code, $verifier);
}
