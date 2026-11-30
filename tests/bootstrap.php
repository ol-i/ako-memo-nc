<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap for the Ako Memo Nextcloud app.
 *
 * Loads the Nextcloud environment so that OCP classes are available.
 * Works both in the Docker container (custom_apps_rw) and
 * locally with NEXTCLOUD_ROOT set.
 */

// Nextcloud-Root ermitteln
$nextcloudRoot = getenv('NEXTCLOUD_ROOT');

if ($nextcloudRoot === false || $nextcloudRoot === '') {
    // Im Docker-Container: Standardpfad
    $candidates = [
        '/var/www/html',
        '/var/www/html/custom_apps_rw',
    ];
    foreach ($candidates as $candidate) {
        if (file_exists($candidate . '/lib/base.php')) {
            $nextcloudRoot = $candidate;
            break;
        }
    }
}

if ($nextcloudRoot === false || $nextcloudRoot === '' || !file_exists($nextcloudRoot . '/lib/base.php')) {
    fwrite(STDERR, "[bootstrap] Nextcloud root not found. Set NEXTCLOUD_ROOT or run inside Docker container.\n");
    exit(1);
}

define('PHPUNIT_RUN', true);

// Nextcloud laden
require_once $nextcloudRoot . '/lib/base.php';

// Register the app autoloader (if not already done)
$appDir = dirname(__DIR__);
if (file_exists($appDir . '/vendor/autoload.php')) {
    require_once $appDir . '/vendor/autoload.php';
}

// OCP classes are now available
\OC::$server->get(\OCP\IAppConfig::class);
