<?php

namespace App\Identity\Domain;

use DomainException;

/**
 * A Workspace always keeps at least one Owner: the last one cannot be removed or demoted.
 */
final class LastOwnerRequired extends DomainException
{
    public function __construct()
    {
        parent::__construct('A Workspace needs at least one Owner: the last Owner cannot be removed or demoted.');
    }
}
