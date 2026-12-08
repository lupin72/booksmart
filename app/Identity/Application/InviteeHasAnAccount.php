<?php

namespace App\Identity\Application;

use RuntimeException;

final class InviteeHasAnAccount extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('An account with this email already exists: log in to accept the invitation.');
    }
}
