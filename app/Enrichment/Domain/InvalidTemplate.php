<?php

namespace App\Enrichment\Domain;

use DomainException;

/**
 * A Template change that breaks its rules; the message is shown to the Owner.
 */
final class InvalidTemplate extends DomainException {}
