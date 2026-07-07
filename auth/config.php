<?php
declare(strict_types=1);

function auth_env(string $name, $default = null)
{
    $value = getenv($name);
    return $value === false ? $default : $value;
}

function auth_env_bool(string $name, bool $default): bool
{
    $value = auth_env($name, null);
    if ($value === null || $value === '') {
        return $default;
    }
    return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
}

function auth_is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function auth_request_host(): string
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return preg_replace('/:\d+$/', '', $host) ?: 'localhost';
}

function auth_is_local_host(string $host): bool
{
    return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
}

function auth_current_origin(): string
{
    $scheme = auth_is_https_request() ? 'https' : 'http';
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return $scheme . '://' . $host;
}

function auth_default_rp_id(): string
{
    $host = auth_request_host();
    return auth_is_local_host($host) ? 'localhost' : $host;
}

function auth_app_base_path(): string
{
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = dirname($scriptName);
    if (basename($dir) === 'auth') {
        $dir = dirname($dir);
    }
    if ($dir === '/' || $dir === '.' || $dir === '') {
        return '';
    }
    return rtrim($dir, '/');
}

function auth_path(string $path): string
{
    return auth_app_base_path() . '/' . ltrim($path, '/');
}

function auth_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $root = dirname(__DIR__);
    $defaults = [
        'rp_name' => auth_env('AUTH_RP_NAME', 'LIREAUTOUR Admin'),
        'rp_id' => auth_env('AUTH_RP_ID', auth_default_rp_id()),
        'origin' => auth_env('AUTH_ORIGIN', auth_current_origin()),
        'allowed_origins' => [],
        'registration_enabled' => auth_env_bool('AUTH_REGISTRATION_ENABLED', false),
        'registration_deadline' => auth_env('AUTH_REGISTRATION_DEADLINE', '2026-07-10T21:00:00+03:00'),
        'registration_permanently_locked' => auth_env_bool('AUTH_REGISTRATION_PERMANENTLY_LOCKED', false),
        'setup_password_hash' => auth_env('AUTH_SETUP_PASSWORD_HASH', ''),
        'session_idle_seconds' => (int) auth_env('AUTH_SESSION_IDLE_SECONDS', (string) (30 * 24 * 60 * 60)),
        'session_absolute_seconds' => (int) auth_env('AUTH_SESSION_ABSOLUTE_SECONDS', (string) (30 * 24 * 60 * 60)),
        'challenge_ttl_seconds' => (int) auth_env('AUTH_CHALLENGE_TTL_SECONDS', '300'),
        'setup_session_seconds' => (int) auth_env('AUTH_SETUP_SESSION_SECONDS', '900'),
        'database_path' => auth_env('AUTH_DATABASE_PATH', $root . '/data/passkeys.sqlite'),
        'require_https' => auth_env_bool('AUTH_REQUIRE_HTTPS', true),
        'allow_insecure_local' => auth_env_bool('AUTH_ALLOW_INSECURE_LOCAL', true),
        'max_json_bytes' => (int) auth_env('AUTH_MAX_JSON_BYTES', '65536'),
    ];

    $localConfig = __DIR__ . '/config.local.php';
    if (is_file($localConfig)) {
        $local = require $localConfig;
        if (is_array($local)) {
            $defaults = array_replace($defaults, $local);
        }
    }

    $origins = $defaults['allowed_origins'];
    if (!is_array($origins)) {
        $origins = array_filter(array_map('trim', explode(',', (string) $origins)));
    }
    $origins[] = (string) $defaults['origin'];
    $defaults['allowed_origins'] = array_values(array_unique(array_filter($origins)));

    $config = $defaults;
    return $config;
}

function auth_is_secure_context_allowed(): bool
{
    $config = auth_config();
    $host = auth_request_host();
    if (auth_is_https_request()) {
        return true;
    }
    return auth_is_local_host($host) && (bool) $config['allow_insecure_local'];
}
