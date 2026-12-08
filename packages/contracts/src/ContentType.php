<?php

namespace Booksmart\Contracts;

/**
 * What a Bookmark points at.
 */
enum ContentType: string
{
    case Article = 'article';
    case Video = 'video';
    case Pdf = 'pdf';
    case Post = 'post';
}
