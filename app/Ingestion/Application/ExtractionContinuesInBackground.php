<?php

namespace App\Ingestion\Application;

use Booksmart\Contracts\Ingestion\ExtractionFailed;

/**
 * Thrown by a core extractor whose work goes on in other queued jobs (the
 * chunked transcription of a recording): there is no Content yet, but this is
 * not a failure. The Bookmark stays Extracting; the Extraction step runs
 * again when that work is done and then completes. Internal to the core.
 */
final class ExtractionContinuesInBackground extends ExtractionFailed {}
