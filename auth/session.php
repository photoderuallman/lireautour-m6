<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

function auth_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $config = auth_config();
    $secure = auth_is_https_request() || (!auth_is_local_host(auth_request_host()) && (bool) $config['require_https']);

    session_name('LIREAUTOUR_ADMIN');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function auth_csrf_token(): string
{
    auth_start_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = auth_b64url_encode(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function auth_request_csrf_token(): string
{
    return (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? ''));
}

function auth_check_csrf(): bool
{
    $expected = auth_csrf_token();
    $actual = auth_request_csrf_token();
    return is_string($actual) && $actual !== '' && hash_equals($expected, $actual);
}

function auth_require_csrf_json(): void
{
    if (!auth_check_csrf()) {
        auth_json_error('Invalid request token.', 403);
    }
}

function auth_require_csrf_page(): void
{
    if (!auth_check_csrf()) {
        http_response_code(403);
        echo 'Invalid request token.';
        exit;
    }
}

function auth_is_authenticated(bool $touch = true): bool
{
    auth_start_session();
    $userId = $_SESSION['auth_user_id'] ?? null;
    $createdAt = (int) ($_SESSION['auth_created_at'] ?? 0);
    $lastActivity = (int) ($_SESSION['auth_last_activity_at'] ?? 0);
    $now = time();
    $config = auth_config();

    if (!is_string($userId) || $userId === '' || $createdAt <= 0 || $lastActivity <= 0) {
        return false;
    }
    if (($lastActivity + (int) $config['session_idle_seconds']) < $now) {
        auth_logout();
        return false;
    }
    if (($createdAt + (int) $config['session_absolute_seconds']) < $now) {
        auth_logout();
        return false;
    }

    $user = auth_find_user($userId);
    if (!$user || !empty($user['disabled'])) {
        auth_logout();
        return false;
    }

    if ($touch) {
        $_SESSION['auth_last_activity_at'] = $now;
    }
    return true;
}

function auth_current_user_id(): ?string
{
    return auth_is_authenticated(false) ? (string) $_SESSION['auth_user_id'] : null;
}

function auth_identity_from_credential_label(string $label): string
{
    if (stripos($label, 'lucius') !== false) {
        return 'Lucius P.';
    }
    if (stripos($label, 'anton') !== false) {
        return 'Anton P.';
    }
    return '';
}

function auth_current_identity(): string
{
    if (!auth_is_authenticated(false)) {
        return '';
    }

    $label = (string) ($_SESSION['auth_credential_label'] ?? '');
    if ($label === '' && !empty($_SESSION['auth_credential_id'])) {
        $credential = auth_find_credential((string) $_SESSION['auth_credential_id']);
        $label = is_array($credential) ? (string) ($credential['device_label'] ?? '') : '';
    }

    return auth_identity_from_credential_label($label);
}

function auth_login(string $userId, ?array $credential = null): void
{
    auth_start_session();
    session_regenerate_id(true);
    $_SESSION['auth_user_id'] = $userId;
    $_SESSION['auth_created_at'] = time();
    $_SESSION['auth_last_activity_at'] = time();
    $_SESSION['auth_page_entry_verified'] = true;
    if ($credential) {
        $_SESSION['auth_credential_id'] = (string) ($credential['credential_id'] ?? '');
        $_SESSION['auth_credential_label'] = (string) ($credential['device_label'] ?? '');
    } else {
        unset($_SESSION['auth_credential_id'], $_SESSION['auth_credential_label']);
    }
    auth_csrf_token();
}

function auth_logout(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        auth_start_session();
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?: '/',
            'domain' => $params['domain'] ?: '',
            'secure' => (bool) $params['secure'],
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_destroy();
}

function auth_login_url(): string
{
    $request = (string) ($_SERVER['REQUEST_URI'] ?? '/main.php');
    return auth_path('/login.php') . '?next=' . rawurlencode($request);
}

function auth_require_authenticated(): void
{
    if (!auth_is_authenticated()) {
        header('Location: ' . auth_login_url(), true, 302);
        exit;
    }
}

function auth_require_fresh_page_entry(): void
{
    auth_start_session();
    $authenticated = auth_is_authenticated(false);

    if ($authenticated && !empty($_SESSION['auth_page_entry_verified'])) {
        unset($_SESSION['auth_page_entry_verified']);
        $_SESSION['auth_last_activity_at'] = time();
        return;
    }

    if ($authenticated) {
        auth_logout();
    }

    header('Location: ' . auth_login_url(), true, 302);
    exit;
}

function auth_require_authenticated_json(): void
{
    if (!auth_is_authenticated()) {
        auth_json_error('Authentication required.', 401);
    }
}

function auth_safe_redirect_target(string $target, string $fallback = './main.php'): string
{
    if ($target === '' || str_starts_with($target, '//') || preg_match('/^[a-z][a-z0-9+.-]*:/i', $target)) {
        return $fallback;
    }
    return $target;
}

function auth_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function auth_json($payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function auth_json_error(string $message, int $status = 400): void
{
    auth_json(['success' => false, 'message' => $message], $status);
}

function auth_require_method(string $method): void
{
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== strtoupper($method)) {
        auth_json_error($method . ' required.', 405);
    }
}

function auth_read_json_body(): array
{
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (!str_contains($contentType, 'application/json')) {
        auth_json_error('JSON request required.', 415);
    }

    $max = (int) auth_config()['max_json_bytes'];
    $raw = file_get_contents('php://input', false, null, 0, $max + 1);
    if (is_string($raw) && strlen($raw) > $max) {
        auth_json_error('Request is too large.', 413);
    }

    $data = json_decode($raw ?: '{}', true);
    if (!is_array($data)) {
        auth_json_error('Invalid JSON body.');
    }
    return $data;
}
