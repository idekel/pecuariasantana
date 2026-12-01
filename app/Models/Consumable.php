<?php

namespace App\Models;

use App\Enums\ConsumableMovementType;
use App\Exceptions\InsufficientConsumableStockException;
use Database\Factories\ConsumableFactory;
use DateTimeInterface;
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
     * Value of the stock on hand just before `$moment`, at the average cost per unit of the costed
     * additions made before then. Additions without a cost don't count toward the average, and stock
     * with no costed additions yet is worth nothing. Expects `movements` to be loaded.
     */
    public function stockValueBefore(DateTimeInterface $moment): float
    {
        if ($this->created_at >= $moment) {
            return 0.0;
        }

        [$before, $after] = $this->movements->partition(fn (ConsumableMovement $movement) => $movement->created_at < $moment);

        // Walk back from the current level so stock set without a movement (opening stock on
        // consumables created before opening stock was recorded as an addition) is included.
        $quantity = $this->quantity - $after->sum(fn (ConsumableMovement $movement) => $movement->type->sign() * $movement->quantity);

        $costed = $before->filter(fn (ConsumableMovement $movement) => $movement->type === ConsumableMovementType::Addition && $movement->cost !== null);
        $costedQuantity = $costed->sum('quantity');

        if ($quantity <= 0 || $costedQuantity <= 0) {
            return 0.0;
        }

        return $quantity * $costed->sum('cost') / $costedQuantity;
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
