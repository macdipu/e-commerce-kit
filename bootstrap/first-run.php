<?php

/*
| First visit of a fresh E-Commerce Kit copy (shared hosting: the release ZIP has no .env).
| Plain PHP on purpose: runs before Laravel. Writes a starter .env with a new app key and
| ECOM_SETUP=true, so every page goes to the web setup (/setup) until it is finished.
| Also creates storage/app/setup-key.txt, needed only to finish setup from a second browser
| or with a database on another server.
*/

$root = dirname(__DIR__);

$page = static function (string $title, string $body): never {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<title>E-Commerce Kit setup</title><body style="font-family:system-ui,sans-serif;max-width:640px;margin:10vh auto;padding:0 20px;line-height:1.6;color:#292524">'
        .'<h1 style="font-size:22px">'.$title.'</h1>'.$body.'</body>';
    exit;
};

if (PHP_VERSION_ID < 80300) {
    $page('Please switch to PHP 8.3 or newer', '<p>This hosting uses PHP '.htmlspecialchars(PHP_VERSION).'. E-Commerce Kit needs <strong>PHP 8.3 or newer</strong>.</p>'
        .'<p>In cPanel open <strong>Select PHP Version</strong> (or <strong>MultiPHP Manager</strong>), choose 8.3 or 8.4 for this domain, then reload this page.</p>');
}

if (! is_writable($root) || ! is_dir($root.'/storage') || ! is_writable($root.'/storage')) {
    $page('E-Commerce Kit cannot save its settings yet', '<p>The folder <code>'.htmlspecialchars($root).'</code> and its <code>storage</code> folder must be writable.</p>'
        .'<p>In your hosting File Manager, set their permissions to <strong>755</strong> (folders), then reload this page.</p>');
}

$scheme = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' ? 'https' : 'http';
$host = preg_replace('/[^A-Za-z0-9.:-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
$base = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
$base = preg_replace('~/public$~', '', (string) $base);

$env = [
    'APP_NAME' => '"E-Commerce Kit"',
    'APP_ENV' => 'production',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'APP_DEBUG' => 'false',
    'APP_URL' => $scheme.'://'.$host.$base, // only a guess: the setup page asks the owner to confirm it
    'APP_MODE' => 'production',
    'APP_TIMEZONE' => 'Asia/Dhaka',
    'APP_LOCALE' => 'en',
    'ADMIN_PATH' => 'office-'.bin2hex(random_bytes(3)),
    'ECOM_SETUP' => 'true',
    'LOG_CHANNEL' => 'stack',
    'LOG_STACK' => 'daily',
    'LOG_LEVEL' => 'warning',
    'DB_CONNECTION' => 'mariadb',
    'DB_HOST' => 'localhost',
    'DB_PORT' => '3306',
    'DB_DATABASE' => '',
    'DB_USERNAME' => '',
    'DB_PASSWORD' => '',
    'SESSION_DRIVER' => 'file',
    'SESSION_SECURE_COOKIE' => $scheme === 'https' ? 'true' : 'false',
    'CACHE_STORE' => 'file',
    'QUEUE_CONNECTION' => 'sync',
    'FILESYSTEM_DISK' => 'public',
    'MAIL_MAILER' => 'log',
];
$text = "# Written by E-Commerce Kit's first-run setup. Keep a safe copy: APP_KEY unlocks your saved API keys.\n";
foreach ($env as $key => $value) {
    $text .= $key.'='.$value."\n";
}

// Exclusive create: two first visits at the same time cannot both write it.
$handle = @fopen($root.'/.env', 'x');
if ($handle === false) {
    if (is_file($root.'/.env')) {
        return; // another request just made it
    }
    $page('E-Commerce Kit cannot save its settings yet', '<p>Could not create the file <code>.env</code> in <code>'.htmlspecialchars($root).'</code>. Make that folder writable (755) and reload this page.</p>');
}
fwrite($handle, $text);
fclose($handle);
@chmod($root.'/.env', 0640);

if (! is_dir($root.'/storage/app')) {
    @mkdir($root.'/storage/app', 0755, true);
}
@file_put_contents($root.'/storage/app/setup-key.txt', strtoupper(bin2hex(random_bytes(5)))."\n");
