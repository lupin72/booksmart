<?php

namespace App\Bookmarking\Application;

use RuntimeException;

/**
 * Thrown by a step's perform() when the step cannot succeed (retrying would
 * not help). The message is the reason shown on the Failed Bookmark.
 */
final class ProcessingStepFailed extends RuntimeException {}
