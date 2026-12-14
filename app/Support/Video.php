<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

/**
 * ffmpeg and ffprobe, the server programs that read and convert videos (as on Guptodhan).
 * They are installed with apt, not Composer; where they are missing, videos are not offered.
 */
class Video
{
    /** How long ffmpeg may work on one video; the job and the queue allow a little more. */
    public const CONVERT_TIMEOUT = 3500;

    public static function available(): bool
    {
        return Cache::remember('video.ffmpeg', 3600, fn (): bool => Process::timeout(10)->run(['ffmpeg', '-version'])->successful()
            && Process::timeout(10)->run(['ffprobe', '-version'])->successful());
    }

    /** The video's length in seconds, or null when ffprobe cannot read it as a video. */
    public static function seconds(string $path): ?float
    {
        $result = Process::timeout(60)->run([
            'ffprobe', '-v', 'error', '-select_streams', 'v:0',
            '-show_entries', 'format=duration', '-of', 'default=noprint_wrappers=1:nokey=1', $path,
        ]);
        $seconds = trim($result->output());

        return $result->successful() && is_numeric($seconds) && (float) $seconds > 0 ? (float) $seconds : null;
    }

    /**
     * Convert for phones on slow data: at most $maxSeconds, fitted inside 1280×720 (either way
     * up, never made bigger), H.264 at about 1.5 Mbit/s, one sound channel, at most 30 frames a
     * second, and the index at the front so it starts playing before the whole file arrives.
     * Metadata (camera, location) is dropped.
     */
    public static function convert(string $from, string $to, int $maxSeconds): bool
    {
        return Process::timeout(self::CONVERT_TIMEOUT)->run([
            'ffmpeg', '-y', '-v', 'error', '-i', $from, '-t', (string) $maxSeconds,
            '-vf', "scale=w='if(gt(iw,ih),1280,720)':h='if(gt(iw,ih),720,1280)':force_original_aspect_ratio=decrease:force_divisible_by=2",
            '-fpsmax', '30', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '28',
            '-maxrate', '1500k', '-bufsize', '3000k', '-profile:v', 'main', '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', '64k', '-ac', '1', '-map_metadata', '-1', '-movflags', '+faststart', $to,
        ])->successful() && is_file($to) && filesize($to) > 0;
    }

    /** One frame as a JPEG: the picture shown before the video plays. */
    public static function still(string $from, string $to, float $at): bool
    {
        return Process::timeout(60)->run([
            'ffmpeg', '-y', '-v', 'error', '-ss', number_format($at, 2, '.', ''), '-i', $from,
            '-frames:v', '1', '-q:v', '3', $to,
        ])->successful() && is_file($to) && filesize($to) > 0;
    }
}
