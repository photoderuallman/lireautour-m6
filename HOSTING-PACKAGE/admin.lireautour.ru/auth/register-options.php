<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

auth_require_method('POST');
auth_require_csrf_json();
auth_require_registration_json();

$input = auth_read_json_body();
$displayName = trim((string) ($input['displayName'] ?? 'LIREAUTOUR Admin'));
$deviceLabel = auth_clean_label((string) ($input['deviceLabel'] ?? 'Apple device'));
$user = auth_owner_user($displayName);

$webauthn = auth_webauthn();
$excludeCredentials = auth_binary_list_from_credentials(auth_active_credentials((string) $user['id']));

$args = $webauthn->getCreateArgs(
    auth_b64url_decode((string) $user['id']),
    (string) $user['username'],
    (string) $user['display_name'],
    60,
    'required',
    'required',
    false,
    $excludeCredentials
);

auth_store_challenge('register', $webauthn->getChallenge());
auth_pending_registration_set((string) $user['id'], $deviceLabel);
auth_json($args);
