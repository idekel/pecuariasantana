<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientConsumableStockException;
use App\Http\Resources\ConsumableMovementResource;
use App\Models\Consumable;
use App\Models\ConsumableMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class ConsumableMovementController extends Controller
{
    /**
     * List the stock movement history for a consumable.
     */
    public function index(Request $request, Consumable $consumable): AnonymousResourceCollection
    {
        abort_unless($consumable->project->hasAccess($request->user()), 403);

        return ConsumableMovementResource::collection(
            $consumable->movements()->latest()->get()
        );
    }

    /**
     * Add material to a consumable's inventory.
     */
    public function add(Request $request, Consumable $consumable): JsonResponse
    {
        abort_unless($consumable->project->hasAccess($request->user()), 403);

        $data = $this->validated($request);

        $movement = $consumable->addStock($request->user(), $data['quantity'], $data['note'] ?? null);

        return $this->respond($movement, $consumable);
    }

    /**
     * Subtract material from a consumable's inventory.
     */
    public function subtract(Request $request, Consumable $consumable): JsonResponse
    {
        abort_unless($consumable->project->hasAccess($request->user()), 403);

        $data = $this->validated($request);

        try {
            $movement = $consumable->subtractStock($request->user(), $data['quantity'], $data['note'] ?? null);
        } catch (InsufficientConsumableStockException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        }

        return $this->respond($movement, $consumable);
    }

    /**
     * Validate the request payload for a stock movement.
     *
     * @return array{quantity: int|float, note: string|null}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /**
     * Build the created-movement response, including the consumable's resulting stock level.
     */
    private function respond(ConsumableMovement $movement, Consumable $consumable): JsonResponse
    {
        $movement->setRelation('consumable', $consumable);

        return (new ConsumableMovementResource($movement))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
