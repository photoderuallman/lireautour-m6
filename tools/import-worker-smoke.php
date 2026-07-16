<?php
declare(strict_types=1);

$fixtureDir = $argv[1] ?? '';
$workRoot = $argv[2] ?? '';
if ($fixtureDir === '' || $workRoot === '' || !is_dir($fixtureDir)) {
    fwrite(STDERR, "Usage: php tools/import-worker-smoke.php FIXTURE_DIR WORK_ROOT\n");
    exit(2);
}

define('LIREAUTOUR_STORAGE_ROOT', rtrim($workRoot, '/'));
require_once dirname(__DIR__) . '/lib.php';
require_once dirname(__DIR__) . '/yandex.php';

la_ensure_storage();
$config = <<<'PHP'
<?php
return [
    'client_id' => 'smoke-test',
    'client_secret' => 'smoke-test',
    'redirect_uri' => 'https://oauth.yandex.ru/verification_code',
    'encryption_key' => 'smoke-test-encryption-key-that-is-long-enough',
    'hosting_quota_bytes' => 10 * 1024 * 1024 * 1024,
    'hosting_usage_root' => __DIR__,
];
PHP;
file_put_contents(la_root() . '/yandex.config.local.php', $config);

$fixtures = [
    ['label' => 'JPEG', 'file' => 'source.jpg', 'mime' => 'image/jpeg'],
    ['label' => 'PNG', 'file' => 'source.png', 'mime' => 'image/png'],
    ['label' => 'TIFF', 'file' => 'source.tiff', 'mime' => 'image/tiff'],
];
$jobs = [];
$hashes = [];
foreach ($fixtures as $index => $fixture) {
    $source = $fixtureDir . '/' . $fixture['file'];
    $id = 'gallery-smoke-' . ($index + 1);
    $stagedName = $id . '.source';
    if (!copy($source, la_import_temp_dir() . '/' . $stagedName)) {
        throw new RuntimeException('Could not stage ' . $fixture['label'] . '.');
    }
    $hashes[$fixture['file']] = hash_file('sha256', $source);
    $jobs[] = [
        'id' => $id,
        'sourceType' => 'gallery',
        'name' => $fixture['file'],
        'path' => '',
        'size' => filesize($source),
        'sourceMime' => $fixture['mime'],
        'temporaryStoredName' => $stagedName,
        'status' => 'Queued',
        'clientId' => '',
        'clientName' => '',
        'createdAt' => la_now(),
        'updatedAt' => la_now(),
    ];
}

$seed = la_read_store();
$seed['shots'] = [];
$seed['cProfiles'] = la_default_c_profiles();
$seed['pitches'] = [];
$seed['previews'] = [];
$seed['clients'] = [];
$seed['yandexImports'] = $jobs;
la_write_store($seed);

$processed = yd_process_import_queue(3);
$store = la_read_store();
$failures = [];
if (($processed['processed'] ?? 0) !== 3) {
    $failures[] = 'worker did not process all three jobs';
}
if (count($store['shots'] ?? []) !== 3) {
    $failures[] = 'photo bank does not contain three shots';
}
foreach (($store['yandexImports'] ?? []) as $job) {
    if (($job['status'] ?? '') !== 'Ready') {
        $failures[] = ($job['name'] ?? 'job') . ': ' . ($job['error'] ?? $job['status'] ?? 'not ready');
    }
}
foreach (($store['shots'] ?? []) as $shot) {
    $filename = (string) ($shot['filename'] ?? '');
    $original = la_originals_dir() . '/' . basename((string) ($shot['originalStoredName'] ?? ''));
    $desktop = la_local_upload_path($shot['imageUrl'] ?? null);
    $mobile = la_local_upload_path($shot['mobileUrl'] ?? null);
    $thumb = la_derivatives_dir() . '/thumb-' . (string) ($shot['id'] ?? '') . '.jpg';
    if (!is_file($original) || !hash_equals((string) ($hashes[$filename] ?? ''), (string) hash_file('sha256', $original))) {
        $failures[] = $filename . ': private original changed';
    }
    if (!is_string($desktop) || !is_file($desktop) || filesize($desktop) > 5_000_000) {
        $failures[] = $filename . ': desktop derivative invalid';
    }
    if (!is_string($mobile) || !is_file($mobile) || filesize($mobile) > 1_000_000) {
        $failures[] = $filename . ': mobile derivative invalid';
    }
    if (($shot['thumbUrl'] ?? '') !== ($shot['mobileUrl'] ?? '') || is_file($thumb)) {
        $failures[] = $filename . ': unexpected third derivative';
    }
}

if ($failures) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "IMPORT_WORKER_SMOKE_OK\n";
