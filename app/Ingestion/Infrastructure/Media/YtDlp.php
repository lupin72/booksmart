<?php

namespace App\Ingestion\Infrastructure\Media;

use Booksmart\Contracts\Ingestion\ExtractionFailed;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Process;
use JsonException;
use RuntimeException;

/**
 * Reads a recording's metadata and downloads its audio with yt-dlp.
 *
 * Only the extractors of known sites are allowed for site URLs (no generic
 * extractor fetching arbitrary pages); direct links to media files need the
 * generic one. The URL has already passed the guarded HTTP client's checks.
 */
final readonly class YtDlp
{
    public function __construct(private Config $config) {}

    /**
     * @throws ExtractionFailed when yt-dlp cannot read the recording
     */
    public function recording(string $url): Recording
    {
        $result = Process::timeout(120)->run([
            ...$this->command($url),
            '--dump-single-json',
            '--skip-download',
            $url,
        ]);

        if ($result->failed()) {
            throw new ExtractionFailed('The recording could not be read: it may be private, removed or not available here.');
        }

        try {
            $info = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $info = null;
        }

        if (! is_array($info)) {
            throw new ExtractionFailed('The recording could not be read: it may be private, removed or not available here.');
        }

        return Recording::fromYtDlp($info);
    }

    /**
     * Download the best audio of the recording into the directory.
     *
     * @return string the downloaded file
     *
     * @throws RuntimeException when the download fails (worth retrying)
     */
    public function downloadAudio(string $url, string $directory): string
    {
        $maxDuration = $this->config->integer('booksmart.media.max_duration_seconds');

        Process::timeout($this->config->integer('booksmart.media.download_timeout'))->run([
            ...$this->command($url),
            '--format', 'bestaudio/best',
            '--max-filesize', (string) $this->config->integer('booksmart.media.max_download_bytes'),
            '--match-filters', "!is_live & duration <=? {$maxDuration}",
            '--no-part',
            '--output', $directory.'/audio.%(ext)s',
            $url,
        ])->throw();

        return glob($directory.'/audio.*')[0]
            ?? throw new RuntimeException('yt-dlp did not download any audio.');
    }

    /**
     * @return list<string>
     */
    private function command(string $url): array
    {
        $command = [
            $this->config->string('booksmart.media.yt_dlp'),
            '--no-config',
            '--no-playlist',
            '--no-cache-dir',
            '--no-warnings',
            '--no-progress',
            '--socket-timeout', '30',
        ];

        if (! MediaUrl::isFile($url, $this->extensions())) {
            $command = [...$command, '--use-extractors', 'default,-generic'];
        }

        $runtime = $this->config->get('booksmart.media.js_runtime');

        if (is_string($runtime) && $runtime !== '') {
            $command = [...$command, '--js-runtimes', $runtime];
        }

        return $command;
    }

    /**
     * @return list<string>
     */
    private function extensions(): array
    {
        /** @var list<string> */
        return $this->config->array('booksmart.media.file_extensions');
    }
}
