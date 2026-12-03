<?php

namespace App\Http\Controllers\API\V1\TOS;

use App\Http\Controllers\Controller;
use App\Http\Resources\API\V1\TOS\DeploymentResource;
use App\Models\TOS\Deployment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @tags TOS Deployments
 */
class DeploymentController extends Controller
{
    /**
     * List all TOS Deployments
     *
     * Returns a paginated list of Deployments (where Companies set up), each keyed by the Fate suit the Defender flips.
     *
     * @queryParam search string Filter by name. Example: Confrontation
     * @queryParam suit string Filter by Fate suit (R, C, T, M). Example: R
     * @queryParam per_page int Number of results per page (max 100). Example: 50
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Deployment::query()
            ->when($request->query('search'), fn ($q, $search) => $q->whereSearch('name', $search))
            ->when($request->query('suit'), fn ($q, $suit) => $q->where('suit', strtoupper((string) $suit)))
            ->orderBy('sort_order')
            ->orderBy('name');

        return DeploymentResource::collection(
            $query->paginate(min((int) $request->query('per_page', 50), 100))
        );
    }

    /**
     * Get a single TOS Deployment
     */
    public function show(Deployment $deployment): DeploymentResource
    {
        return new DeploymentResource($deployment);
    }
}
