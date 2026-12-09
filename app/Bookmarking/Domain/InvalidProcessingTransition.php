<?php

namespace App\Bookmarking\Domain;

use LogicException;

final class InvalidProcessingTransition extends LogicException
{
    public static function cannot(string $action, ProcessingStep $step, ProcessingState $from): self
    {
        return new self("Cannot {$action} the {$step->value} step of a Bookmark that is {$from->value}.");
    }

    public static function cannotFrom(string $action, ProcessingState $from): self
    {
        return new self("Cannot {$action} a Bookmark that is {$from->value}.");
    }
}
