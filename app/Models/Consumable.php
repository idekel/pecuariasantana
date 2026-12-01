<?php

namespace App\Models;

use App\Enums\ConsumableMovementType;
use App\Exceptions\InsufficientConsumableStockException;
use Database\Factories\ConsumableFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'unit', 'quantity'])]
class Consumable extends Model
{
    /** @use HasFactory<ConsumableFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'float',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(ConsumableMovement::class);
    }

    /**
     * Add material to inventory and record the movement, optionally with what was paid for it.
     */
    public function addStock(User $user, int|float $quantity, ?string $note = null, int|float|null $cost = null): ConsumableMovement
    {
        return $this->recordMovement($user, ConsumableMovementType::Addition, $quantity, $note, $cost);
    }

    /**
     * Remove material from inventory and record the movement.
     */
    public function subtractStock(User $user, int|float $quantity, ?string $note = null): ConsumableMovement
    {
        if ($quantity > $this->quantity) {
            throw InsufficientConsumableStockException::forConsumable($this, $quantity);
        }

        return $this->recordMovement($user, ConsumableMovementType::Subtraction, $quantity, $note);
    }

    /**
     * Apply a stock movement to this consumable and persist a ledger entry for it.
     */
    private function recordMovement(User $user, ConsumableMovementType $type, int|float $quantity, ?string $note, int|float|null $cost = null): ConsumableMovement
    {
        return DB::transaction(function () use ($user, $type, $quantity, $note, $cost) {
            $this->increment('quantity', $type->sign() * $quantity);

            return $this->movements()->create([
                'user_id' => $user->id,
                'type' => $type,
                'quantity' => $quantity,
                'cost' => $cost,
                'note' => $note,
            ]);
        });
    }
}
