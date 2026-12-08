<?php

namespace Booksmart\Contracts\Http;

use RuntimeException;

/**
 * A guarded fetch was refused or failed. The message is a reason fit to show
 * to the Member (it never contains response bodies).
 */
class FetchFailed extends RuntimeException {}
