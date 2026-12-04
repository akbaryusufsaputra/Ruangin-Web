<?php

namespace App\Services\GooglePlay;

use RuntimeException;

/** A purchase the server refuses; the HTTP status is what the API answers the app. */
class PlayPurchaseException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
