<?php

namespace App\Search\Application;

use RuntimeException;

/**
 * Embeddings cannot be made for a Workspace and retrying will not help
 * (no usable credentials, or the provider rejected the key). The message is
 * meant for the Member.
 */
final class EmbeddingsUnavailable extends RuntimeException {}
