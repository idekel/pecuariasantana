<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BirdMovementResource extends JsonResource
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
            'project_id' => $this->project_id,
            'user_id' => $this->user_id,
            'type' => $this->type->value,
            'quantity' => $this->quantity,
            'occurred_on' => $this->occurred_on->toDateString(),
            'cause' => $this->cause?->value,
            'reason' => $this->reason?->value,
            'cost' => $this->cost,
            'note' => $this->note,
            'created_at' => $this->created_at,
        ];
    }
}
