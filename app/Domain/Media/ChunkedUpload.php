<?php

namespace App\Domain\Media;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * A large file sent by a staff browser in small pieces, in order, so it works under the server's normal upload
 * limit. The caller checks the permission first and the finished file after. Unfinished pieces are deleted by
 * hellosquare:prune after a day.
 */
final class ChunkedUpload
{
    /** Files one person may have half uploaded; starting another removes the oldest. */
    public const MAX_UNFINISHED = 2;

    public static function dir(): string
    {
        return storage_path('app/landing-video-parts');
    }

    /** Bytes per piece: under the server's upload limit with room to spare, at most 4 MB. */
    public static function chunkBytes(): int
    {
        $limit = self::iniBytes((string) ini_get('upload_max_filesize')) ?: 2 * 1024 * 1024;

        return (int) max(256 * 1024, min(4 * 1024 * 1024, $limit * 0.8));
    }

    /**
     * Add one piece.
     *
     * @return string|null the finished file (the caller moves or deletes it), or null while more is to come
     *
     * @throws ValidationException
     */
    public static function receive(Request $request, string $what, int $max, string $tooLarge): ?string
    {
        $data = $request->validate([
            'upload_id' => ['required', 'string', 'regex:/^[a-f0-9]{32}$/'],
            'index' => ['required', 'integer', 'min:0'],
            'total' => ['required', 'integer', 'min:1', 'max:'.(int) ceil($max / (256 * 1024))],
            'chunk' => ['required', 'file', 'max:'.(int) ceil(self::chunkBytes() / 1024) + 64],
        ]);

        $key = $what.':'.$request->user()->id.':'.$data['upload_id'];
        $part = self::dir().'/'.$request->user()->id.'-'.$data['upload_id'].'.part';
        $expected = (int) Cache::get($key, 0);
        if ((int) $data['index'] !== $expected || $expected >= (int) $data['total']) {
            throw ValidationException::withMessages(['chunk' => 'The upload went out of order. Please try again.']);
        }

        File::ensureDirectoryExists(self::dir());
        if ($expected === 0) {
            @unlink($part); // left over from an upload that expired
            $mine = glob(self::dir().'/'.$request->user()->id.'-*.part') ?: [];
            usort($mine, fn (string $a, string $b) => filemtime($b) <=> filemtime($a));
            foreach (array_slice($mine, self::MAX_UNFINISHED - 1) as $old) {
                @unlink($old);
            }
        }
        $bytes = (string) file_get_contents($data['chunk']->getRealPath());
        if ((file_exists($part) ? filesize($part) : 0) + strlen($bytes) > $max) {
            @unlink($part);
            Cache::forget($key);
            throw ValidationException::withMessages(['chunk' => $tooLarge]);
        }
        file_put_contents($part, $bytes, FILE_APPEND | LOCK_EX);
        Cache::put($key, $expected + 1, 3600);
        if ($expected + 1 < (int) $data['total']) {
            return null;
        }
        Cache::forget($key);

        return $part;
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
