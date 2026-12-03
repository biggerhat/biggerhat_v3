<?php

namespace App\Http\Controllers\API\V1\TOS;

use App\Http\Controllers\Controller;
use App\Http\Resources\API\V1\TOS\OperationResource;
use App\Models\TOS\Operation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @tags TOS Operations
 */
class OperationController extends Controller
{
    /**
     * List all TOS Operations
     *
     * Returns a paginated list of Operations (the scenario a game is played for), the TOS analog of Malifaux strategies.
     *
     * @queryParam search string Filter by name. Example: Fields of Glory
     * @queryParam source string Filter by exact source. Example: Core Rulebook
     * @queryParam per_page int Number of results per page (max 100). Example: 50
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Operation::query()
            ->when($request->query('search'), fn ($q, $search) => $q->whereSearch('name', $search))
            ->when($request->query('source'), fn ($q, $source) => $q->where('source', $source))
            ->orderBy('sort_order')
            ->orderBy('name');

        return OperationResource::collection(
            $query->paginate(min((int) $request->query('per_page', 50), 100))
        );
    }

    /**
     * Get a single TOS Operation
     */
    public function show(Operation $operation): OperationResource
    {
        return new OperationResource($operation);
    }
}
