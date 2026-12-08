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

];
