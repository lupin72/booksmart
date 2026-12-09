<?php

namespace Tests\Support;

use PHPUnit\Framework\ExpectationFailedException;

/**
 * Browser assertions that wait. The browser plugin's assertSee() looks at
 * the page once, so after anything asynchronous (an Inertia visit, a live
 * update, a slow request while the whole suite runs) it can look before the
 * page has changed. These retry until a deadline instead.
 */
final class Eventually
{
    /**
     * Wait until the page shows the text; fail after `$seconds`.
     *
     * @template TPage of object
     *
     * @param  TPage  $page  a page from visit()
     * @return TPage
     */
    public static function see(object $page, string $text, float $seconds = 15.0): object
    {
        $deadline = microtime(true) + $seconds;

        while (true) {
            try {
                return $page->assertSee($text);
            } catch (ExpectationFailedException $e) {
                if (microtime(true) > $deadline) {
                    throw $e;
                }

                $page->wait(0.1);
            }
        }
    }
}
