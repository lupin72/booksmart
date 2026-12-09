<?php

namespace App\Bookmarking\Domain;

use RuntimeException;

/**
 * The Bookmark was saved by someone else (a Member's request, a Processing
 * step) after it was loaded: load it again and apply the change once more.
 */
final class BookmarkChangedMeanwhile extends RuntimeException {}
