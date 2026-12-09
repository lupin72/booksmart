<?php

namespace App\Identity\Domain;

use DomainException;

/**
 * Only an Owner of the Workspace may do this (e.g. export or delete it).
 */
final class OwnerRequired extends DomainException
{
    public function __construct()
    {
        parent::__construct('Only an Owner of the Workspace can do this.');
    }
}
