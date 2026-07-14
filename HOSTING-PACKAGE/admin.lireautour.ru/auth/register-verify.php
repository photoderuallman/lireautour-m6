<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

auth_require_method('POST');
auth_require_csrf_json();
auth_require_registration_json();

$input = auth_read_json_body();

try {
    $challenge = auth_take_challenge('register');
    $pending = auth_pending_registration_take();

    $clientDataJson = auth_b64url_decode((string) ($input['clientDataJSON'] ?? ''));
    $attestationObject = auth_b64url_decode((string) ($input['attestationObject'] ?? ''));
    auth_assert_client_origin($clientDataJson);

    $webauthn = auth_webauthn();
    $result = $webauthn->processCreate($clientDataJson, $attestationObject, $challenge, true, true, false);
    $credentialId = auth_b64url_encode((string) $result->credentialId);

    if (auth_find_credential($credentialId)) {
        auth_json_error('This passkey is already registered.', 409);
    }

    $aaguid = null;
    if (isset($result->AAGUID)) {
        $aaguid = is_string($result->AAGUID) ? auth_b64url_encode($result->AAGUID) : (string) $result->AAGUID;
    }

    auth_store_credential([
        'user_id' => (string) $pending['user_id'],
        'credential_id' => $credentialId,
        'public_key' => (string) $result->credentialPublicKey,
        'sign_count' => (int) ($result->signatureCounter ?? 0),
        'transports' => json_encode($input['transports'] ?? [], JSON_UNESCAPED_SLASHES),
        'aaguid' => $aaguid,
        'device_label' => (string) $pending['device_label'],
        'attestation_format' => (string) ($result->attestationFormat ?? ''),
        'user_verified' => !empty($result->userVerified),
        'backup_eligible' => !empty($result->isBackupEligible),
        'backed_up' => !empty($result->isBackedUp),
    ]);

    auth_login((string) $pending['user_id']);
    auth_json([
        'success' => true,
        'redirect' => auth_path('/main.php'),
        'registeredCredentials' => auth_public_credential_count(),
    ]);
} catch (Throwable $error) {
    auth_json_error('Passkey registration failed.', 400);
}
