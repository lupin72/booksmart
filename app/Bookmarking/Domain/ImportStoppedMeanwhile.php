<?php

namespace App\Bookmarking\Domain;

use RuntimeException;

/**
 * The Import was saved as no longer running (finished, failed or cancelled)
 * after this copy of it was loaded, so this copy's progress is not saved.
 */
final class ImportStoppedMeanwhile extends RuntimeException
{
    public function __construct(ImportId $id)
    {
        parent::__construct("Import [{$id}] stopped while this copy of it was running.");
    }
}
