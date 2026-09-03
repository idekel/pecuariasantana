<?php

namespace App\Enums;

enum ConsumableMovementType: string
{
    case Addition = 'addition';
    case Subtraction = 'subtraction';

    /**
     * The signed multiplier this movement type applies to a stock quantity.
     */
    public function sign(): int
    {
        return match ($this) {
            self::Addition => 1,
            self::Subtraction => -1,
        };
    }
}
