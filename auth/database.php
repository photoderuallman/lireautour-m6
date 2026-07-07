<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function auth_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $path = (string) auth_config()['database_path'];
    $dir = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $pdo = new PDO('sqlite:' . $path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    auth_migrate($pdo);

    return $pdo;
}

function auth_migrate(?PDO $pdo = null): void
{
    $pdo = $pdo ?: auth_db();

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id TEXT PRIMARY KEY,
            username TEXT NOT NULL UNIQUE,
            display_name TEXT NOT NULL,
            created_at TEXT NOT NULL,
            disabled INTEGER NOT NULL DEFAULT 0
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS credentials (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL,
            credential_id TEXT NOT NULL UNIQUE,
            public_key TEXT NOT NULL,
            sign_count INTEGER NOT NULL DEFAULT 0,
            transports TEXT,
            aaguid TEXT,
            device_label TEXT,
            attestation_format TEXT,
            user_verified INTEGER NOT NULL DEFAULT 0,
            backup_eligible INTEGER NOT NULL DEFAULT 0,
            backed_up INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            last_used_at TEXT,
            revoked_at TEXT,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS recovery_codes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL,
            code_hash TEXT NOT NULL,
            created_at TEXT NOT NULL,
            used_at TEXT,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS rate_limits (
            rate_key TEXT PRIMARY KEY,
            attempts INTEGER NOT NULL,
            first_seen_at INTEGER NOT NULL,
            last_seen_at INTEGER NOT NULL
        )
    ");

    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_credentials_user ON credentials(user_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_credentials_revoked ON credentials(revoked_at)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_recovery_user ON recovery_codes(user_id)');
}

function auth_now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DateTimeInterface::ATOM);
}

function auth_random_user_id(): string
{
    return auth_b64url_encode(random_bytes(16));
}

function auth_owner_user(string $displayName = 'LIREAUTOUR Admin'): array
{
    $pdo = auth_db();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
    $stmt->execute([':username' => 'admin']);
    $user = $stmt->fetch();
    if ($user) {
        return $user;
    }

    $user = [
        'id' => auth_random_user_id(),
        'username' => 'admin',
        'display_name' => $displayName !== '' ? $displayName : 'LIREAUTOUR Admin',
        'created_at' => auth_now(),
        'disabled' => 0,
    ];
    $insert = $pdo->prepare('
        INSERT INTO users (id, username, display_name, created_at, disabled)
        VALUES (:id, :username, :display_name, :created_at, 0)
    ');
    $insert->execute([
        ':id' => $user['id'],
        ':username' => $user['username'],
        ':display_name' => $user['display_name'],
        ':created_at' => $user['created_at'],
    ]);
    return $user;
}

function auth_find_user(string $userId): ?array
{
    $stmt = auth_db()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function auth_active_credentials(?string $userId = null): array
{
    if ($userId !== null) {
        $stmt = auth_db()->prepare('SELECT * FROM credentials WHERE user_id = :user_id AND revoked_at IS NULL ORDER BY created_at ASC');
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll();
    }

    return auth_db()->query('SELECT * FROM credentials WHERE revoked_at IS NULL ORDER BY created_at ASC')->fetchAll();
}

function auth_find_credential(string $credentialId): ?array
{
    $stmt = auth_db()->prepare('SELECT * FROM credentials WHERE credential_id = :credential_id LIMIT 1');
    $stmt->execute([':credential_id' => $credentialId]);
    $credential = $stmt->fetch();
    return $credential ?: null;
}

function auth_store_credential(array $row): void
{
    $stmt = auth_db()->prepare('
        INSERT INTO credentials (
            user_id, credential_id, public_key, sign_count, transports, aaguid,
            device_label, attestation_format, user_verified, backup_eligible,
            backed_up, created_at
        ) VALUES (
            :user_id, :credential_id, :public_key, :sign_count, :transports, :aaguid,
            :device_label, :attestation_format, :user_verified, :backup_eligible,
            :backed_up, :created_at
        )
    ');
    $stmt->execute([
        ':user_id' => $row['user_id'],
        ':credential_id' => $row['credential_id'],
        ':public_key' => $row['public_key'],
        ':sign_count' => (int) ($row['sign_count'] ?? 0),
        ':transports' => $row['transports'] ?? null,
        ':aaguid' => $row['aaguid'] ?? null,
        ':device_label' => $row['device_label'] ?? null,
        ':attestation_format' => $row['attestation_format'] ?? null,
        ':user_verified' => !empty($row['user_verified']) ? 1 : 0,
        ':backup_eligible' => !empty($row['backup_eligible']) ? 1 : 0,
        ':backed_up' => !empty($row['backed_up']) ? 1 : 0,
        ':created_at' => auth_now(),
    ]);
}

function auth_update_credential_login(string $credentialId, ?int $signCount): void
{
    if ($signCount === null) {
        $stmt = auth_db()->prepare('UPDATE credentials SET last_used_at = :last_used_at WHERE credential_id = :credential_id');
        $stmt->execute([':last_used_at' => auth_now(), ':credential_id' => $credentialId]);
        return;
    }

    $stmt = auth_db()->prepare('UPDATE credentials SET sign_count = :sign_count, last_used_at = :last_used_at WHERE credential_id = :credential_id');
    $stmt->execute([':sign_count' => $signCount, ':last_used_at' => auth_now(), ':credential_id' => $credentialId]);
}

function auth_revoke_credential(int $id): bool
{
    $stmt = auth_db()->prepare('UPDATE credentials SET revoked_at = :revoked_at WHERE id = :id AND revoked_at IS NULL');
    $stmt->execute([':revoked_at' => auth_now(), ':id' => $id]);
    return $stmt->rowCount() > 0;
}

function auth_public_credential_count(): int
{
    return (int) auth_db()->query('SELECT COUNT(*) FROM credentials WHERE revoked_at IS NULL')->fetchColumn();
}

function auth_rate_key(string $scope): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    return hash('sha256', $scope . '|' . $ip);
}

function auth_rate_limit_allow(string $scope, int $limit, int $windowSeconds): bool
{
    $pdo = auth_db();
    $key = auth_rate_key($scope);
    $now = time();
    $pdo->prepare('DELETE FROM rate_limits WHERE last_seen_at < :cutoff')->execute([':cutoff' => $now - max($windowSeconds, 60)]);

    $stmt = $pdo->prepare('SELECT * FROM rate_limits WHERE rate_key = :key LIMIT 1');
    $stmt->execute([':key' => $key]);
    $row = $stmt->fetch();

    if (!$row || ((int) $row['first_seen_at'] + $windowSeconds) < $now) {
        $insert = $pdo->prepare('
            INSERT OR REPLACE INTO rate_limits (rate_key, attempts, first_seen_at, last_seen_at)
            VALUES (:key, 1, :now, :now)
        ');
        $insert->execute([':key' => $key, ':now' => $now]);
        return true;
    }

    if ((int) $row['attempts'] >= $limit) {
        $pdo->prepare('UPDATE rate_limits SET last_seen_at = :now WHERE rate_key = :key')->execute([':now' => $now, ':key' => $key]);
        return false;
    }

    $pdo->prepare('UPDATE rate_limits SET attempts = attempts + 1, last_seen_at = :now WHERE rate_key = :key')->execute([':now' => $now, ':key' => $key]);
    return true;
}

function auth_rate_limit_reset(string $scope): void
{
    auth_db()->prepare('DELETE FROM rate_limits WHERE rate_key = :key')->execute([':key' => auth_rate_key($scope)]);
}

function auth_hash_recovery_code(string $code): string
{
    return password_hash(hash('sha256', strtoupper(trim($code))), PASSWORD_DEFAULT);
}

function auth_verify_recovery_code(string $code, string $hash): bool
{
    return password_verify(hash('sha256', strtoupper(trim($code))), $hash);
}

function auth_generate_recovery_codes(string $userId, int $count = 10): array
{
    $pdo = auth_db();
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE recovery_codes SET used_at = COALESCE(used_at, :now) WHERE user_id = :user_id')->execute([
        ':now' => auth_now(),
        ':user_id' => $userId,
    ]);

    $codes = [];
    $stmt = $pdo->prepare('INSERT INTO recovery_codes (user_id, code_hash, created_at) VALUES (:user_id, :code_hash, :created_at)');
    for ($i = 0; $i < $count; $i++) {
        $left = substr(auth_b64url_encode(random_bytes(20)), 0, 10);
        $right = substr(auth_b64url_encode(random_bytes(20)), 0, 10);
        $code = strtoupper($left . '-' . $right);
        $codes[] = $code;
        $stmt->execute([
            ':user_id' => $userId,
            ':code_hash' => auth_hash_recovery_code($code),
            ':created_at' => auth_now(),
        ]);
    }
    $pdo->commit();
    return $codes;
}

function auth_consume_recovery_code(string $code): ?string
{
    $rows = auth_db()->query('SELECT * FROM recovery_codes WHERE used_at IS NULL ORDER BY created_at ASC')->fetchAll();
    foreach ($rows as $row) {
        if (auth_verify_recovery_code($code, (string) $row['code_hash'])) {
            $stmt = auth_db()->prepare('UPDATE recovery_codes SET used_at = :used_at WHERE id = :id AND used_at IS NULL');
            $stmt->execute([':used_at' => auth_now(), ':id' => $row['id']]);
            return (string) $row['user_id'];
        }
    }
    return null;
}
