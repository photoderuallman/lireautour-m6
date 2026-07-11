<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/bootstrap.php';
auth_require_authenticated_json();
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    auth_require_csrf_json();
}

require __DIR__ . '/lib.php';

$action = (string) ($_GET['action'] ?? '');

if ($action === '') {
    la_error('Missing API action.', 404);
}

function la_admin_state(array $data): array
{
    $state = la_public_state($data);
    $userId = auth_current_user_id();
    $credentials = $userId ? auth_active_credentials($userId) : [];
    $currentCredentialId = (string) ($_SESSION['auth_credential_id'] ?? '');
    $passkeys = [];
    foreach ($credentials as $credential) {
        $passkeys[] = [
            'id' => (int) ($credential['id'] ?? 0),
            'deviceLabel' => auth_clean_label((string) ($credential['device_label'] ?? '')),
            'createdAt' => (string) ($credential['created_at'] ?? ''),
            'lastUsedAt' => !empty($credential['last_used_at']) ? (string) $credential['last_used_at'] : null,
            'current' => $currentCredentialId !== '' && hash_equals((string) ($credential['credential_id'] ?? ''), $currentCredentialId),
        ];
    }
    $state['passkeys'] = [
        'items' => $passkeys,
        'activeCount' => count($passkeys),
        'canRevoke' => count($passkeys) > 1,
    ];
    $state['session'] = [
        'identity' => auth_current_identity(),
    ];
    return $state;
}

function la_preview_error_message(Throwable $error): string
{
    $message = trim($error->getMessage());
    if ($message === '') {
        return 'Preview sync failed. Try again.';
    }
    return substr($message, 0, 320);
}

function la_preview_mark_sync_error(array $data, string $id, Throwable $error): array
{
    $index = la_preview_index($data, $id);
    if ($index === null) {
        return $data;
    }
    $preview = la_normalize_preview($data['previews'][$index]);
    $preview['syncStatus'] = 'error';
    $preview['syncError'] = la_preview_error_message($error);
    $preview['updatedAt'] = la_now();
    $data['previews'][$index] = $preview;
    return $data;
}

function la_input_datetime($value, string $field): string
{
    $value = trim((string) $value);
    if ($value === '') {
        la_error($field . ' is required.');
    }
    try {
        return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM);
    } catch (Throwable $error) {
        la_error($field . ' must be a valid date and time.');
    }
    return '';
}

if ($action === 'state') {
    $data = la_read_store();
    $data = la_update_pitch_reviews(la_normalize_assignments($data));
    la_write_store($data);
    la_json(la_admin_state($data));
}

if ($action === 'save-c') {
    $input = la_read_json_body();
    $id = (string) ($input['id'] ?? '');

    if (!in_array($id, la_c_ids(), true)) {
        la_error('Unknown C profile.');
    }

    $data = la_read_store();
    $saved = null;

    foreach ($data['cProfiles'] as &$profile) {
        if (($profile['id'] ?? '') === $id) {
            $profile['id'] = $id;
            $profile['label'] = strtoupper($id);
            $profile['topic'] = trim((string) ($input['topic'] ?? ($profile['topic'] ?? '')));
            $profile['published'] = (bool) ($input['published'] ?? false);
            $profile['description'] = (string) ($input['description'] ?? '');
            $profile['featuredClientIds'] = array_slice(la_unique_strings($input['featuredClientIds'] ?? []), 0, 5);
            $profile['shotIds'] = la_unique_strings($input['shotIds'] ?? []);
            unset($profile['vibe'], $profile['bottomText']);
            $saved = $profile;
            break;
        }
    }
    unset($profile);

    if (!$saved) {
        la_error('Unknown C profile.', 404);
    }

    $data = la_normalize_assignments($data);
    la_write_store($data);
    la_json($saved);
}

if ($action === 'create-pitch') {
    $input = la_read_json_body();
    $parentC = (string) ($input['parentC'] ?? '');
    $slug = la_slug((string) ($input['slug'] ?? ''));

    if (!in_array($parentC, la_c_ids(), true)) {
        la_error('A pitch must be created from C1-C5.');
    }
    if ($slug === '') {
        la_error('The pitch address can use letters, numbers, and hyphens.');
    }

    $data = la_read_store();
    foreach ($data['pitches'] as $pitch) {
        if (($pitch['parentC'] ?? '') === $parentC && ($pitch['slug'] ?? '') === $slug) {
            la_error('This pitch address already exists under the selected C.', 409);
        }
    }

    $pitch = la_make_pitch($parentC, $slug, $data);
    array_unshift($data['pitches'], $pitch);
    la_write_store($data);
    la_json($pitch);
}

if ($action === 'save-pitch') {
    $input = la_read_json_body();
    $id = (string) ($input['id'] ?? '');
    $data = la_read_store();
    $saved = null;

    foreach ($data['pitches'] as &$pitch) {
        if (($pitch['id'] ?? '') === $id) {
            $pitch['topic'] = trim((string) ($input['topic'] ?? ($pitch['topic'] ?? '')));
            $pitch['published'] = (bool) ($input['published'] ?? false);
            $pitch['allowLireautourRootLink'] = (bool) ($input['allowLireautourRootLink'] ?? false);
            $pitch['allowCRootLink'] = (bool) ($input['allowCRootLink'] ?? false);
            $pitch['description'] = (string) ($input['description'] ?? '');
            $pitch['featuredClientIds'] = array_slice(la_unique_strings($input['featuredClientIds'] ?? []), 0, 5);
            $pitch['shotIds'] = la_unique_strings($input['shotIds'] ?? []);
            unset($pitch['contextNote'], $pitch['bottomText'], $pitch['internalTitle']);
            $saved = $pitch;
            break;
        }
    }
    unset($pitch);

    if (!$saved) {
        la_error('Unknown pitch.', 404);
    }

    $data = la_normalize_assignments($data);
    la_write_store($data);
    la_json($saved);
}

if ($action === 'review-pitch') {
    $input = la_read_json_body();
    $id = (string) ($input['id'] ?? '');
    $reviewAction = (string) ($input['reviewAction'] ?? '');
    $data = la_read_store();
    $index = null;

    foreach ($data['pitches'] as $i => $pitch) {
        if (($pitch['id'] ?? '') === $id) {
            $index = $i;
            break;
        }
    }

    if ($index === null) {
        la_error('Unknown pitch.', 404);
    }

    if ($reviewAction === 'delete') {
        array_splice($data['pitches'], $index, 1);
    } elseif ($reviewAction === 'disable') {
        $data['pitches'][$index]['published'] = false;
        $data['pitches'][$index]['needsReview'] = false;
        $data['pitches'][$index]['nextReviewAt'] = la_add_days(la_now(), 21);
    } elseif ($reviewAction === 'keep') {
        $data['pitches'][$index]['needsReview'] = false;
        $data['pitches'][$index]['nextReviewAt'] = la_add_days(la_now(), 21);
    } else {
        la_error('Review action must be keep, disable, or delete.');
    }

    $data = la_normalize_assignments($data);
    la_write_store($data);
    la_json(la_admin_state($data));
}

if ($action === 'delete-pitch') {
    $input = la_read_json_body();
    $id = (string) ($input['id'] ?? '');
    $data = la_read_store();
    $before = count($data['pitches']);

    $data['pitches'] = array_values(array_filter($data['pitches'], static function (array $pitch) use ($id): bool {
        return ($pitch['id'] ?? '') !== $id;
    }));

    if (count($data['pitches']) === $before) {
        la_error('Unknown pitch.', 404);
    }

    $data = la_normalize_assignments($data);
    la_write_store($data);
    la_json(la_admin_state($data));
}

if ($action === 'create-preview') {
    auth_require_method('POST');
    $input = la_read_json_body();
    $clientName = trim((string) ($input['clientName'] ?? ''));
    $folderUrl = trim((string) ($input['folderUrl'] ?? ($input['sourceYandexUrl'] ?? '')));

    if ($clientName === '') {
        la_error('Client name is required.');
    }
    $clientNameLength = function_exists('mb_strlen') ? mb_strlen($clientName, 'UTF-8') : strlen($clientName);
    if ($clientNameLength > 160) {
        la_error('Client name is too long.');
    }
    if (!la_is_yandex_public_url($folderUrl)) {
        la_error('Enter a valid public Yandex Disk folder link.');
    }

    $data = la_read_store();
    do {
        $token = la_preview_token();
        $tokenExists = false;
        foreach ($data['previews'] as $existingPreview) {
            if (($existingPreview['token'] ?? '') === $token) {
                $tokenExists = true;
                break;
            }
        }
    } while ($tokenExists);

    $now = la_now();
    $preview = la_normalize_preview([
        'id' => la_uuid(),
        'clientName' => $clientName,
        'token' => $token,
        'sourceYandexUrl' => $folderUrl,
        'shotIds' => [],
        'createdAt' => $now,
        'updatedAt' => $now,
        'expiresAt' => la_add_days($now, 30),
        'published' => true,
        'revoked' => false,
        'revokedAt' => null,
        'watermarkLabel' => 'LIREAUTOURDUMONDE',
        'allowDownload' => false,
        'syncStatus' => 'pending',
        'syncError' => '',
        'lastSyncedAt' => null,
        'sourceItems' => [],
    ]);
    array_unshift($data['previews'], $preview);
    la_write_store($data);

    try {
        $data = la_sync_preview_data($data, (string) $preview['id']);
    } catch (Throwable $error) {
        $data = la_preview_mark_sync_error($data, (string) $preview['id'], $error);
    }
    la_write_store($data);

    $index = la_preview_index($data, (string) $preview['id']);
    la_json(la_public_preview($data['previews'][$index ?? 0]), 201);
}

if ($action === 'save-preview') {
    auth_require_method('POST');
    $input = la_read_json_body();
    $id = (string) ($input['id'] ?? '');
    $data = la_read_store();
    $index = la_preview_index($data, $id);
    if ($index === null) {
        la_error('Unknown preview.', 404);
    }

    $preview = la_normalize_preview($data['previews'][$index]);
    $oldWatermark = (string) $preview['watermarkLabel'];
    $oldSource = (string) $preview['sourceYandexUrl'];

    if (array_key_exists('clientName', $input)) {
        $clientName = trim((string) $input['clientName']);
        if ($clientName === '') {
            la_error('Client name is required.');
        }
        $clientNameLength = function_exists('mb_strlen') ? mb_strlen($clientName, 'UTF-8') : strlen($clientName);
        if ($clientNameLength > 160) {
            la_error('Client name is too long.');
        }
        $preview['clientName'] = $clientName;
    }
    if (array_key_exists('folderUrl', $input) || array_key_exists('sourceYandexUrl', $input)) {
        $folderUrl = trim((string) ($input['folderUrl'] ?? $input['sourceYandexUrl']));
        if (!la_is_yandex_public_url($folderUrl)) {
            la_error('Enter a valid public Yandex Disk folder link.');
        }
        $preview['sourceYandexUrl'] = $folderUrl;
    }
    if (array_key_exists('expiresAt', $input)) {
        $preview['expiresAt'] = la_input_datetime($input['expiresAt'], 'Expiration');
    }
    if (array_key_exists('published', $input)) {
        $preview['published'] = (bool) $input['published'];
    }
    if (array_key_exists('watermarkLabel', $input)) {
        $preview['watermarkLabel'] = la_preview_watermark_text((string) $input['watermarkLabel']);
    }
    if (array_key_exists('shotIds', $input)) {
        $availableShots = la_shot_map($data['shots'] ?? []);
        $preview['shotIds'] = array_values(array_filter(la_unique_strings($input['shotIds']), static function (string $shotId) use ($availableShots, $id): bool {
            $shot = $availableShots[$shotId] ?? null;
            return is_array($shot) && !empty($shot['protected']) && ($shot['previewId'] ?? '') === $id;
        }));
    }

    if ($oldWatermark !== $preview['watermarkLabel'] || $oldSource !== $preview['sourceYandexUrl']) {
        $preview['syncStatus'] = 'stale';
        $preview['syncError'] = '';
    }
    if ($oldSource !== $preview['sourceYandexUrl']) {
        $preview['sourceItems'] = [];
    }
    $preview['allowDownload'] = false;
    $preview['updatedAt'] = la_now();
    $preview = la_normalize_preview($preview);
    $data['previews'][$index] = $preview;

    foreach ($data['shots'] as &$shot) {
        if (in_array((string) ($shot['id'] ?? ''), $preview['shotIds'], true)) {
            $shot['clientName'] = (string) $preview['clientName'];
        }
    }
    unset($shot);

    $data = la_normalize_assignments($data);
    la_write_store($data);
    la_json(la_public_preview($data['previews'][$index]));
}

if ($action === 'revoke-preview') {
    auth_require_method('POST');
    $input = la_read_json_body();
    $id = (string) ($input['id'] ?? '');
    $data = la_read_store();
    $index = la_preview_index($data, $id);
    if ($index === null) {
        la_error('Unknown preview.', 404);
    }

    $preview = la_normalize_preview($data['previews'][$index]);
    $preview['revoked'] = true;
    $preview['revokedAt'] = la_now();
    $preview['published'] = false;
    $preview['updatedAt'] = $preview['revokedAt'];
    $data['previews'][$index] = $preview;
    la_write_store($data);
    la_json(la_public_preview($preview));
}

if ($action === 'delete-preview') {
    auth_require_method('POST');
    $input = la_read_json_body();
    $id = (string) ($input['id'] ?? '');
    $data = la_read_store();
    $before = count($data['previews']);
    $data['previews'] = array_values(array_filter($data['previews'], static function (array $preview) use ($id): bool {
        return ($preview['id'] ?? '') !== $id;
    }));
    if (count($data['previews']) === $before) {
        la_error('Unknown preview.', 404);
    }

    $data = la_normalize_assignments($data);
    la_write_store($data);
    la_json(la_admin_state($data));
}

if ($action === 'sync-preview') {
    auth_require_method('POST');
    $input = la_read_json_body();
    $id = (string) ($input['id'] ?? '');
    $data = la_read_store();
    $index = la_preview_index($data, $id);
    if ($index === null) {
        la_error('Unknown preview.', 404);
    }

    try {
        $data = la_sync_preview_data($data, $id);
    } catch (Throwable $error) {
        $data = la_preview_mark_sync_error($data, $id, $error);
    }
    la_write_store($data);
    $index = la_preview_index($data, $id);
    la_json(la_public_preview($data['previews'][$index]));
}

if ($action === 'revoke-passkey') {
    auth_require_method('POST');
    $legacyForm = (string) ($_GET['legacy'] ?? '') === '1';
    $input = $legacyForm ? $_POST : la_read_json_body();
    $id = (int) ($input['id'] ?? 0);
    $userId = auth_current_user_id();
    if ($id < 1 || !$userId) {
        la_error('Unknown passkey.', 404);
    }

    $check = auth_db()->prepare('SELECT id FROM credentials WHERE id = :id AND user_id = :user_id AND revoked_at IS NULL LIMIT 1');
    $check->execute([':id' => $id, ':user_id' => $userId]);
    if (!$check->fetch()) {
        la_error('Unknown passkey.', 404);
    }

    $statement = auth_db()->prepare('
        UPDATE credentials
        SET revoked_at = :revoked_at
        WHERE id = :id
          AND user_id = :target_user
          AND revoked_at IS NULL
          AND (SELECT COUNT(*) FROM credentials WHERE user_id = :count_user AND revoked_at IS NULL) > 1
    ');
    $statement->execute([
        ':revoked_at' => auth_now(),
        ':id' => $id,
        ':target_user' => $userId,
        ':count_user' => $userId,
    ]);
    if ($statement->rowCount() < 1) {
        la_error('The last active passkey cannot be revoked.', 409);
    }

    if ($legacyForm) {
        header('Location: ' . auth_path('/auth/credentials.php'), true, 302);
        exit;
    }

    la_json(la_admin_state(la_read_store()));
}

if ($action === 'add-client') {
    $input = la_read_json_body();
    $name = trim((string) ($input['name'] ?? ''));
    if ($name === '') {
        la_error('Client name required.');
    }

    $data = la_read_store();
    foreach ($data['clients'] as $client) {
        if (la_lower((string) ($client['name'] ?? '')) === la_lower($name)) {
            la_json($client);
        }
    }

    $client = [
        'id' => 'client-' . la_slug($name) . '-' . substr(la_uuid(), 0, 8),
        'name' => $name,
    ];

    $data['clients'][] = $client;
    la_write_store($data);
    la_json($client);
}

if ($action === 'delete-client') {
    $input = la_read_json_body();
    $id = (string) ($input['id'] ?? '');
    if ($id === '') {
        la_error('Client id required.');
    }

    $data = la_read_store();
    $before = count($data['clients']);

    $data['clients'] = array_values(array_filter($data['clients'], static function (array $client) use ($id): bool {
        return ($client['id'] ?? '') !== $id;
    }));

    if (count($data['clients']) === $before) {
        la_error('Unknown client.', 404);
    }

    la_write_store($data);
    la_json(la_admin_state($data));
}

if ($action === 'save-shot-client') {
    $input = la_read_json_body();
    $shotId = (string) ($input['shotId'] ?? '');
    $clientId = (string) ($input['clientId'] ?? '');
    $data = la_read_store();
    $clientName = '';

    if ($clientId !== '') {
        $clientExists = false;
        foreach ($data['clients'] as $client) {
            if (($client['id'] ?? '') === $clientId) {
                $clientExists = true;
                $clientName = (string) ($client['name'] ?? '');
                break;
            }
        }
        if (!$clientExists) {
            la_error('Unknown client.', 404);
        }
    }

    $saved = null;
    foreach ($data['shots'] as &$shot) {
        if (($shot['id'] ?? '') === $shotId) {
            $shot['clientId'] = $clientId;
            $shot['clientName'] = $clientName;
            $saved = $shot;
            break;
        }
    }
    unset($shot);

    if (!$saved) {
        la_error('Unknown shot.', 404);
    }

    la_write_store($data);
    la_json($saved);
}

if ($action === 'search') {
    $input = la_read_json_body();
    $query = la_lower((string) ($input['query'] ?? '') . ' ' . (string) ($input['context'] ?? ''));
    $terms = array_values(array_filter(preg_split('/\s+/u', $query) ?: []));
    $data = la_read_store();

    $scored = [];
    foreach ($data['shots'] as $shot) {
        $haystack = la_lower((string) ($shot['filename'] ?? '') . ' ' . (string) ($shot['id'] ?? '') . ' ' . (string) ($shot['clientName'] ?? ''));
        $score = 0;
        foreach ($terms as $term) {
            if ($term !== '' && strpos($haystack, $term) !== false) {
                $score++;
            }
        }
        $scored[] = ['shot' => $shot, 'score' => $score];
    }

    usort($scored, static function (array $a, array $b): int {
        if ($a['score'] !== $b['score']) {
            return $b['score'] <=> $a['score'];
        }
        return strtotime((string) ($b['shot']['uploadedAt'] ?? '')) <=> strtotime((string) ($a['shot']['uploadedAt'] ?? ''));
    });

    la_json(['shotIds' => array_map(static function (array $item): string {
        return (string) $item['shot']['id'];
    }, $scored)]);
}

if ($action === 'upload') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        la_error('POST required.', 405);
    }
    if (!extension_loaded('gd') || !function_exists('imagecreatefromjpeg')) {
        la_error('PHP GD extension is required for image processing.', 500);
    }

    $files = $_FILES['shots'] ?? null;
    if (!$files || !isset($files['name'])) {
        la_error('No files uploaded.');
    }

    $data = la_read_store();
    $count = is_array($files['name']) ? count($files['name']) : 1;
    $pending = [];
    $accepted = 0;

    for ($i = 0; $i < $count; $i++) {
        $name = is_array($files['name']) ? $files['name'][$i] : $files['name'];
        $tmp = is_array($files['tmp_name']) ? $files['tmp_name'][$i] : $files['tmp_name'];
        $error = is_array($files['error']) ? $files['error'][$i] : $files['error'];

        if ($error !== UPLOAD_ERR_OK) {
            continue;
        }

        $info = getimagesize($tmp);
        if (!$info || ($info['mime'] ?? '') !== 'image/jpeg') {
            la_error('Only JPEG uploads are supported.');
        }

        $pending[] = ['name' => $name, 'tmp' => $tmp];
    }

    foreach ($pending as $file) {
        $name = $file['name'];
        $tmp = $file['tmp'];
        $id = la_uuid();
        $safeName = preg_replace('/[^a-zA-Z0-9._-]+/', '-', basename((string) $name)) ?: 'shot.jpg';
        $originalStoredName = $id . '-' . $safeName;
        $originalPath = la_originals_dir() . '/' . $originalStoredName;

        if (!move_uploaded_file($tmp, $originalPath)) {
            la_error('Failed to store uploaded file.');
        }

        $baseName = $id . '.jpg';
        $largePath = la_derivatives_dir() . '/large-' . $baseName;
        $thumbPath = la_derivatives_dir() . '/thumb-' . $baseName;

        $large = la_create_jpeg_derivative($originalPath, $largePath, 2400, 88);
        la_create_jpeg_derivative($originalPath, $thumbPath, 560, 78);

        array_unshift($data['shots'], [
            'id' => $id,
            'filename' => (string) $name,
            'originalStoredName' => $originalStoredName,
            'width' => $large['width'],
            'height' => $large['height'],
            'uploadedAt' => la_now(),
            'unusedSince' => la_now(),
            'clientId' => '',
            'clientName' => '',
            'imageUrl' => la_public_path('/uploads/derivatives/large-' . $baseName),
            'thumbUrl' => la_public_path('/uploads/derivatives/thumb-' . $baseName),
        ]);

        $accepted++;
    }

    if ($accepted === 0) {
        la_error('No valid JPEG files were uploaded.');
    }

    $data = la_normalize_assignments($data);
    la_write_store($data);
    la_json(la_admin_state($data));
}

if ($action === 'delete-shot') {
    $input = la_read_json_body();
    $id = (string) ($input['id'] ?? '');
    $data = la_read_store();
    $shotToDelete = null;

    foreach ($data['shots'] as $shot) {
        if (($shot['id'] ?? '') === $id) {
            $shotToDelete = $shot;
            break;
        }
    }

    if (!$shotToDelete) {
        la_error('Unknown shot.', 404);
    }

    foreach ($data['cProfiles'] as &$profile) {
        $profile['shotIds'] = array_values(array_filter($profile['shotIds'] ?? [], static function (string $shotId) use ($id): bool {
            return $shotId !== $id;
        }));
    }
    unset($profile);

    foreach ($data['pitches'] as &$pitch) {
        $pitch['shotIds'] = array_values(array_filter($pitch['shotIds'] ?? [], static function (string $shotId) use ($id): bool {
            return $shotId !== $id;
        }));
    }
    unset($pitch);

    foreach ($data['previews'] as &$preview) {
        $preview['shotIds'] = array_values(array_filter($preview['shotIds'] ?? [], static function (string $shotId) use ($id): bool {
            return $shotId !== $id;
        }));
        $preview['sourceItems'] = array_values(array_filter($preview['sourceItems'] ?? [], static function ($sourceItem) use ($id): bool {
            return !is_array($sourceItem) || ($sourceItem['shotId'] ?? '') !== $id;
        }));
        $preview['updatedAt'] = la_now();
        $preview['syncStatus'] = 'stale';
    }
    unset($preview);

    $data['shots'] = array_values(array_filter($data['shots'], static function (array $shot) use ($id): bool {
        return ($shot['id'] ?? '') !== $id;
    }));

    la_delete_files_for_shot($shotToDelete);
    la_write_store($data);
    la_json(la_admin_state($data));
}

if ($action === 'cleanup') {
    $data = la_normalize_assignments(la_read_store());
    $threshold = time() - 14 * 24 * 60 * 60;
    $keep = [];
    $deleted = [];

    foreach ($data['shots'] as $shot) {
        $unusedSince = $shot['unusedSince'] ?? null;
        if (is_string($unusedSince) && strtotime($unusedSince) < $threshold) {
            la_delete_files_for_shot($shot);
            $deleted[] = $shot['id'];
        } else {
            $keep[] = $shot;
        }
    }

    $data['shots'] = $keep;
    la_write_store($data);
    la_json(['deleted' => $deleted]);
}

la_error('Unknown API action.', 404);
