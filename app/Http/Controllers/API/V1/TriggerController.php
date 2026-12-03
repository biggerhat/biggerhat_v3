<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\API\V1\TriggerResource;
use App\Models\Trigger;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @tags Triggers
 */
class TriggerController extends Controller
{
    /**
     * List all triggers
     *
     * Returns a paginated list of triggers, optionally filtered by name.
     *
     * @queryParam search string Filter triggers by name. Example: Critical Strike
     * @queryParam include string Pass `spoiler` to also get content that is revealed but not released yet; each item's `release_status` says which. Left out, only released content is returned. Example: spoiler
     * @queryParam per_page int Number of results per page (max 100). Example: 15
     */
    #[QueryParameter('include', description: 'Pass `spoiler` to also get content that is revealed but not released yet; each item has a `release_status`. Left out, only released content is returned. Beta content is never returned.', type: 'string', example: 'spoiler')]
    public function index(Request $request): AnonymousResourceCollection
    {
        $triggers = Trigger::standard()
            ->when($request->query('search'), fn ($q, $search) => $q->whereSearch('name', $search))
            ->orderBy('name')
            ->paginate(min((int) $request->query('per_page', 15), 100));

        return TriggerResource::collection($triggers);
    }

    /**
     * Get a single trigger
     *
     * Returns a single trigger with its associated actions.
     */
    #[QueryParameter('include', description: 'Pass `spoiler` to also get content that is revealed but not released yet; each item has a `release_status`. Left out, only released content is returned. Beta content is never returned.', type: 'string', example: 'spoiler')]
    public function show(Trigger $trigger): TriggerResource
    {
        $trigger->loadMissing('actions');

        return new TriggerResource($trigger);
    }
}
