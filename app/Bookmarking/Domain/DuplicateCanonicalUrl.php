<?php

namespace App\Bookmarking\Domain;

use RuntimeException;

/**
 * Two Captures of the same Canonical URL raced; the other one was saved first.
 */
final class DuplicateCanonicalUrl extends RuntimeException {}
