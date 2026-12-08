<?php

namespace App\Identity\Application;

use RuntimeException;

final class AlreadyAMember extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This person is already a Member of the Workspace.');
    }
}
