<?php

namespace App\Enrichment\Domain;

/**
 * What a Custom Field holds in the Digest: one text, or a list of short items.
 */
enum CustomFieldType: string
{
    case Text = 'text';
    case List = 'list';
}
