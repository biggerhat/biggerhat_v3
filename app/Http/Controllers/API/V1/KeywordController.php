<?php

namespace App\Http\Controllers\API\V1;

use App\Enums\GameModeTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Resources\API\V1\KeywordResource;
use App\Models\Keyword;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @tags Keywords
 */
class KeywordController extends Controller
{
    /**
     * List all keywords
     *
     * Returns a paginated list of keywords, optionally filtered by name.
     *
     * @queryParam search string Filter keywords by name. Example: December
     * @queryParam include string Pass `spoiler` to also get content that is revealed but not released yet; each item's `release_status` says which. Left out, only released content is returned. Example: spoiler
     * @queryParam game_mode_type string Filter by game mode type (standard, campaign, cooperative). Defaults to standard. Example: standard
     * @queryParam per_page int Number of results per page (max 100). Example: 15
     */
    #[QueryParameter('include', description: 'Pass `spoiler` to also get content that is revealed but not released yet; each item has a `release_status`. Left out, only released content is returned. Beta content is never returned.', type: 'string', example: 'spoiler')]
    public function index(Request $request): AnonymousResourceCollection
    {
        $gameMode = GameModeTypeEnum::tryFrom($request->query('game_mode_type', 'standard')) ?? GameModeTypeEnum::Standard;

        $keywords = Keyword::forGameMode($gameMode)
            ->when($request->query('search'), fn ($q, $search) => $q->whereSearch('name', $search))
            ->orderBy('name')
            ->paginate(min((int) $request->query('per_page', 15), 100));

        return KeywordResource::collection($keywords);
    }

    /**
     * Get a single keyword
     *
     * Returns a single keyword with its associated visible characters.
     */
    #[QueryParameter('include', description: 'Pass `spoiler` to also get content that is revealed but not released yet; each item has a `release_status`. Left out, only released content is returned. Beta content is never returned.', type: 'string', example: 'spoiler')]
    public function show(Keyword $keyword): KeywordResource
    {
        $keyword->loadMissing(['characters' => fn ($q) => $q->where('is_hidden', false)]);

        return new KeywordResource($keyword);
    }
}
