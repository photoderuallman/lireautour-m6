<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib.php';

$fixtureDir = $argv[1] ?? '';
if ($fixtureDir === '' || !is_dir($fixtureDir)) {
    fwrite(STDERR, "Usage: php tools/import-smoke.php FIXTURE_DIR\n");
    exit(2);
}

$sources = [
    'JPEG' => $fixtureDir . '/source.jpg',
    'PNG' => $fixtureDir . '/source.png',
    'TIFF' => $fixtureDir . '/source.tiff',
];

$failures = [];
foreach ($sources as $label => $source) {
    if (!is_file($source)) {
        $failures[] = $label . ': fixture is missing';
        continue;
    }
    $beforeHash = hash_file('sha256', $source);
    $desktopPath = $fixtureDir . '/' . strtolower($label) . '-desktop.jpg';
    $mobilePath = $fixtureDir . '/' . strtolower($label) . '-mobile.jpg';
    try {
        $sourceInfo = la_photo_source_info($source);
        $desktop = la_create_bounded_jpeg_derivative($source, $desktopPath, 4600, 5_000_000);
        $mobile = la_create_bounded_jpeg_derivative($source, $mobilePath, 1600, 1_000_000);
        $desktopInfo = getimagesize($desktopPath);
        $mobileInfo = getimagesize($mobilePath);
        $checks = [
            'source unchanged' => hash_equals((string) $beforeHash, (string) hash_file('sha256', $source)),
            'desktop JPEG' => is_array($desktopInfo) && ($desktopInfo['mime'] ?? '') === 'image/jpeg',
            'mobile JPEG' => is_array($mobileInfo) && ($mobileInfo['mime'] ?? '') === 'image/jpeg',
            'desktop cap' => (int) filesize($desktopPath) <= 5_000_000,
            'mobile cap' => (int) filesize($mobilePath) <= 1_000_000,
            'desktop metadata' => ($desktop['bytes'] ?? 0) === filesize($desktopPath),
            'mobile metadata' => ($mobile['bytes'] ?? 0) === filesize($mobilePath),
        ];
        foreach ($checks as $check => $passed) {
            if (!$passed) {
                $failures[] = $label . ': ' . $check;
            }
        }
        printf(
            "%s %s -> desktop %d B, mobile %d B\n",
            $label,
            $sourceInfo['mime'],
            filesize($desktopPath),
            filesize($mobilePath)
        );
    } catch (Throwable $error) {
        $failures[] = $label . ': ' . $error->getMessage();
    }
}

if ($failures) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "IMPORT_CONVERTER_SMOKE_OK\n";
