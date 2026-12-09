<?php

namespace App\Ingestion\Infrastructure\Extractors;

use App\Ingestion\Application\ExtractionContinuesInBackground;
use App\Ingestion\Application\Transcription\TranscribeRecording;
use App\Ingestion\Infrastructure\Media\AudioChunks;
use App\Ingestion\Infrastructure\Media\AudioFiles;
use App\Ingestion\Infrastructure\Media\Duration;
use App\Ingestion\Infrastructure\Media\MediaUrl;
use App\Ingestion\Infrastructure\Media\Recording;
use App\Ingestion\Infrastructure\Media\RecordingStore;
use App\Ingestion\Infrastructure\Media\YtDlp;
use Booksmart\Contracts\ContentType;
use Booksmart\Contracts\Http\GuardedHttpClient;
use Booksmart\Contracts\Ingestion\ContentExtractor;
use Booksmart\Contracts\Ingestion\ExtractedContent;
use Booksmart\Contracts\Ingestion\ExtractionFailed;
use Booksmart\Contracts\Ingestion\ExtractionRequest;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Video and audio Bookmarks (ADR-0012). The first run reads the recording's
 * metadata, refuses live streams and recordings over the maximum duration,
 * and hands the download and the chunked transcription to background jobs.
 * When every chunk has its Transcript the step runs again, and this run
 * stitches them into the Transcript and deletes the audio.
 */
final readonly class MediaExtractor implements ContentExtractor
{
    public function __construct(
        private GuardedHttpClient $http,
        private YtDlp $ytDlp,
        private RecordingStore $recordings,
        private AudioChunks $chunks,
        private AudioFiles $files,
        private Config $config,
    ) {}

    public function priority(): int
    {
        return 50;
    }

    public function claims(ExtractionRequest $request): bool
    {
        /** @var list<string> $hosts */
        $hosts = $this->config->array('booksmart.media.hosts');
        /** @var list<string> $extensions */
        $extensions = $this->config->array('booksmart.media.file_extensions');

        return MediaUrl::isMedia($request->url, $hosts, $extensions);
    }

    public function extract(ExtractionRequest $request): ExtractedContent
    {
        $transcript = $this->chunks->transcript($request->bookmarkId);
        $recording = $this->recordings->find($request->bookmarkId);

        if ($transcript !== null && $recording !== null) {
            return $this->stitched($request, $recording, $transcript);
        }

        // yt-dlp fetches the URL itself: the guarded client first refuses
        // private addresses, on every redirect hop.
        $this->http->finalUrl($request->url);
        $url = $request->url;
        $recording = $this->ytDlp->recording($url);
        $this->ensureTranscribable($recording);
        $this->recordings->put($request->workspaceId, $request->bookmarkId, $recording);

        dispatch(new TranscribeRecording($request->bookmarkId, $request->workspaceId, $url, $recording->language));

        throw new ExtractionContinuesInBackground('The recording is being transcribed.');
    }

    private function ensureTranscribable(Recording $recording): void
    {
        $max = $this->config->integer('booksmart.media.max_duration_seconds');

        if ($recording->isLive) {
            throw new ExtractionFailed('Live streams cannot be transcribed. Save the recording once the stream has ended.');
        }

        if ($recording->durationSeconds !== null && $recording->durationSeconds > $max) {
            throw new ExtractionFailed(sprintf(
                'The recording is %s long; Booksmart transcribes recordings up to %s.',
                Duration::format($recording->durationSeconds),
                Duration::format($max),
            ));
        }
    }

    private function stitched(ExtractionRequest $request, Recording $recording, string $transcript): ExtractedContent
    {
        $this->files->delete($request->bookmarkId);
        $this->chunks->forget($request->bookmarkId);

        if ($transcript === '') {
            throw new ExtractionFailed('No speech was found in the recording.');
        }

        return new ExtractedContent(
            contentType: ContentType::Video,
            title: $recording->title !== '' ? $recording->title : (string) parse_url($request->url, PHP_URL_HOST),
            content: $transcript,
            author: $recording->channel,
            publishedAt: $recording->publishedOn,
            language: $recording->language,
            imageUrl: $recording->thumbnailUrl,
        );
    }
}
