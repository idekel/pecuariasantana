<?php

namespace App\Enums;

enum BirdDeathCause: string
{
    case Disease = 'disease';
    case Predator = 'predator';
    case Heat = 'heat';
    case Injury = 'injury';
    case Unknown = 'unknown';
    case Other = 'other';
}
