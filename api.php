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

if ($action === 'state') {
    $data = la_read_store();
    $data = la_update_pitch_reviews(la_normalize_assignments($data));
    la_write_store($data);
    la_json(la_public_state($data));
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
        la_error('Parent C must be c1-c6.');
    }
    if ($slug === '') {
        la_error('Slug can use letters, numbers, and hyphens.');
    }

    $data = la_read_store();
    foreach ($data['pitches'] as $pitch) {
        if (($pitch['parentC'] ?? '') === $parentC && ($pitch['slug'] ?? '') === $slug) {
            la_error('Slug already exists under this C.', 409);
        }
    }

    $pitch = la_make_pitch($parentC, $slug);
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
    la_json(la_public_state($data));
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
    la_json(la_public_state($data));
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

if ($action === 'save-shot-client') {
    $input = la_read_json_body();
    $shotId = (string) ($input['shotId'] ?? '');
    $clientId = (string) ($input['clientId'] ?? '');
    $data = la_read_store();

    if ($clientId !== '') {
        $clientExists = false;
        foreach ($data['clients'] as $client) {
            if (($client['id'] ?? '') === $clientId) {
                $clientExists = true;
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
        $haystack = la_lower((string) ($shot['filename'] ?? '') . ' ' . (string) ($shot['id'] ?? ''));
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
    la_json(la_public_state($data));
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

    $data['shots'] = array_values(array_filter($data['shots'], static function (array $shot) use ($id): bool {
        return ($shot['id'] ?? '') !== $id;
    }));

    la_delete_files_for_shot($shotToDelete);
    la_write_store($data);
    la_json(la_public_state($data));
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
