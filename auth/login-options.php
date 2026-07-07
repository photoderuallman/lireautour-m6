<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

auth_require_method('POST');
auth_require_csrf_json();

if (!auth_is_secure_context_allowed()) {
    auth_json_error('HTTPS is required for passkey login.', 403);
}
if (auth_public_credential_count() < 1) {
    auth_json_error('No passkeys are registered yet.', 404);
}
if (!auth_rate_limit_allow('login-options', 30, 300)) {
    auth_json_error('Too many attempts. Try again later.', 429);
}

$webauthn = auth_webauthn();
$args = $webauthn->getGetArgs([], 60, true, true, true, true, true, 'required');
auth_store_challenge('login', $webauthn->getChallenge());
auth_json($args);
