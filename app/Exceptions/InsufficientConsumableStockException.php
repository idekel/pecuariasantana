<?php

namespace App\Exceptions;

use App\Models\Consumable;
use InvalidArgumentException;

class InsufficientConsumableStockException extends InvalidArgumentException
{
    public static function forConsumable(Consumable $consumable, int|float $requested): self
    {
        return new self(sprintf(
            'Cannot subtract [%s] from consumable [%s]; only [%s] in stock.',
            $requested,
            $consumable->name,
            $consumable->quantity,
        ));
    }
}
