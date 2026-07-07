<?php
declare(strict_types=1);

$composerAutoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
    return;
}

$webAuthnSrc = dirname(__DIR__) . '/vendor/lbuchs/webauthn/src';
set_include_path($webAuthnSrc . PATH_SEPARATOR . get_include_path());

spl_autoload_register(static function (string $class): void {
    $prefix = 'lbuchs\\WebAuthn\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = dirname(__DIR__) . '/vendor/lbuchs/webauthn/src/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});
