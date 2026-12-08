<?php

namespace App\Bookmarking\Domain;

enum ProcessingState: string
{
    case Pending = 'pending';
    case Extracting = 'extracting';
    case Enriching = 'enriching';
    case Ready = 'ready';
    case Failed = 'failed';
}
