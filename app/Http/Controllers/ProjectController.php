<?php

namespace App\Http\Controllers;

use App\Enums\ProjectType;
use App\Exceptions\CannotGrantAccessToOwnerException;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectController extends Controller
{
    /**
     * List the projects the authenticated user owns or has been granted access to.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $projects = Project::query()
            ->where('user_id', $user->id)
            ->orWhereHas('collaborators', fn ($query) => $query->whereKey($user->id))
            ->latest()
            ->get();

        return ProjectResource::collection($projects);
    }

    /**
     * Create a new project owned by the authenticated user.
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403, 'Only users with the owner role can create projects.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(ProjectType::class)],
        ]);

        $project = $request->user()->ownedProjects()->create($data);

        return (new ProjectResource($project))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Soft delete a project. Only the owner may do this.
     */
    public function destroy(Request $request, Project $project): Response
    {
        abort_unless($project->isOwnedBy($request->user()), 403);

        $project->delete();

        return response()->noContent();
    }

    /**
     * Grant a user access to the project, identified by their email. Only the owner may do this.
     */
    public function addCollaborator(Request $request, Project $project): Response
    {
        abort_unless($project->isOwnedBy($request->user()), 403);

        $data = $request->validate([
            'email' => ['required', 'email', Rule::exists('users', 'email')],
        ]);

        $user = User::where('email', $data['email'])->firstOrFail();

        try {
            $project->grantAccessTo($user, $request->user());
        } catch (CannotGrantAccessToOwnerException $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        }

        return response()->noContent();
    }

    /**
     * Compare total sold quantity against total yielded quantity for a project, in product units.
     */
    public function balance(Request $request, Project $project): JsonResponse
    {
        abort_unless($project->hasAccess($request->user()), 403);

        $totalYield = $project->yields()->sum('quantity');
        $totalSold = $project->sales()->sum('quantity');

        return response()->json([
            'project_id' => $project->id,
            'unit' => $project->type->yieldUnit(),
            'total_yield' => sprintf('%0.2f', $totalYield),
            'total_sold' => sprintf('%0.2f', $totalSold),
            'difference' => sprintf('%0.2f', $totalYield - $totalSold),
        ]);
    }

    /**
     * Value of the product (eggs or pounds) produced but not yet sold as of `end_date`: everything
     * yielded up to that day minus everything sold up to it, at the average sale price of the sales
     * up to it. A single snapshot, so a long range counts unsold product once.
     */
    public function unsoldValue(Request $request, Project $project): JsonResponse
    {
        abort_unless($project->hasAccess($request->user()), 403);

        $data = $request->validate([
            'end_date' => ['required', 'date'],
        ]);

        $totalYield = (float) $project->yields()->whereDate('produced_on', '<=', $data['end_date'])->sum('quantity');
        $sales = $project->sales()->whereDate('sold_on', '<=', $data['end_date']);
        $totalSold = (float) (clone $sales)->sum('quantity');
        $totalAmount = (float) (clone $sales)->sum('amount');

        $unsold = max($totalYield - $totalSold, 0);
        $averagePrice = $totalSold > 0 ? $totalAmount / $totalSold : 0;

        return response()->json([
            'project_id' => $project->id,
            'end_date' => $data['end_date'],
            'unit' => $project->type->yieldUnit(),
            'unsold_quantity' => round($unsold, 2),
            'average_price' => round($averagePrice, 4),
            'value' => round($unsold * $averagePrice, 2),
        ]);
    }
}
