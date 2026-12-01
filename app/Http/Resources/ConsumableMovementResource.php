<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConsumableMovementResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'consumable_id' => $this->consumable_id,
            'user_id' => $this->user_id,
            'type' => $this->type->value,
            'quantity' => $this->quantity,
            'cost' => $this->cost,
            'note' => $this->note,
            'created_at' => $this->created_at,
            'consumable' => new ConsumableResource($this->whenLoaded('consumable')),
        ];
    }
}
