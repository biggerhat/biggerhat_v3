<?php

namespace App\Http\Controllers;

use App\Models\CrewBuild;
use App\Support\Tabletop\CharacterSearch;
use App\Support\Tabletop\TabletopAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The signed-in player's saved crews for the tabletop sandbox: the list to pick from, and the cards of one crew to put on the table. */
class TabletopCrewsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(TabletopAccess::allows($request->user()), 404);

        $crews = CrewBuild::query()
            ->where('user_id', $request->user()->id)
            ->where('is_archived', false)
            ->with('master:id,display_name,faction,count,has_totem_id', 'master.totem:id,count')
            ->latest('updated_at')
            ->limit(100)
            ->get(['id', 'name', 'faction', 'master_id', 'crew_data', 'custom_crew_data', 'encounter_size', 'share_code']);

        return response()->json(['crews' => $crews->map(fn (CrewBuild $b) => [
            'id' => $b->id,
            'name' => $b->name,
            'faction' => $b->faction->label(),
            'master' => $b->master?->display_name,
            'size' => $b->encounter_size,
            'models' => $b->modelCount(),
        ])->all()]);
    }

    public function show(Request $request, CrewBuild $crewBuild): JsonResponse
    {
        abort_unless(TabletopAccess::allows($request->user()), 404);
        abort_unless($crewBuild->user_id === $request->user()->id, 404);

        return response()->json([
            'name' => $crewBuild->name,
            'characters' => CharacterSearch::forCrew($crewBuild),
            // custom models have no card to read, so they are left off: say how many
            'skipped' => count($crewBuild->custom_crew_data ?? []),
        ]);
    }
}
