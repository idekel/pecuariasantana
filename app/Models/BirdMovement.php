<?php

namespace App\Models;

use App\Enums\BirdDeathCause;
use App\Enums\BirdMovementType;
use App\Enums\BirdRemovalReason;
use Database\Factories\BirdMovementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A ledger entry for birds coming into or leaving a project. Deaths carry a `cause`, removals (sold,
 * slaughtered, culled...) a `reason`, and additions an optional `cost`.
 */
#[Fillable(['user_id', 'type', 'quantity', 'occurred_on', 'cause', 'reason', 'cost', 'note'])]
class BirdMovement extends Model
{
    /** @use HasFactory<BirdMovementFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => BirdMovementType::class,
            'cause' => BirdDeathCause::class,
            'reason' => BirdRemovalReason::class,
            'quantity' => 'integer',
            'cost' => 'float',
            'occurred_on' => 'date:Y-m-d',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
