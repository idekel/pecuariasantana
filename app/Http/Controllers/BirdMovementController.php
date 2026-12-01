<?php

namespace App\Http\Controllers;

use App\Enums\BirdDeathCause;
use App\Enums\BirdRemovalReason;
use App\Enums\ExpenseType;
use App\Exceptions\InsufficientBirdCountException;
use App\Http\Resources\BirdMovementResource;
use App\Models\BirdMovement;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BirdMovementController extends Controller
{
    /**
     * The project's current bird count, with the totals added, dead and removed that make it up.
     */
    public function summary(Request $request, Project $project): JsonResponse
    {
        abort_unless($project->hasAccess($request->user()), 403);

        return response()->json([
            'data' => ['project_id' => $project->id] + $project->birdTotals(),
        ]);
    }

    /**
     * List the project's bird history, most recent first.
     */
    public function index(Request $request, Project $project): AnonymousResourceCollection
    {
        abort_unless($project->hasAccess($request->user()), 403);

        return BirdMovementResource::collection(
            $project->birdMovements()->latest('occurred_on')->latest('id')->get()
        );
    }

    /**
     * Record birds coming into the project, optionally with what was paid for them. When
     * `record_expense` is set, an expense for the cost is recorded in the same transaction, dated
     * `expense_incurred_on` (the client's local date) or the day the birds came in, with
     * `expense_comment` (the client's localized description) or an English default as its comment.
     */
    public function add(Request $request, Project $project): JsonResponse
    {
        abort_unless($project->hasAccess($request->user()), 403);

        $data = $this->validated($request) + $request->validate([
            'cost' => ['nullable', 'numeric', 'min:0', 'required_if_accepted:record_expense'],
            'record_expense' => ['sometimes', 'boolean'],
            'expense_type' => ['required_if_accepted:record_expense', Rule::enum(ExpenseType::class)],
            'expense_incurred_on' => ['nullable', 'date'],
            'expense_comment' => ['nullable', 'string', 'max:255'],
        ]);

        $movement = DB::transaction(function () use ($request, $project, $data) {
            $movement = $project->addBirds($request->user(), $data['quantity'], $data['occurred_on'], $data['note'] ?? null, $data['cost'] ?? null);

            if ($request->boolean('record_expense')) {
                $project->recordExpense(
                    $request->user(),
                    $data['cost'],
                    $data['expense_type'],
                    $data['expense_incurred_on'] ?? $data['occurred_on'],
                    $data['expense_comment'] ?? sprintf('%d birds', $data['quantity']),
                );
            }

            return $movement;
        });

        return $this->respond($movement, $project);
    }

    /**
     * Record birds that died, with the cause of death.
     */
    public function recordDeaths(Request $request, Project $project): JsonResponse
    {
        abort_unless($project->hasAccess($request->user()), 403);

        $data = $this->validated($request) + $request->validate([
            'cause' => ['required', Rule::enum(BirdDeathCause::class)],
        ]);

        $movement = $this->guardCount(
            fn () => $project->recordBirdDeaths($request->user(), $data['quantity'], $data['occurred_on'], $data['cause'], $data['note'] ?? null)
        );

        return $this->respond($movement, $project);
    }

    /**
     * Record birds leaving the project for a reason other than death.
     */
    public function remove(Request $request, Project $project): JsonResponse
    {
        abort_unless($project->hasAccess($request->user()), 403);

        $data = $this->validated($request) + $request->validate([
            'reason' => ['required', Rule::enum(BirdRemovalReason::class)],
        ]);

        $movement = $this->guardCount(
            fn () => $project->removeBirds($request->user(), $data['quantity'], $data['occurred_on'], $data['reason'], $data['note'] ?? null)
        );

        return $this->respond($movement, $project);
    }

    /**
     * Validate the fields every bird movement takes. `occurred_on` is the client's local date.
     *
     * @return array{quantity: int, occurred_on: string, note: string|null}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
            'occurred_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $data['quantity'] = (int) $data['quantity'];

        return $data;
    }

    /**
     * Run a movement that takes birds out, reporting a count that would go below zero as a
     * validation error on `quantity`.
     *
     * @param  callable(): BirdMovement  $action
     */
    private function guardCount(callable $action): BirdMovement
    {
        try {
            return $action();
        } catch (InsufficientBirdCountException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        }
    }

    /**
     * Build the created-movement response, including the project's resulting bird count.
     */
    private function respond(BirdMovement $movement, Project $project): JsonResponse
    {
        return (new BirdMovementResource($movement))
            ->additional(['bird_count' => $project->birdCount()])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
