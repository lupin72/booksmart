<?php

namespace App\Identity;

enum Edition: string
{
    case SelfHosted = 'self-hosted';
    case Saas = 'saas';

    public static function current(): self
    {
        return self::from(config()->string('booksmart.edition'));
    }

    /**
     * Whether this installation is the hosted SaaS (not a self-hosted one).
     */
    public static function isSaas(): bool
    {
        return self::current() === self::Saas;
    }
}
