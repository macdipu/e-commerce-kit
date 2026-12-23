<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Permission as P;
use App\Domain\Media\ChunkedUpload;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * Video upload for landing pages, in small pieces so it works under the server's normal
 * upload limit (8 MB). The browser sends the pieces in order; the last one is checked
 * (real MP4 or WebM by its content, at most hellosquare.landing_video_max_mb) and stored
 * on the media disk under a random name. Only staff who manage landing pages.
 * Unfinished pieces are deleted by hellosquare:prune after a day.
 */
class LandingVideoController extends Controller
{
    public const TYPES = ['video/mp4' => 'mp4', 'video/webm' => 'webm'];

    public const MAX_UNFINISHED = ChunkedUpload::MAX_UNFINISHED;

    /** Bytes per piece: under the server's upload limit with room to spare, at most 4 MB. */
    public static function chunkBytes(): int
    {
        return ChunkedUpload::chunkBytes();
    }

    public static function maxBytes(): int
    {
        return (int) config('hellosquare.landing_video_max_mb', 50) * 1024 * 1024;
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize(P::ManageLandingPages->value);
        $part = ChunkedUpload::receive($request, 'landing-video', self::maxBytes(), __('The video is too large (at most :mb MB).', ['mb' => self::maxBytes() / 1024 / 1024]));
        if ($part === null) {
            return response()->json(['done' => false]);
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($part);
        if (! isset(self::TYPES[$mime])) {
            @unlink($part);

            return response()->json(['message' => __('Please choose an MP4 or WebM video.')], 422);
        }

        $path = 'landing/videos/'.now()->format('Y/m').'/'.bin2hex(random_bytes(10)).'.'.self::TYPES[$mime];
        $stream = fopen($part, 'rb');
        Storage::disk(config('hellosquare.media_disk'))->put($path, $stream, ['visibility' => 'public']);
        if (is_resource($stream)) {
            fclose($stream);
        }
        @unlink($part);

        return response()->json(['done' => true, 'path' => $path, 'url' => Storage::disk(config('hellosquare.media_disk'))->url($path)]);
    }

    public static function partsDir(): string
    {
        return ChunkedUpload::dir();
    }
}
