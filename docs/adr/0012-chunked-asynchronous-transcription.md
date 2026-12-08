# Audio is transcribed in parallel chunks, then discarded

Video and audio Bookmarks are downloaded with `yt-dlp`, split with `ffmpeg` into ~10-minute chunks, transcribed in parallel as a job batch through a `Transcriber` (first implementation: `laravel/ai` with Groq or OpenAI; local Whisper later as a Plugin), and stitched into one Transcript. Chunking keeps each request under provider size limits and lets 3-hour recordings finish in reasonable time. The audio is deleted afterwards; only the Transcript is kept.

## Consequences

- `yt-dlp` and `ffmpeg` must exist on queue workers. Whether Laravel Cloud workers allow them is still unverified; if not, transcription runs on workers with a custom image.
