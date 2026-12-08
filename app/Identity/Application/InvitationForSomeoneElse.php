<?php

namespace App\Identity\Application;

use RuntimeException;

final class InvitationForSomeoneElse extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This invitation was sent to another email address.');
    }
}
