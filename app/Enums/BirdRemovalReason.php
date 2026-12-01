<?php

namespace App\Enums;

enum BirdRemovalReason: string
{
    case Sold = 'sold';
    case Slaughtered = 'slaughtered';
    case Culled = 'culled';
    case Other = 'other';
}
