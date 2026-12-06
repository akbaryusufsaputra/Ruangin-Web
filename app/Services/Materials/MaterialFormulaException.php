<?php

namespace App\Services\Materials;

use RuntimeException;

/** A formula the app would also reject. $errorCode matches the app's FormulaErrorCode names. */
class MaterialFormulaException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly ?int $position = null,
    ) {
        parent::__construct($message);
    }
}
