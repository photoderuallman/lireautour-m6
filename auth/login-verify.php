<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

auth_require_method('POST');
auth_require_csrf_json();

$input = auth_read_json_body();

try {
    if (!auth_rate_limit_allow('login-verify', 10, 300)) {
        auth_json_error('Too many attempts. Try again later.', 429);
    }

    $challenge = auth_take_challenge('login');
    $credentialId = auth_b64url_encode(auth_b64url_decode((string) ($input['id'] ?? '')));
    $credential = auth_find_credential($credentialId);
    if (!$credential || !empty($credential['revoked_at'])) {
        throw new RuntimeException('Unknown credential.');
    }

    $user = auth_find_user((string) $credential['user_id']);
    if (!$user || !empty($user['disabled'])) {
        throw new RuntimeException('Disabled user.');
    }

    $clientDataJson = auth_b64url_decode((string) ($input['clientDataJSON'] ?? ''));
    $authenticatorData = auth_b64url_decode((string) ($input['authenticatorData'] ?? ''));
    $signature = auth_b64url_decode((string) ($input['signature'] ?? ''));
    $userHandle = isset($input['userHandle']) && $input['userHandle'] !== null
        ? auth_b64url_decode((string) $input['userHandle'])
        : '';

    if ($userHandle !== '' && !hash_equals(auth_b64url_decode((string) $credential['user_id']), $userHandle)) {
        throw new RuntimeException('User handle mismatch.');
    }

    auth_assert_client_origin($clientDataJson);
    $webauthn = auth_webauthn();
    $webauthn->processGet(
        $clientDataJson,
        $authenticatorData,
        $signature,
        (string) $credential['public_key'],
        $challenge,
        (int) $credential['sign_count'],
        true
    );

    auth_update_credential_login($credentialId, $webauthn->getSignatureCounter());
    auth_rate_limit_reset('login-verify');
    auth_login((string) $credential['user_id'], $credential);
    auth_json(['success' => true, 'redirect' => auth_path('/main.php')]);
} catch (Throwable $error) {
    auth_json_error('Passkey authentication failed.', 401);
}
