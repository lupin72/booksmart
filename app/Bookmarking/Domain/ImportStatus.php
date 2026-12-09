<?php

namespace App\Bookmarking\Domain;

enum ImportStatus: string
{
    case Running = 'running';
    case Finished = 'finished';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
