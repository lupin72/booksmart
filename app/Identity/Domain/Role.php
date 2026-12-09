<?php

namespace App\Identity\Domain;

/**
 * A Member's role in a Workspace.
 */
enum Role: string
{
    case Owner = 'owner';
    case Member = 'member';
}
