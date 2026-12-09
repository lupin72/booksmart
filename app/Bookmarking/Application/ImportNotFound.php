<?php

namespace App\Bookmarking\Application;

use App\Bookmarking\Domain\ImportId;
use RuntimeException;

final class ImportNotFound extends RuntimeException
{
    public function __construct(ImportId $id)
    {
        parent::__construct("Import [{$id}] not found in this Workspace.");
    }
}
