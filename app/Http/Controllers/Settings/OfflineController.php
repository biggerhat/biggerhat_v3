<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\CrewBuild;
use App\Models\Game;
use App\Support\Offline\CardImagePaths;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Settings > Offline: choose which crews and games to keep the card images of on this device. */
class OfflineController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Settings/Offline', [
            'crews' => CrewBuild::query()->where('user_id', $user->id)->where('is_archived', false)
                ->orderByDesc('updated_at')->limit(100)->get(['id', 'name', 'faction', 'updated_at'])
                ->map(fn (CrewBuild $b) => [
                    'id' => $b->id,
                    'name' => $b->name,
                    'faction' => $b->getRawOriginal('faction'),
                    'updated_at' => $b->updated_at->toISOString(),
                ]),
            'games' => Game::query()->forUser($user->id)->active()->with(['players:id,game_id,slot,user_id,opponent_name'])
                ->orderByDesc('updated_at')->limit(20)->get(['id', 'uuid', 'status', 'updated_at'])
                ->map(fn (Game $g) => [
                    'uuid' => $g->uuid,
                    'status' => $g->status->value,
                    'updated_at' => $g->updated_at->toISOString(),
                    'versus' => $g->players->sortBy('slot')->map(fn ($p) => $p->user_id === $user->id ? 'You' : ($p->opponent_name ?: 'Opponent'))->implode(' vs '),
                ]),
        ]);
    }

    /** The image paths of one crew (`?crew=<id>`) or game (`?game=<uuid>`) of the signed-in player's. */
    public function cards(Request $request): JsonResponse
    {
        $request->validate(['crew' => ['nullable', 'integer'], 'game' => ['nullable', 'string', 'max:40']]);

        if ($request->filled('crew')) {
            $build = CrewBuild::query()->findOrFail($request->integer('crew'));
            abort_unless($build->user_id === $request->user()->id, 403);

            return response()->json(['paths' => CardImagePaths::forCrew($build)]);
        }

        if ($request->filled('game')) {
            $game = Game::query()->where('uuid', $request->string('game'))->firstOrFail();
            Gate::authorize('view', $game);

            return response()->json(['paths' => CardImagePaths::forGame($game)]);
        }

        abort(422, 'Say which crew or game.');
    }
}
