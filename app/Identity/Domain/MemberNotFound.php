<?php

namespace App\Identity\Domain;

use DomainException;

final class MemberNotFound extends DomainException
{
    public function __construct()
    {
        parent::__construct('The user is not a Member of this Workspace.');
    }
}
