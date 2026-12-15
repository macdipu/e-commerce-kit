<?php

namespace App\Http\Controllers;

use App\Addons\AddonManager;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the built JS/CSS/images in an add-on's public/ folder (nothing else), so an add-on
 * installed from a ZIP works without building anything on the server.
 */
final class AddonAssetController
{
    private const TYPES = ['js' => 'text/javascript', 'mjs' => 'text/javascript', 'css' => 'text/css', 'svg' => 'image/svg+xml',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'woff2' => 'font/woff2', 'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg'];

    public function __invoke(AddonManager $addons, string $slug, string $path): BinaryFileResponse
    {
        $addon = $addons->get($slug) ?? abort(404);
        $root = realpath($addon->path('public'));
        $file = $root ? realpath($root.DIRECTORY_SEPARATOR.$path) : false;
        $type = self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
        abort_unless($root && $file && $type && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file), 404);

        return response()->file($file, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
