<?php

namespace App\Exceptions;

use App\Models\Project;
use InvalidArgumentException;

class InsufficientBirdCountException extends InvalidArgumentException
{
    public static function forProject(Project $project, int $requested, int $available): self
    {
        return new self(sprintf(
            'Cannot take [%d] birds out of project [%s]; only [%d] on hand.',
            $requested,
            $project->name,
            $available,
        ));
    }
}
