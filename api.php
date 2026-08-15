<?php
declare(strict_types=1);

require_once __DIR__ . '/auth/bootstrap.php';
auth_require_authenticated_json();
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    auth_require_csrf_json();
}

$deploymentConfig = __DIR__ . '/config.deploy.php';
if (is_file($deploymentConfig)) {
    require_once $deploymentConfig;
}
require __DIR__ . '/lib.php';
require __DIR__ . '/yandex.php';

$action = (string) ($_GET['action'] ?? '');

if ($action === '') {
    la_error('Missing API action.', 404);
}

if ($action === 'yandex-thumbnail') {
    try {
        yd_thumbnail_response((string) ($_GET['path'] ?? ''));
    } catch (Throwable $error) {
        la_error($error->getMessage(), 400);
    }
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
    $registration = auth_registration_status();
    $state['passkeys'] = [
        'items' => $passkeys,
        'activeCount' => count($passkeys),
        'canRevoke' => count($passkeys) > 1,
        'registrationOpen' => (bool) ($registration['open'] ?? false),
        'registrationReason' => (string) ($registration['reason'] ?? ''),
    ];
    $state['session'] = [
        'identity' => auth_current_identity(),
    ];
    return $state;
}

function la_dashboard_snapshot(array $data, string $since, string $now): array
{
    $sinceTime = strtotime($since);
    if ($sinceTime === false) {
        $sinceTime = 0;
    }
    $nowTime = strtotime($now) ?: time();
    $newComments = [];
    $checked = [];
    $expired = [];

    foreach (($data['previews'] ?? []) as $storedPreview) {
        $preview = la_normalize_preview(is_array($storedPreview) ? $storedPreview : []);
        $commentCount = 0;
        $latestCommentAt = '';
        foreach (($preview['comments'] ?? []) as $comment) {
            $updatedAt = (string) ($comment['updatedAt'] ?? $comment['createdAt'] ?? '');
            $updatedTime = strtotime($updatedAt);
            if ($updatedTime !== false && $updatedTime > $sinceTime) {
                $commentCount++;
                if ($updatedAt > $latestCommentAt) {
                    $latestCommentAt = $updatedAt;
                }
            }
        }
        if ($commentCount > 0) {
            $newComments[] = [
                'id' => (string) $preview['id'],
                'name' => (string) $preview['clientName'],
                'count' => $commentCount,
                'at' => $latestCommentAt,
            ];
        }

        $visitedAt = (string) ($preview['lastVisitedAt'] ?? '');
        $visitedTime = strtotime($visitedAt);
        if ($visitedTime !== false && $visitedTime > $sinceTime) {
            $checked[] = [
                'id' => (string) $preview['id'],
                'name' => (string) $preview['clientName'],
                'at' => $visitedAt,
            ];
        }

        $expiresAt = (string) ($preview['expiresAt'] ?? '');
        $expiresTime = strtotime($expiresAt);
        $expirationPaused = !empty($preview['expirationPausedAt']);
        if (!$expirationPaused && $expiresTime !== false && $expiresTime <= $nowTime) {
            $expired[] = [
                'id' => (string) $preview['id'],
                'name' => (string) $preview['clientName'],
                'at' => $expiresAt,
            ];
        }
    }

    $newestFirst = static fn(array $a, array $b): int => strcmp((string) ($b['at'] ?? ''), (string) ($a['at'] ?? ''));
    usort($newComments, $newestFirst);
    usort($checked, $newestFirst);
    usort($expired, $newestFirst);

    return [
        'since' => $since,
        'acknowledgedAt' => $now,
        'newComments' => $newComments,
        'checked' => $checked,
        'expired' => $expired,
    ];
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
    la_json(la_admin_state($data));
}

if ($action === 'dashboard-state') {
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $data = la_read_store();
        $data = la_update_pitch_reviews(la_normalize_assignments($data));
        $now = la_now();
        $activity = is_array($data['adminActivity'] ?? null) ? $data['adminActivity'] : [];
        $since = trim((string) ($activity['lastDashboardAt'] ?? '')) ?: '1970-01-01T00:00:00+00:00';
        $dashboard = la_dashboard_snapshot($data, $since, $now);
        $data['adminActivity'] = array_merge($activity, ['lastDashboardAt' => $now]);
        try {
            la_write_store($data);
            $state = la_admin_state($data);
            $state['dashboard'] = $dashboard;
            la_json($state);
        } catch (LaStoreConflictException $error) {
            if ($attempt === 4) {
                la_error('Dashboard activity changed at the same time. Reload once more.', 409);
            }
        }
    }
}

if ($action === 'yandex-status') {
    try {
        la_json(yd_import_status());
    } catch (Throwable $error) {
        la_error($error->getMessage(), 500);
    }
}

if ($action === 'yandex-complete-code') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        la_error('POST required.', 405);
    }
    try {
        $input = la_read_json_body();
        yd_exchange_verification_code((string) ($input['code'] ?? ''));
        la_json(yd_import_status());
    } catch (Throwable $error) {
        la_error($error->getMessage(), 400);
    }
}

if ($action === 'yandex-list') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        la_error('POST required.', 405);
    }
    try {
        $input = la_read_json_body();
        la_json(yd_list((string) ($input['path'] ?? 'disk:/')));
    } catch (Throwable $error) {
        la_error($error->getMessage(), 400);
    }
}

if ($action === 'yandex-import') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        la_error('POST required.', 405);
    }
    try {
        $input = la_read_json_body();
        $items = is_array($input['items'] ?? null) ? $input['items'] : [];
        $folders = is_array($input['folderPaths'] ?? null) ? $input['folderPaths'] : [];
        foreach ($folders as $folder) {
            if (is_string($folder) && $folder !== '') {
                $items = array_merge($items, yd_collect_images($folder));
            }
        }
        $result = yd_queue_jobs($items, (string) ($input['clientId'] ?? ''));
        $result['status'] = yd_import_status();
        la_json($result);
    } catch (Throwable $error) {
        la_error($error->getMessage(), 400);
    }
}

if ($action === 'yandex-disconnect') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        la_error('POST required.', 405);
    }
    yd_disconnect();
    la_json(yd_import_status());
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
            $profile['topic'] = la_default_c_topics()[$id] ?? '';
            $profile['published'] = (bool) ($input['published'] ?? false);
            $profile['description'] = (string) ($input['description'] ?? '');
            $profile['shotIds'] = la_unique_strings($input['shotIds'] ?? []);
            unset($profile['vibe'], $profile['bottomText'], $profile['featuredClientIds']);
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
            $parentC = (string) ($pitch['parentC'] ?? '');
            $pitch['topic'] = la_default_c_topics()[$parentC] ?? '';
            $pitch['published'] = (bool) ($input['published'] ?? false);
            $pitch['allowLireautourRootLink'] = (bool) ($input['allowLireautourRootLink'] ?? false);
            $pitch['allowCRootLink'] = (bool) ($input['allowCRootLink'] ?? false);
            $pitch['description'] = (string) ($input['description'] ?? '');
            $pitch['shotIds'] = la_unique_strings($input['shotIds'] ?? []);
            unset($pitch['contextNote'], $pitch['bottomText'], $pitch['internalTitle'], $pitch['featuredClientIds']);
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
    $token = la_unique_preview_name($clientName, $data['previews']);

    $now = la_now();
    $preview = la_normalize_preview([
        'id' => la_uuid(),
        'clientName' => $clientName,
        'token' => $token,
        'sourceYandexUrl' => $folderUrl,
        'shotIds' => [],
        'createdAt' => $now,
        'updatedAt' => $now,
        'readyAt' => null,
        'expiresAt' => null,
        'expirationPausedAt' => null,
        'published' => false,
        'showWatermark' => true,
        'revoked' => false,
        'revokedAt' => null,
        'allowDownload' => false,
        'syncStatus' => 'pending',
        'syncError' => '',
        'lastSyncedAt' => null,
        'lastVisitedAt' => null,
        'sourceItems' => [],
    ]);
    la_ensure_preview_route((string) $preview['token']);
    array_unshift($data['previews'], $preview);
    la_write_store($data);
    la_json(la_public_preview($preview), 201);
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
        $preview['token'] = la_unique_preview_name($clientName, $data['previews'], $id);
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
        $wasPublished = (bool) $preview['published'];
        $willPublish = (bool) $input['published'];
        $now = la_now();
        if ($wasPublished && !$willPublish && !empty($preview['readyAt'])) {
            $preview['expirationPausedAt'] = $now;
        } elseif (!$wasPublished && $willPublish && !empty($preview['expirationPausedAt'])) {
            $pausedAt = strtotime((string) $preview['expirationPausedAt']);
            $resumedAt = strtotime($now);
            if ($pausedAt !== false && $resumedAt !== false && !empty($preview['expiresAt'])) {
                $preview['expiresAt'] = la_add_seconds(
                    (string) $preview['expiresAt'],
                    max(0, $resumedAt - $pausedAt)
                );
            }
            $preview['expirationPausedAt'] = null;
        }
        $preview['published'] = $willPublish;
    }
    if (array_key_exists('showWatermark', $input)) {
        $preview['showWatermark'] = (bool) $input['showWatermark'];
    }
    if (array_key_exists('shotIds', $input)) {
        $availableShots = la_shot_map($data['shots'] ?? []);
        $preview['shotIds'] = array_values(array_filter(la_unique_strings($input['shotIds']), static function (string $shotId) use ($availableShots, $id): bool {
            $shot = $availableShots[$shotId] ?? null;
            return is_array($shot) && !empty($shot['protected']) && ($shot['previewId'] ?? '') === $id;
        }));
    }

    if ($oldSource !== $preview['sourceYandexUrl']) {
        $preview['syncStatus'] = 'stale';
        $preview['syncError'] = '';
    }
    if ($oldSource !== $preview['sourceYandexUrl']) {
        $preview['sourceItems'] = [];
    }
    $preview['allowDownload'] = false;
    $preview['updatedAt'] = la_now();
    $preview = la_normalize_preview($preview);
    la_ensure_preview_route((string) $preview['token']);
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
    la_json(la_admin_state($data));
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
    try {
        $result = yd_queue_gallery_uploads(
            is_array($_FILES['shots'] ?? null) ? $_FILES['shots'] : [],
            trim((string) ($_POST['targetC'] ?? ''))
        );
        $result['status'] = yd_import_status();
        la_json($result, 202);
    } catch (Throwable $error) {
        $message = substr($error->getMessage(), 0, 320);
        la_error($message, str_starts_with($message, 'Import paused:') ? 507 : 400);
    }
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

    la_write_store($data);
    la_delete_files_for_shot($shotToDelete);
    la_json(la_admin_state($data));
}

if ($action === 'cleanup') {
    [$data, $deleted, $deletedShots] = la_cleanup_unused_shots(la_read_store());
    la_write_store($data);
    foreach ($deletedShots as $shot) {
        la_delete_files_for_shot($shot);
    }
    la_json(['deleted' => $deleted]);
}

la_error('Unknown API action.', 404);
