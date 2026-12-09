<?php

return [
    /*
    | The Meta Graph API version the Instagram oEmbed endpoint is called with.
    | Meta retires versions about two years after release: raise it here (or
    | with BOOKSMART_META_GRAPH_VERSION) without changing the Plugin.
    */
    'meta_graph_version' => env('BOOKSMART_META_GRAPH_VERSION', 'v23.0'),
];
