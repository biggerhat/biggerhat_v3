<?php

namespace App\Http\Controllers\Game;

use App\Enums\BaseSizeEnum;
use App\Enums\CharacterStationEnum;
use App\Enums\GameFormatEnum;
use App\Enums\GameStatusEnum;
use App\Events\GameBoardAurasChanged;
use App\Events\GameBoardMarkersChanged;
use App\Events\GameBoardMoved;
use App\Events\GameBoardMoveRequestsChanged;
use App\Events\GameBoardSetupChanged;
use App\Events\GameBoardTerrainChanged;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Game\Concerns\BroadcastsGameEvents;
use App\Http\Requests\Games\RespondMoveRequestRequest;
use App\Http\Requests\Games\StoreMoveRequestRequest;
use App\Http\Requests\Games\UpdateAurasRequest;
use App\Http\Requests\Games\UpdateBoardRequest;
use App\Http\Requests\Games\UpdateBoardSetupRequest;
use App\Http\Requests\Games\UpdateMarkersRequest;
use App\Http\Requests\Games\UpdateTerrainRequest;
use App\Models\Character;
use App\Models\Game;
use App\Models\GameCrewMember;
use App\Models\GamePlayer;
use App\Models\GameTurn;
use App\Models\Marker;
use App\Models\Scheme;
use App\Models\Upgrade;
use App\Services\Game\RoundClock;
use App\Services\Game\SchemeChange;
use App\Services\Game\TurnSequence;
use App\Support\Game\CrewUpgradeCatalog;
use App\Support\Game\GameDeployment;
use App\Support\Tabletop\CardEffects;
use App\Support\Tabletop\CrewUpgradeScope;
use App\Support\Tabletop\Layouts;
use App\Support\Tabletop\MarkerCatalogue;
use App\Support\Tabletop\TabletopAccess;
use App\Support\Tabletop\TabletopImages;
use App\Support\Tabletop\TerrainDefaults;
use App\Support\Tabletop\TokenCatalogue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\ResponseFactory;

class GameBoardController extends Controller
{
    use BroadcastsGameEvents;

    /** Each player can have this many of each kind of marker on the table at once. */
    private const MARKERS_PER_PLAYER = 5;

    /** A model or marker can show the other player this many auras (the same limit as private ones). */
    private const AURAS_PER_TOKEN = 3;

    public function show(Game $game): Response|ResponseFactory
    {
        $this->guard();
        Gate::authorize('view', $game);

        return $this->render($game, readOnly: false);
    }

    /**
     * A read-only board for anyone watching a game its players made observable (the same switch as the observe page). Observers
     * are not on the game's live channel, so this page refreshes itself instead.
     */
    public function watch(Game $game): Response|ResponseFactory
    {
        $this->guard();
        abort_unless($game->is_observable, 404);

        return $this->render($game, readOnly: true);
    }

    private function render(Game $game, bool $readOnly)
    {
        $game->load(['players.user:id,name', 'players.crewBuild:id,references', 'players.crewMembers.character:id,base,size,speed', 'players.crewMembers.customCharacter:id,base,size,speed,faction,actions,abilities,display_name,front_image,back_image,card_image_generated_at']);

        return inertia('Games/Board', [
            'game' => [
                'uuid' => $game->uuid,
                'is_solo' => (bool) $game->is_solo,
                'deployment' => $game->deployment?->value,
                // the tracker's setting: a killed model gives its own crew a soulstone
                'auto_soulstone_on_kill' => ($game->settings['auto_soulstone_on_kill'] ?? true) !== false,
                // Campaign games offer injuries as well as upgrades to attach to a model
                'is_campaign' => $game->format === GameFormatEnum::Campaign,
                'status' => $game->status->value,
                // Beta or Spoiler cards in this game: flagged for everyone at the table
                'release_status' => $game->releaseStatus()->value,
            ],
            'read_only' => $readOnly,
            'token_options' => TokenCatalogue::options(),
            // the tokens to offer first when adding one to a model: what the two crew cards and the strategy bring
            'reference_token_ids' => fn () => $this->referenceTokenIds($game),
            // what can be attached to a model (the same lists as the play screen); loaded after the board is up, and only for someone who can attach
            'character_upgrades' => Inertia::defer(fn () => ! $readOnly && $game->status === GameStatusEnum::InProgress ? CrewUpgradeCatalog::equipment($game)->values() : []),
            'character_injuries' => Inertia::defer(fn () => ! $readOnly && $game->status === GameStatusEnum::InProgress ? CrewUpgradeCatalog::injuries($game)->values() : []),
            'players' => $game->players->map(fn (GamePlayer $p) => [
                'slot' => $p->slot,
                // attacker or defender (null until the second player has joined and roles are given): the board colours the sides by it
                'role' => $p->role?->value,
                'name' => $this->playerName($p),
                'mine' => ! $readOnly && $this->controls($p, $game),
                'soulstone_pool' => (int) $p->soulstone_pool,
                // the upgrades this player's crew build lists, offered first when attaching one (their own crew only)
                'reference_upgrade_ids' => ! $readOnly && $this->controls($p, $game)
                    ? collect($p->crewBuild?->references['upgrades'] ?? [])->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
                    : [],
                // the models this player's crew build says it can summon, offered first in the Summon list (their own crew only)
                'reference_characters' => ! $readOnly && $this->controls($p, $game)
                    ? array_values($p->crewBuild?->references['characters'] ?? [])
                    : [],
                // a scheme is hidden information: only its own player is given the notes
                'scheme_notes' => ! $readOnly && $this->controls($p, $game) ? ($p->scheme_notes ?? null) : null,
            ])->values(),
            'turn' => fn () => app(TurnSequence::class)->state($game),
            'clock' => fn () => app(RoundClock::class)->for($game),
            // where the models and markers stood at the end of each turn, for the look back
            'history' => $game->board_state['history'] ?? (object) [],
            'models' => $this->models($game),
            // each player's crew card (their active crew upgrade), shown above their crew in the side column
            'crew_cards' => $this->crewCards($game),
            // what each model's card gives the board (terrain it ignores by default, for one move, and the areas it creates). Read once when the
            // board opens, not on the reloads that follow each change; the page asks again only when a model it has not seen turns up.
            'model_effects' => fn () => $this->modelEffects($game),
            'positions' => $game->board_state['positions'] ?? (object) [],
            'terrain' => $game->board_state['terrain'] ?? [],
            // the Game tab: the strategy, every player's points, the scheme the viewer holds, and the pool the schemes come from
            'game_info' => fn () => $this->gameInfo($game, $readOnly),
            'markers' => MarkerCatalogue::options(),
            'placed_markers' => $game->board_state['markers'] ?? [],
            'shared_auras' => $game->board_state['auras'] ?? [],
            // asks to move a model: "your opponent wants this model of yours moved here" (kept until it is answered)
            'move_requests' => array_values($game->board_state['move_requests'] ?? []),
            'deployment_variant' => (int) ($game->board_state['deployment_variant'] ?? 0),
            // the deployment step: whose turn, what is being placed; null once play (or an earlier step) is under way
            // (and, just after it, the "finished: choose schemes" state)
            'deploy' => $game->status === GameStatusEnum::Deployment || ($game->status === GameStatusEnum::SchemeSelect && isset($game->board_state['deploy']))
                ? GameDeployment::summary($game)
                : null,
            'table_image' => $game->board_state['table_image'] ?? null,
            'table_images' => TabletopImages::tables(),
            'terrain_images' => TabletopImages::terrain(),
            'layouts' => Inertia::defer(fn () => Layouts::mine(auth()->user())),
        ]);
    }

    /**
     * What the Game tab reads: the strategy, each player's points so far, the scheme the viewer holds (only their own: a scheme is hidden
     * information) and the scheme pool, which both players choose from.
     *
     * @return array{strategy: string|null, points: array<int, int>, schemes: array<int, array{id: int, name: string}>, mine: array<int, string|null>}
     */
    private function gameInfo(Game $game, bool $readOnly): array
    {
        $game->loadMissing(['strategy:id,name', 'players.currentScheme:id,name']);

        $mine = [];
        foreach ($game->players as $player) {
            if (! $readOnly && $this->controls($player, $game)) {
                $mine[$player->slot] = $player->currentScheme?->name;
            }
        }

        return [
            'scoring' => $readOnly ? (object) [] : $this->scoring($game, array_keys($mine)),
            // how the game ended, or whether the viewer's side has asked to finish it early
            'ending' => $this->ending($game, array_keys($mine)),
            // the opening scheme (after deployment, before turn 1): the pool to choose from and who has chosen
            'opening' => $readOnly ? (object) [] : $this->opening($game, array_keys($mine)),
            // the markers a scheme can ask you to name, for the end-of-turn window and the opening scheme (only while they can be used)
            'markers' => ! $readOnly && $mine !== [] && in_array($game->status, [GameStatusEnum::InProgress, GameStatusEnum::SchemeSelect], true) ? Marker::query()->orderBy('name')->get(['id', 'name'])->all() : [],
            // the last scheme each other player revealed by scoring it or abandoning it (one that is stood on stays hidden)
            'revealed' => $readOnly ? (object) [] : $this->revealed($game, array_keys($mine)),
            'strategy' => $game->strategy?->name,
            'points' => $game->players->mapWithKeys(fn (GamePlayer $p) => [$p->slot => (int) $p->total_points])->all(),
            'schemes' => Scheme::query()->whereIn('id', $game->scheme_pool ?? [])->orderBy('name')->get(['id', 'name'])
                ->map(fn (Scheme $s) => ['id' => $s->id, 'name' => $s->name])->all(),
            'mine' => $mine,
        ];
    }

    /**
     * How the game stands at its end. Finished: the status, who won (null for a tie or an abandoned game) and the points. In progress: whether each
     * side the viewer controls has asked to finish early and whether the other player has (a two-player game finishes when both have).
     *
     * @param  list<int>  $mySlots
     * @return array<string, mixed>
     */
    private function ending(Game $game, array $mySlots): array
    {
        if ($game->status->isFinished()) {
            return [
                'finished' => true,
                'status' => $game->status->value,
                'tie' => (bool) $game->is_tie,
                'winner_slot' => $game->winner_slot ?? ($game->winner_id ? $game->players->firstWhere('user_id', $game->winner_id)?->slot : null),
            ];
        }
        $mine = $game->players->whereIn('slot', $mySlots);
        $theirs = $game->players->reject(fn (GamePlayer $p) => in_array($p->slot, $mySlots, true));

        return [
            'finished' => false,
            // a solo game finishes at once, after saying which scheme the opponent was playing (if you want to)
            'can_finish' => $game->status === GameStatusEnum::InProgress && $mine->isNotEmpty(),
            'solo' => (bool) $game->is_solo,
            'mine_done' => $mine->isNotEmpty() && $mine->every(fn (GamePlayer $p) => (bool) $p->is_game_complete),
            'theirs_done' => $theirs->isNotEmpty() && $theirs->every(fn (GamePlayer $p) => (bool) $p->is_game_complete),
        ];
    }

    /**
     * The opening scheme choice, while the game is at that step: the pool (with what each scheme asks you to set up) and, for each side the
     * viewer controls, whether it has chosen. The pool is the game's own (what `games.setup.scheme` accepts before turn 1); a side's own pool
     * only exists once it has chosen, and is what the end-of-turn window offers. A solo game's second side is set during play, so it is not asked here.
     *
     * @param  list<int>  $slots
     * @return array{pool: list<array{id: int, name: string, prerequisite: string|null, requirements: array<int, mixed>}>, sides: array<int, array{chosen: bool}>}|object
     */
    private function opening(Game $game, array $slots): array|object
    {
        if ($game->status !== GameStatusEnum::SchemeSelect || $slots === []) {
            return (object) [];
        }
        $sides = [];
        foreach ($game->players->whereIn('slot', $slots) as $player) {
            if (! ($game->is_solo && $player->slot === 2)) {
                $sides[$player->slot] = ['chosen' => $player->current_scheme_id !== null];
            }
        }

        return [
            'pool' => Scheme::query()->whereIn('id', $game->scheme_pool ?? [])->orderBy('name')->get(['id', 'name', 'prerequisite', 'requirements'])
                ->map(fn (Scheme $s) => ['id' => $s->id, 'name' => $s->name, 'prerequisite' => $s->prerequisite, 'requirements' => $s->requirements ?? []])->all(),
            'sides' => $sides,
        ];
    }

    /**
     * The scheme each player the viewer does not control last revealed: its name, whether it was scored or abandoned, and the turn. Public once
     * the turn is submitted; a scheme that was only stood on is not here.
     *
     * @param  list<int>  $mySlots
     * @return array<int, array{scheme: string, action: string, turn: int}>|object
     */
    private function revealed(Game $game, array $mySlots): array|object
    {
        $others = $game->players->reject(fn (GamePlayer $p) => in_array($p->slot, $mySlots, true));
        if ($others->isEmpty()) {
            return (object) [];
        }
        $turns = GameTurn::query()->where('game_id', $game->id)->whereIn('game_player_id', $others->pluck('id'))
            ->whereIn('scheme_action', ['scored', 'discarded'])->whereNotNull('scheme_id')->with('scheme:id,name')
            ->orderByDesc('turn_number')->get()->unique('game_player_id')->keyBy('game_player_id');
        $out = [];
        foreach ($others as $player) {
            $t = $turns->get($player->id);
            if ($t?->scheme) {
                $out[$player->slot] = ['scheme' => $t->scheme->name, 'action' => $t->scheme_action === 'scored' ? 'scored' : 'abandoned', 'turn' => (int) $t->turn_number];
            }
        }

        return $out === [] ? (object) [] : $out;
    }

    /**
     * What the end-of-turn window needs for each side the viewer controls: the scheme held, the pool the next one comes from, how much of the
     * 6 VP scheme limit is used, whether the once-a-game strategy bonus is spent, and whether the side has already scored this turn. Only
     * while the game is in progress. A solo game's second side is scored too, by saying which scheme it was playing.
     *
     * @param  list<int>  $slots
     * @return array<int, array{scheme: array{id: int, name: string}|null, pool: list<array{id: int, name: string, prerequisite: string|null, requirements: array<int, mixed>}>, scheme_points: int, bonus_used: bool, turn_complete: bool, last_turn: bool, supported: bool, opponent: bool, change: list<array{id: int, name: string}>}>|object
     */
    private function scoring(Game $game, array $slots): array|object
    {
        if ($game->status !== GameStatusEnum::InProgress || $slots === []) {
            return (object) [];
        }
        $players = $game->players->whereIn('slot', $slots);
        $turns = GameTurn::query()->where('game_id', $game->id)->whereIn('game_player_id', $players->pluck('id'))
            ->get(['id', 'turn_number', 'game_player_id', 'scheme_points', 'strategy_points', 'strategy_bonus_used'])->groupBy('game_player_id');
        $poolIds = $players->flatMap(fn (GamePlayer $p) => $p->scheme_pool ?? $game->scheme_pool ?? [])->unique()->values();
        $schemes = Scheme::query()->whereIn('id', $poolIds)->orderBy('name')->get(['id', 'name', 'prerequisite', 'requirements'])->keyBy('id');
        $out = [];
        foreach ($players as $player) {
            $mine = $turns->get($player->id, collect());
            $out[$player->slot] = [
                'scheme' => $player->currentScheme && ! ($game->is_solo && $player->slot === 2) ? ['id' => $player->currentScheme->id, 'name' => $player->currentScheme->name] : null,
                'pool' => collect($player->scheme_pool ?? $game->scheme_pool ?? [])->map(fn ($id) => $schemes->get($id))->filter()
                    ->map(fn (Scheme $s) => ['id' => $s->id, 'name' => $s->name, 'prerequisite' => $s->prerequisite, 'requirements' => $s->requirements ?? []])->values()->all(),
                'scheme_points' => (int) $mine->sum('scheme_points'),
                'bonus_used' => $mine->contains(fn (GameTurn $t) => $t->strategy_bonus_used || $t->strategy_points > 1),
                'turn_complete' => (bool) $player->is_turn_complete,
                'last_turn' => $game->current_turn >= $game->max_turns,
                'supported' => true,
                // a solo game's second side: its scheme is hidden, so scoring it means saying which scheme it was playing
                'opponent' => $game->is_solo && $player->slot === 2,
                // fixing a mistake: the turn just finished (only that one can be edited) and the schemes a wrong pick can be changed to
                'previous_turn' => ($last = $mine->firstWhere('turn_number', $game->current_turn - 1)) ? [
                    'id' => $last->id, 'turn_number' => (int) $last->turn_number, 'strategy_points' => (int) $last->strategy_points, 'scheme_points' => (int) $last->scheme_points,
                ] : null,
                'change' => $player->current_scheme_id && ! ($game->is_solo && $player->slot === 2)
                    ? Scheme::query()->whereIn('id', array_diff(app(SchemeChange::class)->allowedIds($game, $player), [$player->current_scheme_id]))->orderBy('name')->get(['id', 'name'])
                        ->map(fn (Scheme $x) => ['id' => $x->id, 'name' => $x->name])->values()->all()
                    : [],
            ];
        }

        return $out;
    }

    /** Every crew member on the table, with the slot of the player who owns it. */
    private function models(Game $game): array
    {
        $models = [];
        foreach ($game->players as $player) {
            foreach ($player->crewMembers as $member) {
                $models[] = [
                    'id' => $member->id,
                    'name' => $member->display_name,
                    'slot' => $player->slot,
                    'base_mm' => $this->baseMm($member),
                    'sz' => $this->sz($member),
                    'sp' => $this->sp($member),
                    'killed' => (bool) $member->is_killed,
                    'health' => $member->current_health,
                    'max_health' => $member->max_health,
                    'activated' => (bool) $member->is_activated,
                    'tokens' => collect($member->attached_tokens ?? [])
                        ->filter(fn ($t) => is_array($t) && isset($t['id']))
                        ->map(fn (array $t) => ['id' => (int) $t['id'], 'name' => (string) ($t['name'] ?? 'Token')])
                        ->values()
                        ->all(),
                    'notes' => $member->notes,
                    // what the crew list on the board shows (the same row the play screen uses)
                    'member' => [
                        ...$member->only([
                            'id', 'game_player_id', 'character_id', 'display_name', 'faction', 'defense', 'willpower', 'speed', 'size',
                            'characteristics', 'front_image', 'back_image', 'attached_upgrades', 'station', 'is_summoned', 'cost',
                        ]),
                        'custom_character' => $member->customCharacter?->only([
                            'id', 'faction', 'actions', 'abilities', 'display_name', 'front_image', 'back_image', 'card_image_generated_at',
                        ]),
                    ],
                ];
            }
        }

        return $models;
    }

    /**
     * The tokens the game is likely to use: those printed on the two players' crew cards and those the strategy introduces.
     *
     * @return list<int>
     */
    private function referenceTokenIds(Game $game): array
    {
        $game->loadMissing(['strategy.tokens:id', 'players']);
        $upgradeIds = $game->players->pluck('active_crew_upgrade_id')->filter()->unique()->values();
        $fromCards = $upgradeIds->isEmpty()
            ? collect()
            : Upgrade::query()->whereIn('id', $upgradeIds)->with('tokens:id')->get()->flatMap(fn (Upgrade $u) => $u->tokens->pluck('id'));

        return $fromCards->merge($game->strategy?->tokens->pluck('id') ?? [])->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * Each player's crew card: the crew upgrade they have active, by slot. A player without one is left out.
     *
     * @return array<int, array{id: int, name: string, front_image: string|null, back_image: string|null}>
     */
    private function crewCards(Game $game): array
    {
        $ids = $game->players->pluck('active_crew_upgrade_id')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }
        $upgrades = Upgrade::query()->whereIn('id', $ids)->get(['id', 'name', 'front_image', 'back_image'])->keyBy('id');
        $cards = [];
        foreach ($game->players as $player) {
            $upgrade = $upgrades->get($player->active_crew_upgrade_id);
            if ($upgrade) {
                $cards[$player->slot] = ['id' => $upgrade->id, 'name' => $upgrade->name, 'front_image' => $upgrade->front_image, 'back_image' => $upgrade->back_image];
            }
        }

        return $cards;
    }

    /**
     * The terrain defaults and card effects of each model that has any, by model id. A model with nothing to give is left out.
     *
     * @return array<int|string, array{ignores: list<string>, effects: array<string, mixed>}>
     */
    private function modelEffects(Game $game): array
    {
        $members = $game->players->flatMap(fn (GamePlayer $p) => $p->crewMembers)->filter(fn (GameCrewMember $m) => $m->character_id !== null);
        $characters = Character::query()->whereIn('id', $members->pluck('character_id')->unique())->with([...CardEffects::with(), ...CrewUpgradeScope::characterWith()])->get(['id', 'station', 'size'])->keyBy('id');

        // The upgrades on each model (real upgrades only: loot cards sit beside them with ids far above any upgrade's), and the player's crew
        // upgrade, which is attached to the master.
        $attached = fn (GameCrewMember $m) => collect($m->attached_upgrades ?? [])->pluck('id')->filter(fn ($id) => is_int($id) && $id < 1_000_000_000)->all();
        $crewUpgradeOf = $game->players->mapWithKeys(fn (GamePlayer $p) => [$p->id => $p->active_crew_upgrade_id]);
        $masterOf = $game->players->mapWithKeys(fn (GamePlayer $p) => [$p->id => $p->crewMembers->first(fn (GameCrewMember $m) => $m->character_id !== null && $m->station === CharacterStationEnum::Master)?->id]);
        $upgradeIds = $members->flatMap($attached)->merge($crewUpgradeOf->filter())->unique()->values();
        $upgrades = $upgradeIds->isEmpty() ? collect() : Upgrade::query()->whereIn('id', $upgradeIds)->with(CrewUpgradeScope::upgradeWith())->get(['id'])->keyBy('id');

        $out = [];
        foreach ($members as $member) {
            $character = $characters->get($member->character_id);
            if ($character === null) {
                continue;
            }
            // upgrades on the model are its own; the crew upgrade reaches the models its cards are for (the master's, when they name no one)
            $own = collect($attached($member))->unique()->map(fn ($id) => $upgrades->get($id))->filter()->values()->all();
            $crewUpgrade = $upgrades->get($crewUpgradeOf->get($member->game_player_id));
            if ($crewUpgrade) {
                $scoped = CrewUpgradeScope::for($crewUpgrade, $character, $masterOf->get($member->game_player_id) === $member->id);
                if ($scoped) {
                    $own[] = $scoped;
                }
            }
            $ignores = TerrainDefaults::for($character, $own);
            $effects = CardEffects::for($character, $own);
            if ($ignores !== [] || ! CardEffects::isEmpty($effects)) {
                $out[(string) $member->id] = ['ignores' => $ignores, 'effects' => $effects];
            }
        }

        return $out;
    }

    public function update(UpdateBoardRequest $request, Game $game): RedirectResponse
    {
        $this->guard();

        $game->load('players.crewMembers:id,game_player_id');
        $movable = $game->players
            ->filter(fn (GamePlayer $p) => $this->controls($p, $game))
            ->flatMap(fn (GamePlayer $p) => $p->crewMembers->pluck('id'))
            ->map(fn ($id) => (string) $id)
            ->all();

        // While the crews are being deployed only the group being placed may be moved (and only by the player placing it)
        $deployMovable = GameDeployment::movable($game);
        if ($deployMovable !== null) {
            $movable = array_values(array_intersect($movable, array_map('strval', $deployMovable)));
        }

        $incoming = collect($request->validated('positions'))
            ->filter(fn ($_, $id) => in_array((string) $id, $movable, true))
            ->map(fn (array $p) => ['x' => round((float) $p['x'], 2), 'y' => round((float) $p['y'], 2)] + (! empty($p['under']) ? ['under' => true] : [])
                + (! empty($p['ignores']) ? ['ignores' => array_values($p['ignores'])] : []));

        abort_if($incoming->isEmpty(), 403, 'You can only move your own models.');

        // Merge under a lock so two players dropping models at once do not overwrite each other.
        DB::transaction(function () use ($game, $incoming) {
            $locked = Game::query()->lockForUpdate()->findOrFail($game->id);
            $positions = array_replace($locked->board_state['positions'] ?? [], $incoming->all());
            $locked->update(['board_state' => array_merge($locked->board_state ?? [], ['positions' => $positions])]);
        });

        $this->broadcastToOpponents($game, new GameBoardMoved($game, $incoming->all()));

        return redirect()->back();
    }

    /** Either player may lay out the table: in a real game both place the terrain together. The whole layout is replaced. */
    public function updateTerrain(UpdateTerrainRequest $request, Game $game): RedirectResponse
    {
        $this->guard();

        $terrain = array_values($request->validated('terrain'));

        DB::transaction(function () use ($game, $terrain) {
            $locked = Game::query()->lockForUpdate()->findOrFail($game->id);
            $locked->update(['board_state' => array_merge($locked->board_state ?? [], ['terrain' => $terrain])]);
        });

        $this->broadcastToOpponents($game, new GameBoardTerrainChanged($game, $terrain));

        return redirect()->back();
    }

    /** Either player may turn the deployment zones round; the other sees it too. */
    public function updateSetup(UpdateBoardSetupRequest $request, Game $game): RedirectResponse
    {
        $this->guard();

        $data = $request->validated();
        $variant = 0;
        $tableImage = null;

        DB::transaction(function () use ($game, $data, &$variant, &$tableImage) {
            $locked = Game::query()->lockForUpdate()->findOrFail($game->id);
            /** @var array<string, mixed> $board */
            $board = $locked->board_state ?? [];
            if (array_key_exists('deployment_variant', $data)) {
                $board['deployment_variant'] = (int) $data['deployment_variant'];
            }
            if (array_key_exists('table_image', $data)) {
                if ($data['table_image'] === null) {
                    unset($board['table_image']);
                } else {
                    $board['table_image'] = (string) $data['table_image'];
                }
            }
            $locked->update(['board_state' => $board]);
            $variant = (int) ($board['deployment_variant'] ?? 0);
            $tableImage = $board['table_image'] ?? null;
        });

        $this->broadcastToOpponents($game, new GameBoardSetupChanged($game, $variant, $tableImage));

        return redirect()->back();
    }

    /**
     * Each player owns the markers they place and can only move or pick up their own (in a solo game you play both sides).
     * A player can have five of each kind of marker on the table. Applied under a lock, so simultaneous edits both survive.
     */
    public function updateMarkers(UpdateMarkersRequest $request, Game $game): RedirectResponse
    {
        $this->guard();

        $game->load('players');
        $mine = $game->players->filter(fn (GamePlayer $p) => $this->controls($p, $game))->pluck('slot')->map(fn ($s) => (int) $s)->all();
        $upsert = collect($request->validated('upsert') ?? []);
        $remove = collect($request->validated('remove') ?? [])->all();
        $problem = null;
        $result = [];

        // Strategy markers are shared: neutral until a side takes them, and either player may move, turn over, count on or pick one up.
        $shared = Marker::query()->where('is_strategy', true)->pluck('id')->map(fn ($id) => (int) $id)->all();

        DB::transaction(function () use ($game, $upsert, $remove, $mine, $shared, &$problem, &$result) {
            $locked = Game::query()->lockForUpdate()->findOrFail($game->id);
            $placed = collect($locked->board_state['markers'] ?? [])->keyBy('id');
            $allowed = fn (?array $existing): bool => $existing === null
                || ! isset($existing['owner'])
                || in_array((int) $existing['owner'], $mine, true)
                || ($mine !== [] && in_array((int) ($existing['marker_id'] ?? 0), $shared, true));

            foreach ($remove as $id) {
                if (! $allowed($placed->get($id))) {
                    $problem = 'forbidden';

                    return;
                }
                $placed->forget($id);
            }
            foreach ($upsert as $m) {
                $existing = $placed->get($m['id']);
                $markerId = (int) ($existing['marker_id'] ?? $m['marker_id'] ?? 0);
                $isShared = in_array($markerId, $shared, true);
                // a shared marker takes the side it is turned to (0 is neutral); any other keeps its owner for good
                $owner = $isShared ? (int) $m['owner'] : ($existing['owner'] ?? (int) $m['owner']);
                // The counter on a marker is shared: either player may change it, as long as the marker itself stays where it is.
                $counterOnly = $existing !== null && ! $allowed($existing)
                    && abs((float) $existing['x'] - (float) $m['x']) < 0.011 && abs((float) $existing['y'] - (float) $m['y']) < 0.011;
                // Moving one of yours, or placing a new one for a side you play. Never someone else's.
                if (! $counterOnly && (! $allowed($existing) || ($existing === null && ! $isShared && ! in_array((int) $owner, $mine, true)))) {
                    $problem = 'forbidden';

                    return;
                }
                if ($owner === 0 && ! $isShared) {
                    $problem = 'forbidden';

                    return;
                }
                $count = array_key_exists('count', $m) ? $m['count'] : ($existing['count'] ?? null);
                // a generic model (no card) keeps its own base, name and health instead of a marker kind
                $generic = ($existing['base_mm'] ?? $m['base_mm'] ?? null) !== null && ($existing['marker_id'] ?? $m['marker_id'] ?? null) === null;
                $kept = fn (string $key) => $counterOnly || ! array_key_exists($key, $m) ? ($existing[$key] ?? null) : $m[$key];
                $row = array_filter([
                    'id' => $m['id'],
                    'marker_id' => $generic ? null : (int) ($existing['marker_id'] ?? $m['marker_id']),
                    'base_mm' => $generic ? (int) ($existing['base_mm'] ?? $m['base_mm']) : null,
                    'name' => $generic ? Str::limit((string) ($kept('name') ?? 'Model'), 40, '') : null,
                    'health' => $generic && $kept('health') !== null ? (int) $kept('health') : null,
                    'max_health' => $generic && $kept('max_health') !== null ? (int) $kept('max_health') : null,
                    'owner' => (int) $owner,
                    'x' => $counterOnly ? $existing['x'] : round((float) $m['x'], 2),
                    'y' => $counterOnly ? $existing['y'] : round((float) $m['y'], 2),
                    'count' => $count !== null && (int) $count > 0 ? (int) $count : null,
                ], fn ($v) => $v !== null);
                $counts = $isShared ? ($m['counts'] ?? $existing['counts'] ?? null) : null;
                if (is_array($counts)) {
                    $row['counts'] = [(int) ($counts[0] ?? 0), (int) ($counts[1] ?? 0)];
                }
                $placed->put($m['id'], $row);
            }

            // Strategy markers and Scheme markers do not count towards the limit of five of a kind: how many there are is the game's to say
            // (Aetheric Conduit puts out extra schemes). A generic model has no marker kind and is not limited.
            $unlimited = Marker::query()->whereIn('id', $placed->pluck('marker_id')->filter()->unique())
                ->where(fn ($q) => $q->where('is_strategy', true)->orWhere('name', 'like', '%scheme%'))->pluck('id')->all();
            $limited = $placed->reject(fn ($m) => ($m['marker_id'] ?? null) === null || in_array((int) $m['marker_id'], $unlimited, true));
            if ($limited->groupBy(fn ($m) => ($m['owner'] ?? 0).'-'.$m['marker_id'])->contains(fn ($group) => $group->count() > self::MARKERS_PER_PLAYER)) {
                $problem = 'limit';

                return;
            }

            $result = $placed->values()->all();
            // An aura cast by a marker that is gone goes with it.
            $auras = array_values(array_filter($locked->board_state['auras'] ?? [], fn ($a) => ! in_array($a['owner_id'], $remove, true)));
            $locked->update(['board_state' => array_merge($locked->board_state ?? [], ['markers' => $result, 'auras' => $auras])]);
        });

        abort_if($problem === 'forbidden', 403, 'You can only move or pick up your own markers.');
        if ($problem === 'limit') {
            throw ValidationException::withMessages(['upsert' => 'Each player can have up to '.self::MARKERS_PER_PLAYER.' of each marker on the table.']);
        }

        $this->broadcastToOpponents($game, new GameBoardMarkersChanged($game, $result));

        return redirect()->back();
    }

    /**
     * Auras are private to a viewer's browser until the owner shares one. A shared aura is saved with the game so both players see
     * it (and it survives a reload); only the player who controls the model, or placed the marker, changes or withdraws it.
     */
    public function updateAuras(UpdateAurasRequest $request, Game $game): RedirectResponse
    {
        $this->guard();

        $game->load('players.crewMembers:id,game_player_id');
        $mine = $game->players->filter(fn (GamePlayer $p) => $this->controls($p, $game));
        $myModels = $mine->flatMap(fn (GamePlayer $p) => $p->crewMembers->pluck('id'))->map(fn ($id) => (string) $id)->all();
        $upsert = collect($request->validated('upsert') ?? []);
        $remove = collect($request->validated('remove') ?? [])->all();
        $problem = null;
        $result = [];

        DB::transaction(function () use ($game, $upsert, $remove, $myModels, &$problem, &$result) {
            $locked = Game::query()->lockForUpdate()->findOrFail($game->id);
            $markers = collect($locked->board_state['markers'] ?? [])->keyBy('id');
            $auras = collect($locked->board_state['auras'] ?? [])->keyBy('id');
            $modelIds = $game->players->flatMap(fn (GamePlayer $p) => $p->crewMembers->pluck('id'))->map(fn ($id) => (string) $id)->all();

            // Yours when you control the model. Any marker is open to both players (a strategy marker is neutral, and a scheme marker's
            // aura is about the table, not about whose it is), so either player may share or change an aura on one.
            $isMine = function (string $ownerId) use ($myModels, $markers, $modelIds): bool {
                if (in_array($ownerId, $modelIds, true)) {
                    return in_array($ownerId, $myModels, true);
                }
                $marker = $markers->get($ownerId);

                return $marker !== null;
            };

            foreach ($remove as $id) {
                $existing = $auras->get($id);
                if ($existing !== null && ! $isMine($existing['owner_id'])) {
                    $problem = 'forbidden';

                    return;
                }
                $auras->forget($id);
            }
            foreach ($upsert as $a) {
                $existing = $auras->get($a['id']);
                $ownerId = $existing['owner_id'] ?? $a['owner_id'];
                if (! $isMine($ownerId)) {
                    $problem = 'forbidden';

                    return;
                }
                $auras->put($a['id'], array_filter([
                    'id' => $a['id'],
                    'owner_id' => $ownerId,
                    'range' => round((float) $a['range'] * 2) / 2,
                    'locked' => (bool) $a['locked'],
                    'x' => $a['locked'] ? round((float) $a['x'], 2) : null,
                    'y' => $a['locked'] ? round((float) $a['y'], 2) : null,
                    'traits' => ! empty($a['traits']) ? array_values($a['traits']) : null,
                ], fn ($v) => $v !== null));
            }

            if ($auras->groupBy('owner_id')->contains(fn ($group) => $group->count() > self::AURAS_PER_TOKEN)) {
                $problem = 'limit';

                return;
            }

            $result = $auras->values()->all();
            $locked->update(['board_state' => array_merge($locked->board_state ?? [], ['auras' => $result])]);
        });

        abort_if($problem === 'forbidden', 403, 'You can only share or change auras on your own models and markers.');
        if ($problem === 'limit') {
            throw ValidationException::withMessages(['upsert' => 'A model can show up to '.self::AURAS_PER_TOKEN.' auras.']);
        }

        $this->broadcastToOpponents($game, new GameBoardAurasChanged($game, $result));

        return redirect()->back();
    }

    /**
     * An action or trigger can move an opponent's model, but only its owner moves it on the table. The active player proposes where
     * (a ghost on the table), the owner sees the ask and accepts, which moves the model, or declines. One ask per model: a new one
     * replaces the old.
     */
    public function storeMoveRequest(StoreMoveRequestRequest $request, Game $game): RedirectResponse
    {
        $this->guard();
        abort_unless($game->status === GameStatusEnum::InProgress && ! $game->is_solo, 403, 'There is no one to ask.');

        $game->load('players.crewMembers:id,game_player_id');
        $memberId = (int) $request->validated('member_id');
        $owner = $game->players->first(fn (GamePlayer $p) => $p->crewMembers->contains('id', $memberId));
        $asker = $game->players->first(fn (GamePlayer $p) => $this->controls($p, $game));
        abort_if($owner === null || $asker === null || $owner->is($asker), 403, 'You can only ask for a move of your opponent\'s models.');

        $requests = [];
        DB::transaction(function () use ($game, $request, $memberId, $asker, &$requests) {
            $locked = Game::query()->lockForUpdate()->findOrFail($game->id);
            $requests = collect($locked->board_state['move_requests'] ?? [])
                ->reject(fn (array $r) => (int) $r['member_id'] === $memberId)
                ->push(array_filter([
                    'id' => (string) Str::ulid(),
                    'member_id' => $memberId,
                    'by_slot' => (int) $asker->slot,
                    'x' => round((float) $request->validated('x'), 2),
                    'y' => round((float) $request->validated('y'), 2),
                    'note' => $request->validated('note'),
                ], fn ($v) => $v !== null))
                ->take(-10)
                ->values()
                ->all();
            $locked->update(['board_state' => array_merge($locked->board_state ?? [], ['move_requests' => $requests])]);
        });

        $this->broadcastToOpponents($game, new GameBoardMoveRequestsChanged($game, $requests));

        return redirect()->back();
    }

    /** The owner of the model answers: accept moves it to where the ask said; either way the ask is gone. */
    public function respondMoveRequest(RespondMoveRequestRequest $request, Game $game, string $moveRequest): RedirectResponse
    {
        $this->guard();

        $game->load('players.crewMembers:id,game_player_id');
        $accept = $request->boolean('accept');
        $outcome = 'missing';
        $requests = [];
        $moved = null;

        DB::transaction(function () use ($game, $moveRequest, $accept, &$outcome, &$requests, &$moved) {
            $locked = Game::query()->lockForUpdate()->findOrFail($game->id);
            $all = collect($locked->board_state['move_requests'] ?? []);
            $ask = $all->firstWhere('id', $moveRequest);
            if ($ask === null) {
                return;
            }
            $owner = $game->players->first(fn (GamePlayer $p) => $p->crewMembers->contains('id', (int) $ask['member_id']));
            // the owner answers; the player who asked may only take the ask back
            $asker = $game->players->first(fn (GamePlayer $p) => (int) $p->slot === (int) $ask['by_slot']);
            $mayAnswer = $owner !== null && $this->controls($owner, $game);
            $mayWithdraw = ! $accept && $asker !== null && $this->controls($asker, $game);
            if (! $mayAnswer && ! $mayWithdraw) {
                $outcome = 'forbidden';

                return;
            }
            $requests = $all->reject(fn (array $r) => $r['id'] === $moveRequest)->values()->all();
            $state = array_merge($locked->board_state ?? [], ['move_requests' => $requests]);
            if ($accept) {
                $position = ['x' => $ask['x'], 'y' => $ask['y']];
                $state['positions'] = array_replace($state['positions'] ?? [], [(string) $ask['member_id'] => $position]);
                $moved = [(string) $ask['member_id'] => $position];
            }
            $locked->update(['board_state' => $state]);
            $outcome = 'ok';
        });

        abort_if($outcome === 'forbidden', 403, 'Only the owner of the model can answer, and only you can take back your own ask.');
        if ($outcome === 'missing') {
            return redirect()->back();
        }

        $this->broadcastToOpponents($game, new GameBoardMoveRequestsChanged($game, $requests));
        if ($moved !== null) {
            $this->broadcastToOpponents($game, new GameBoardMoved($game, $moved));
        }

        return redirect()->back();
    }

    /** Pre-release: hidden (404, not 403) unless the flag is on or the user holds the beta permission. */
    private function guard(): void
    {
        abort_unless(TabletopAccess::allows(auth()->user()), 404);
    }

    /** Base size in mm from the character card, or the custom card, falling back to 30 mm (the common size). */
    private function baseMm(GameCrewMember $member): int
    {
        if ($member->character_id !== null) {
            return $member->character->base->value;
        }
        if ($member->custom_character_id !== null) {
            return $member->customCharacter->base->value;
        }

        return BaseSizeEnum::ThirtyMM->value;
    }

    /** The Sz stat from the character card, or the custom card; null when it is not known (the board then assumes 1). */
    private function sz(GameCrewMember $member): ?int
    {
        if ($member->character_id !== null) {
            return $member->character->size;
        }
        if ($member->custom_character_id !== null) {
            return $member->customCharacter->size;
        }

        return null;
    }

    /** The Sp stat as printed on the card: a Walk moves up to this many inches. Null when unknown. */
    private function sp(GameCrewMember $member): ?int
    {
        if ($member->character_id !== null) {
            return $member->character->speed;
        }
        if ($member->custom_character_id !== null) {
            return $member->customCharacter->speed;
        }

        return null;
    }

    /** You move your own crew. In a solo game you play both sides. */
    private function controls(GamePlayer $player, Game $game): bool
    {
        return $game->is_solo ? true : $player->user_id === auth()->id();
    }

    private function playerName(GamePlayer $player): string
    {
        return ($player->user_id === null ? null : $player->user->name) ?? $player->opponent_name ?? 'Opponent';
    }
}
