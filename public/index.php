<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// After an in-app update: clear PHP's code cache once, so servers that never re-check
// files (opcache.validate_timestamps=0) load the new version. See App\Domain\Updates\Updater.
if (is_file($reset = __DIR__.'/../storage/framework/hs-opcache-reset') && @unlink($reset) && function_exists('opcache_reset')) {
    opcache_reset();
}

// A fresh copy (shared hosting ZIP) has no .env yet: make a starter one so the setup page can open.
if (! is_file(__DIR__.'/../.env')) {
    require __DIR__.'/../bootstrap/first-run.php';
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
