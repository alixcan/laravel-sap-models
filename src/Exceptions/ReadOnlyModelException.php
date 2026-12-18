<?php

namespace Alixcan\SapModels\Exceptions;

use LogicException;

class ReadOnlyModelException extends LogicException
{
    public static function for(string $subject, string $operation): self
    {
        return new self("[{$subject}] is read-only: {$operation}() is not allowed.");
    }
}
