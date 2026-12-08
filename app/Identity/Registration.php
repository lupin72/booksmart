<?php

namespace App\Identity;

use Illuminate\Database\ConnectionInterface;

/**
 * Who may sign up: everyone on the SaaS; on a self-hosted installation only
 * the first user, who becomes the Instance Admin.
 */
final readonly class Registration
{
    public function __construct(private ConnectionInterface $db) {}

    public function isOpen(): bool
    {
        return Edition::current() === Edition::Saas || ! $this->hasUsers();
    }

    /**
     * Whether the user signing up now becomes the Instance Admin.
     */
    public function grantsInstanceAdmin(): bool
    {
        return Edition::current() === Edition::SelfHosted && ! $this->hasUsers();
    }

    /**
     * Serialise concurrent sign-ups until the surrounding transaction ends, so
     * two "first" users cannot both become Instance Admin.
     */
    public function lock(): void
    {
        $this->db->statement("select pg_advisory_xact_lock(hashtext('booksmart.registration'))");
    }

    private function hasUsers(): bool
    {
        return $this->db->table('users')->exists();
    }
}
