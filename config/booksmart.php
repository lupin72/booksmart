<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Edition
    |--------------------------------------------------------------------------
    |
    | "self-hosted": the first user to sign up becomes the Instance Admin and
    | public registration closes afterwards (further users join by invitation).
    | "saas": registration stays open; every sign-up gets a personal Workspace.
    |
    */

    'edition' => env('BOOKSMART_EDITION', 'self-hosted'),

    /*
    |--------------------------------------------------------------------------
    | Invitations
    |--------------------------------------------------------------------------
    |
    | How long an invitation link stays valid. Each link works once.
    |
    */

    'invitations' => [
        'expire_after_days' => (int) env('BOOKSMART_INVITATION_EXPIRE_DAYS', 7),
    ],

];
