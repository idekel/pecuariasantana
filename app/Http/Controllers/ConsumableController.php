<?php

namespace App\Http\Controllers;

use App\Enums\ExpenseType;
use App\Http\Resources\ConsumableResource;
use App\Models\Consumable;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
     * Value of a project's unused consumable stock at the start and end of a date range, and the
     * change between them. Days are taken in the client's `timezone` (default: the app's).
     */
    public function stockValue(Request $request, Project $project): JsonResponse
    {
        abort_unless($project->hasAccess($request->user()), 403);

        $data = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'timezone' => ['nullable', 'timezone:all'],
        ]);

        $timezone = $data['timezone'] ?? config('app.timezone');
        $rangeStart = Carbon::parse($data['start_date'], $timezone)->startOfDay();
        $rangeEnd = Carbon::parse($data['end_date'], $timezone)->addDay()->startOfDay();

        $consumables = $project->consumables()->with('movements')->get();
        $opening = $consumables->sum(fn (Consumable $consumable) => $consumable->stockValueBefore($rangeStart));
        $closing = $consumables->sum(fn (Consumable $consumable) => $consumable->stockValueBefore($rangeEnd));

        return response()->json([
            'project_id' => $project->id,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'opening_value' => round($opening, 2),
            'closing_value' => round($closing, 2),
            'change' => round($closing - $opening, 2),
        ]);
    }

    /**
     * Create a named consumable for a project, optionally with an opening stock level. Opening stock is
     * recorded as the first addition in the movement history, carrying its `cost` if given. When
     * `record_expense` is set, an expense for the cost is recorded in the same transaction, dated
     * `expense_incurred_on` (the client's local date) or today.
     */
    public function store(Request $request, Project $project): JsonResponse
    {
        abort_unless($project->hasAccess($request->user()), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:50'],
            'quantity' => ['nullable', 'numeric', 'min:0', 'required_with:cost', Rule::when($request->filled('cost'), ['gt:0'])],
            'cost' => ['nullable', 'numeric', 'min:0', 'required_if_accepted:record_expense'],
            'record_expense' => ['sometimes', 'boolean'],
            'expense_type' => ['required_if_accepted:record_expense', Rule::enum(ExpenseType::class)],
            'expense_incurred_on' => ['nullable', 'date'],
        ]);

        $consumable = DB::transaction(function () use ($request, $project, $data) {
            $consumable = $project->consumables()->create([
                'name' => $data['name'],
                'unit' => $data['unit'] ?? null,
                'quantity' => 0,
            ]);

            if (($data['quantity'] ?? 0) > 0) {
                $consumable->addStock($request->user(), $data['quantity'], null, $data['cost'] ?? null);
            }

            if ($request->boolean('record_expense')) {
                $project->recordExpense($request->user(), $data['cost'], $data['expense_type'], $data['expense_incurred_on'] ?? today()->toDateString(), $consumable->name);
            }

            return $consumable;
        });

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
