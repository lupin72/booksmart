<?php

/*
| ADR-0006: booksmart/contracts is the only surface a Plugin needs, and the
| contracts package itself depends on nothing (no framework, no core).
*/

arch('Plugins use booksmart/contracts, never the core')
    ->expect('Booksmart\Plugins')
    ->not->toUse(['App', 'Database', 'Tests']);

arch('booksmart/contracts depends on no framework and no core code')
    ->expect('Booksmart\Contracts')
    ->not->toUse(['App', 'Illuminate', 'Laravel']);
