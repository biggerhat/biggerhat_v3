<?php

namespace App\Http\Controllers\API\V1\TOS;

use App\Enums\GameSystemEnum;
use App\Http\Controllers\Controller;
use App\Http\Resources\API\V1\TOS\PackageResource;
use App\Models\Package;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @tags TOS Packages
 */
class PackageController extends Controller
{
    /**
     * List all TOS Packages
     *
     * Returns a paginated list of boxes and blisters sold for The Other Side (including crossover packages sold for both games).
     *
     * @queryParam search string Filter packages by name. Example: King's Empire Starter
     * @queryParam allegiance string Filter to packages containing a unit of this allegiance slug. Example: kings-empire
     * @queryParam per_page int Number of results per page (max 100). Example: 24
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Package::query()
            ->whereIn('game_system', [GameSystemEnum::Tos, GameSystemEnum::Both])
            ->when($request->query('search'), fn ($q, $search) => $q->whereSearch('name', $search))
            ->when($request->query('allegiance'), fn ($q, $slug) => $q->whereHas(
                'tosUnits.allegiances',
                fn ($qq) => $qq->where('tos_allegiances.slug', $slug)
            ))
            ->orderBy('name');

        return PackageResource::collection(
            $query->paginate(min((int) $request->query('per_page', 24), 100))
        );
    }

    /**
     * Get a single TOS Package
     *
     * Returns a package with the units it contains and its store links.
     */
    public function show(Package $package): PackageResource
    {
        abort_unless(in_array($package->game_system, [GameSystemEnum::Tos, GameSystemEnum::Both], true), 404);

        $package->loadMissing(['tosUnits', 'storeLinks']);

        return new PackageResource($package);
    }
}
