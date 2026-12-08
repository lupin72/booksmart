<?php

namespace Booksmart\Contracts\Ingestion;

use RuntimeException;

/**
 * Extraction cannot produce Content for this URL. The message is the reason
 * shown to the Member on the Failed Bookmark, so keep it short and clear.
 */
class ExtractionFailed extends RuntimeException {}
