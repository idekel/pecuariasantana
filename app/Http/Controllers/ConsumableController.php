<?php

namespace App\Http\Controllers;

use App\Http\Resources\ConsumableResource;
use App\Models\Consumable;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ConsumableController extends Controller
{
    /**
     * List the consumables tracked for a project.
     */
    public function index(Request $request, Project $project): AnonymousResourceCollection
    {
        abort_unless($project->hasAccess($request->user()), 403);

        return ConsumableResource::collection(
            $project->consumables()->orderBy('name')->get()
        );
    }

    /**
     * Create a named consumable for a project, optionally with an opening stock level.
     */
    public function store(Request $request, Project $project): JsonResponse
    {
        abort_unless($project->hasAccess($request->user()), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:50'],
            'quantity' => ['nullable', 'numeric', 'min:0'],
        ]);

        $consumable = $project->consumables()->create([
            'name' => $data['name'],
            'unit' => $data['unit'] ?? null,
            'quantity' => $data['quantity'] ?? 0,
        ]);

        return (new ConsumableResource($consumable))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Show a single consumable.
     */
    public function show(Request $request, Consumable $consumable): ConsumableResource
    {
        abort_unless($consumable->project->hasAccess($request->user()), 403);

        return new ConsumableResource($consumable);
    }

    /**
     * Rename a consumable or adjust its unit label.
     */
    public function update(Request $request, Consumable $consumable): ConsumableResource
    {
        abort_unless($consumable->project->hasAccess($request->user()), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:50'],
        ]);

        $consumable->update([
            'name' => $data['name'],
            'unit' => $data['unit'] ?? null,
        ]);

        return new ConsumableResource($consumable);
    }
}
