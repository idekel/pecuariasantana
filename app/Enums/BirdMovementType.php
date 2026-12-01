<?php

namespace App\Enums;

enum BirdMovementType: string
{
    case Addition = 'addition';
    case Death = 'death';
    case Removal = 'removal';

    /**
     * The signed multiplier this movement type applies to a project's bird count.
     */
    public function sign(): int
    {
        return match ($this) {
            self::Addition => 1,
            self::Death, self::Removal => -1,
        };
    }
}
