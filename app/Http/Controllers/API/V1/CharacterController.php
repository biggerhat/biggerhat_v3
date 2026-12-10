<?php

namespace App\Http\Controllers\API\V1;

use App\Enums\GameModeTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Resources\API\V1\CharacterResource;
use App\Models\Character;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * @tags Characters
 */
class CharacterController extends Controller
{
    /**
     * List all characters
     *
     * Returns a paginated list of visible characters with their miniatures, keywords, characteristics, and totem.
     *
     * @queryParam search string Filter characters by name, display name, or nicknames. Example: Rasputina
     * @queryParam include string Pass `spoiler` to also get content that is revealed but not released yet; each item's `release_status` says which. Left out, only released content is returned. Example: spoiler
     * @queryParam faction string Filter by faction enum value. Example: arcanists
     * @queryParam station string Filter by station enum value. Example: master
     * @queryParam game_mode_type string Filter by game mode type (standard, campaign, cooperative). Defaults to standard. Example: standard
     * @queryParam per_page int Number of results per page (max 100). Example: 15
     */
    #[QueryParameter('include', description: 'Pass `spoiler` to also get content that is revealed but not released yet; each item has a `release_status`. Left out, only released content is returned. Beta content is never returned.', type: 'string', example: 'spoiler')]
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $request->query('search');
        $gameMode = GameModeTypeEnum::tryFrom($request->query('game_mode_type', 'standard')) ?? GameModeTypeEnum::Standard;

        $query = Character::forGameMode($gameMode)
            ->where('is_hidden', false)
            ->with(['miniatures', 'keywords', 'characteristics', 'totem'])
            ->when($request->query('faction'), fn ($q, $faction) => $q->where('faction', $faction))
            ->when($request->query('station'), fn ($q, $station) => $q->where('station', $station))
            ->when($search, fn ($q) => $q->where(function ($q) use ($search) {
                $q->whereSearch('name', $search)
                    ->orWhereSearch('display_name', $search)
                    ->orWhereSearch('nicknames', $search);
            }));

        // When searching, prioritize exact name/display_name matches, then prefix matches, then substring.
        if ($search) {
            $query->orderBy(DB::raw('CASE
                WHEN LOWER(name) = LOWER(?) THEN 0
                WHEN LOWER(display_name) = LOWER(?) THEN 0
                WHEN LOWER(name) LIKE LOWER(?) THEN 1
                WHEN LOWER(display_name) LIKE LOWER(?) THEN 1
                ELSE 2
            END'))->addBinding([$search, $search, $search.'%', $search.'%'], 'order');
        }

        $characters = $query
            ->orderBy('name')
            ->paginate(min((int) $request->query('per_page', 15), 100));

        return CharacterResource::collection($characters);
    }

    /**
     * Get a single character
     *
     * Returns a character with all related data including miniatures, keywords, characteristics, totem, actions, triggers, abilities, markers, tokens, and character upgrades.
     */
    #[QueryParameter('include', description: 'Pass `spoiler` to also get content that is revealed but not released yet; each item has a `release_status`. Left out, only released content is returned. Beta content is never returned.', type: 'string', example: 'spoiler')]
    public function show(Character $character): CharacterResource
    {
        abort_if($character->is_hidden, 404);

        $character->loadMissing(['miniatures', 'keywords', 'characteristics', 'totem', 'actions.triggers', 'abilities', 'markers', 'tokens', 'characterUpgrades']);

        return new CharacterResource($character);
    }
}
