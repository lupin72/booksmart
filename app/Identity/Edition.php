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
}
