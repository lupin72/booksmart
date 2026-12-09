<?php

namespace App\Bookmarking\Application;

use RuntimeException;

/**
 * The Bookmark does not exist in the Workspace (it may exist in another one,
 * which must not be revealed).
 */
final class BookmarkNotFound extends RuntimeException {}
