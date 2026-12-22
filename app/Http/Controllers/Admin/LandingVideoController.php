<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Permission as P;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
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

    /** Videos one person may have half uploaded; starting another removes the oldest. */
    public const MAX_UNFINISHED = 2;

    /** Bytes per piece: under the server's upload limit with room to spare, at most 4 MB. */
    public static function chunkBytes(): int
    {
        $limit = self::iniBytes((string) ini_get('upload_max_filesize')) ?: 2 * 1024 * 1024;

        return (int) max(256 * 1024, min(4 * 1024 * 1024, $limit * 0.8));
    }

    public static function maxBytes(): int
    {
        return (int) config('hellosquare.landing_video_max_mb', 50) * 1024 * 1024;
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize(P::ManageLandingPages->value);
        $max = self::maxBytes();
        $data = $request->validate([
            'upload_id' => ['required', 'string', 'regex:/^[a-f0-9]{32}$/'],
            'index' => ['required', 'integer', 'min:0'],
            'total' => ['required', 'integer', 'min:1', 'max:'.(int) ceil($max / (256 * 1024))],
            'chunk' => ['required', 'file', 'max:'.(int) ceil(self::chunkBytes() / 1024) + 64],
        ]);

        $key = 'landing-video:'.$request->user()->id.':'.$data['upload_id'];
        $part = self::partsDir().'/'.$request->user()->id.'-'.$data['upload_id'].'.part';
        $expected = (int) Cache::get($key, 0);
        if ((int) $data['index'] !== $expected || $expected >= (int) $data['total']) {
            return response()->json(['message' => __('The upload went out of order. Please try again.')], 422);
        }

        File::ensureDirectoryExists(self::partsDir());
        if ($expected === 0) {
            @unlink($part); // left over from an upload that expired
            $mine = glob(self::partsDir().'/'.$request->user()->id.'-*.part') ?: [];
            usort($mine, fn (string $a, string $b) => filemtime($b) <=> filemtime($a));
            foreach (array_slice($mine, self::MAX_UNFINISHED - 1) as $old) {
                @unlink($old);
            }
        }
        $bytes = (string) file_get_contents($data['chunk']->getRealPath());
        if ((file_exists($part) ? filesize($part) : 0) + strlen($bytes) > $max) {
            @unlink($part);
            Cache::forget($key);

            return response()->json(['message' => __('The video is too large (at most :mb MB).', ['mb' => $max / 1024 / 1024])], 422);
        }
        file_put_contents($part, $bytes, FILE_APPEND | LOCK_EX);
        Cache::put($key, $expected + 1, 3600);

        if ($expected + 1 < (int) $data['total']) {
            return response()->json(['done' => false]);
        }

        Cache::forget($key);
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
        return storage_path('app/landing-video-parts');
    }

    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
