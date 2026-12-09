<?php

namespace App\Ingestion\Infrastructure\Media;

use Booksmart\Contracts\Ingestion\ExtractionFailed;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Process;

/**
 * Splits downloaded audio into chunks with ffmpeg: mono, 16 kHz (what speech
 * models expect), 48 kbps mp3, so a 10-minute chunk is about 3.6 MB, well
 * under the transcription providers' upload limits.
 */
final readonly class Ffmpeg
{
    public function __construct(private Config $config) {}

    /**
     * @return list<string> the chunk files, in order
     *
     * @throws ExtractionFailed when the audio cannot be split
     */
    public function split(string $audio, string $directory, int $chunkSeconds): array
    {
        $result = Process::timeout($this->config->integer('booksmart.media.download_timeout'))->run([
            $this->config->string('booksmart.media.ffmpeg'),
            '-nostdin', '-hide_banner', '-loglevel', 'error',
            '-i', $audio,
            '-vn', '-map', '0:a:0',
            '-ac', '1', '-ar', '16000',
            '-c:a', 'libmp3lame', '-b:a', '48k',
            '-f', 'segment', '-segment_time', (string) $chunkSeconds, '-reset_timestamps', '1',
            $directory.'/chunk-%03d.mp3',
        ]);

        $chunks = glob($directory.'/chunk-*.mp3') ?: [];
        sort($chunks);

        if ($result->failed() || $chunks === []) {
            throw new ExtractionFailed('The recording has no audio that can be transcribed.');
        }

        return $chunks;
    }
}
