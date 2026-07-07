<?php
declare(strict_types=1);

require_once __DIR__ . '/vendor.php';
require_once __DIR__ . '/session.php';

use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;

function auth_b64url_encode(string $binary): string
{
    return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
}

function auth_b64url_decode(string $value): string
{
    $decoded = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
    if ($decoded === false) {
        throw new RuntimeException('Invalid base64url value.');
    }
    return $decoded;
}

function auth_buffer_to_binary($value): string
{
    if ($value instanceof ByteBuffer) {
        return $value->getBinaryString();
    }
    if (is_string($value)) {
        return $value;
    }
    return '';
}

function auth_webauthn(): WebAuthn
{
    $config = auth_config();
    return new WebAuthn((string) $config['rp_name'], (string) $config['rp_id'], null, true);
}

function auth_registration_status(): array
{
    $config = auth_config();
    $deadline = new DateTimeImmutable((string) $config['registration_deadline']);
    $now = new DateTimeImmutable('now');

    if ((bool) $config['registration_permanently_locked']) {
        return ['open' => false, 'reason' => 'Registration is permanently locked.'];
    }
    if (!(bool) $config['registration_enabled']) {
        return ['open' => false, 'reason' => 'Registration is disabled.'];
    }
    if ($now >= $deadline) {
        return ['open' => false, 'reason' => 'Registration deadline has passed.'];
    }
    if (!auth_is_secure_context_allowed()) {
        return ['open' => false, 'reason' => 'HTTPS is required for passkey registration.'];
    }

    return ['open' => true, 'reason' => 'Registration is open.', 'deadline' => $deadline->format(DateTimeInterface::ATOM)];
}

function auth_registration_is_open(): bool
{
    return (bool) auth_registration_status()['open'];
}

function auth_setup_password_configured(): bool
{
    return trim((string) auth_config()['setup_password_hash']) !== '';
}

function auth_setup_session_valid(): bool
{
    auth_start_session();
    $until = (int) ($_SESSION['setup_authorized_until'] ?? 0);
    return $until >= time();
}

function auth_can_register_passkey(): bool
{
    if (!auth_registration_is_open()) {
        return false;
    }
    return auth_is_authenticated(false) || auth_setup_session_valid();
}

function auth_require_registration_json(): void
{
    $status = auth_registration_status();
    if (!$status['open']) {
        auth_json_error($status['reason'], 403);
    }
    if (!auth_is_authenticated(false) && !auth_setup_session_valid()) {
        auth_json_error('Setup authorization required.', 403);
    }
}

function auth_verify_setup_password(string $password): bool
{
    $hash = (string) auth_config()['setup_password_hash'];
    return $hash !== '' && password_verify($password, $hash);
}

function auth_grant_setup_session(): void
{
    auth_start_session();
    $_SESSION['setup_authorized_until'] = time() + (int) auth_config()['setup_session_seconds'];
}

function auth_store_challenge(string $type, $challenge): void
{
    auth_start_session();
    $binary = auth_buffer_to_binary($challenge);
    $_SESSION['webauthn_challenge'] = [
        'type' => $type,
        'value' => auth_b64url_encode($binary),
        'expires_at' => time() + (int) auth_config()['challenge_ttl_seconds'],
    ];
}

function auth_take_challenge(string $type): string
{
    auth_start_session();
    $challenge = $_SESSION['webauthn_challenge'] ?? null;
    unset($_SESSION['webauthn_challenge']);

    if (!is_array($challenge) || ($challenge['type'] ?? '') !== $type) {
        throw new RuntimeException('Missing WebAuthn challenge.');
    }
    if ((int) ($challenge['expires_at'] ?? 0) < time()) {
        throw new RuntimeException('WebAuthn challenge expired.');
    }
    return auth_b64url_decode((string) $challenge['value']);
}

function auth_pending_registration_set(string $userId, string $deviceLabel): void
{
    auth_start_session();
    $_SESSION['pending_registration'] = [
        'user_id' => $userId,
        'device_label' => mb_substr(trim($deviceLabel), 0, 80),
        'expires_at' => time() + (int) auth_config()['challenge_ttl_seconds'],
    ];
}

function auth_pending_registration_take(): array
{
    auth_start_session();
    $pending = $_SESSION['pending_registration'] ?? null;
    unset($_SESSION['pending_registration']);
    if (!is_array($pending) || empty($pending['user_id']) || (int) ($pending['expires_at'] ?? 0) < time()) {
        throw new RuntimeException('Registration session expired.');
    }
    return $pending;
}

function auth_assert_client_origin(string $clientDataJson): void
{
    $clientData = json_decode($clientDataJson, true);
    $origin = is_array($clientData) ? (string) ($clientData['origin'] ?? '') : '';
    if ($origin === '' || !in_array($origin, auth_config()['allowed_origins'], true)) {
        throw new RuntimeException('Unexpected WebAuthn origin.');
    }
}

function auth_binary_list_from_credentials(array $credentials): array
{
    $ids = [];
    foreach ($credentials as $credential) {
        $ids[] = auth_b64url_decode((string) $credential['credential_id']);
    }
    return $ids;
}

function auth_clean_label(string $label): string
{
    $label = trim($label);
    return mb_substr($label !== '' ? $label : 'Apple device', 0, 80);
}
