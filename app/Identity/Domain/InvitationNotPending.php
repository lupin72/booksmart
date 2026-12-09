<?php

namespace App\Identity\Domain;

use DomainException;

/**
 * The invitation was already accepted, has expired, or does not exist.
 */
final class InvitationNotPending extends DomainException
{
    public function __construct()
    {
        parent::__construct('This invitation is no longer valid.');
    }
}
