<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\API\V1\MarkerResource;
use App\Models\Marker;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @tags Markers
 */
class MarkerController extends Controller
{
    /**
     * List all markers
     *
     * Returns a paginated list of markers, optionally filtered by name.
     *
     * @queryParam search string Filter markers by name. Example: Scrap
     * @queryParam include string Pass `spoiler` to also get content that is revealed but not released yet; each item's `release_status` says which. Left out, only released content is returned. Example: spoiler
     * @queryParam per_page int Number of results per page (max 100). Example: 15
     */
    #[QueryParameter('include', description: 'Pass `spoiler` to also get content that is revealed but not released yet; each item has a `release_status`. Left out, only released content is returned. Beta content is never returned.', type: 'string', example: 'spoiler')]
    public function index(Request $request): AnonymousResourceCollection
    {
        $markers = Marker::query()
            ->when($request->query('search'), fn ($q, $search) => $q->whereSearch('name', $search))
            ->orderBy('name')
            ->paginate(min((int) $request->query('per_page', 15), 100));

        return MarkerResource::collection($markers);
    }

    /**
     * Get a single marker
     *
     * Returns a single marker with its associated terrains.
     */
    #[QueryParameter('include', description: 'Pass `spoiler` to also get content that is revealed but not released yet; each item has a `release_status`. Left out, only released content is returned. Beta content is never returned.', type: 'string', example: 'spoiler')]
    public function show(Marker $marker): MarkerResource
    {
        $marker->loadMissing('terrains');

        return new MarkerResource($marker);
    }
}
