<?php

namespace Booksmart\Contracts\Sources;

use RuntimeException;

/**
 * The uploaded file cannot be read as this Source. The message is shown to
 * the Member, so say what is wrong and what file is expected.
 */
class SourceUnreadable extends RuntimeException {}
