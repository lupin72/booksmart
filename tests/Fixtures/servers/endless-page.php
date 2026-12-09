<?php

/*
| Router for `php -S`: a page sent without Content-Length, 64 KB every
| tenth of a second for about four seconds (2.5 MB in all), like a server
| that streams a huge or never-ending response. With ?size=small, a small
| page.
*/

header('Content-Type: text/html; charset=utf-8');

if (($_GET['size'] ?? '') === 'small') {
    echo '<html><body><p>A small page, read whole.</p></body></html>';

    return;
}

echo '<html><body>';

for ($i = 0; $i < 40; $i++) {
    echo '<p>'.str_repeat('a', 64 * 1024).'</p>';
    flush();
    usleep(100_000);
}

echo '</body></html>';
