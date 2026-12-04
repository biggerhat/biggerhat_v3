<?php

namespace App\Support\Tabletop;

use App\Models\Character;
use App\Models\CrewBuild;
use App\Models\Upgrade;

/** Finds Malifaux character cards for the tabletop sandbox, with what the board needs from each: base size, Sz and Sp. */
class CharacterSearch
{
    public const LIMIT = 12;

    /**
     * Every word must appear in the card's name (any order); names that start with the text come first.
     *
     * @return list<array{id: int, name: string, release_status: string, faction: string, faction_key: string, station: string|null, base_mm: int, sz: int, sp: int, health: int, df: int|null, wp: int|null, front_image: string|null, back_image: string|null, ignores: list<string>, effects: array{moves: list<array<string, mixed>>, auras: list<array<string, mixed>>}}>
     */
    public static function find(string $query): array
    {
        $words = preg_split('/\s+/', trim($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return [];
        }

        $builder = Character::query()->standard()->where('is_hidden', false);
        foreach ($words as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $builder->where('display_name', 'like', $like);
        }

        return $builder
            ->orderByRaw('display_name like ? desc', [addcslashes(trim($query), '%_\\').'%'])
            ->orderBy('display_name')
            ->limit(self::LIMIT)
            ->with(['miniatures:id,character_id,front_image,back_image', ...CardEffects::with()])
            ->get(self::COLUMNS)
            ->map(fn (Character $c) => self::present($c))
            ->all();
    }

    /** The columns `present()` reads. */
    private const COLUMNS = ['id', 'display_name', 'faction', 'station', 'base', 'size', 'speed', 'health', 'defense', 'willpower', 'release_status'];

    /**
     * The cards behind a saved crew, in the order they are put on the table: the master (as many as its card says), its totem, then the
     * hires. A hire taken twice is listed twice. Hidden or deleted cards are skipped, and so are custom models (no card to read).
     *
     * @return list<array<string, mixed>>
     */
    public static function forCrew(CrewBuild $build): array
    {
        $build->loadMissing('master.totem:id,count');
        $master = $build->master;
        if (! $master) {
            return [];
        }

        $plan = array_fill(0, max(1, (int) $master->count), $master->id);
        if ($master->has_totem_id) {
            $plan = [...$plan, ...array_fill(0, max(1, (int) ($master->totem?->count ?: 1)), $master->has_totem_id)];
        }
        $plan = [...$plan, ...array_map('intval', array_filter((array) $build->crew_data, 'is_numeric'))];

        $cards = Character::query()
            ->whereIn('id', array_unique($plan))
            ->with(['miniatures:id,character_id,front_image,back_image', ...CardEffects::with(), ...CrewUpgradeScope::characterWith()])
            ->get(self::COLUMNS)
            ->keyBy('id');

        // The crew upgrade reaches only the models its cards are for ("Friendly unique EVS models gain..."); one with no restriction is the master's.
        $upgrade = $build->crew_upgrade_id ? Upgrade::query()->with(CrewUpgradeScope::upgradeWith())->find($build->crew_upgrade_id) : null;

        $out = [];
        foreach ($plan as $id) {
            if ($cards->has($id)) {
                $own = $upgrade ? CrewUpgradeScope::compact(collect([CrewUpgradeScope::for($upgrade, $cards[$id], $id === $master->id)])) : [];
                $out[] = self::present($cards[$id], $own);
            }
        }

        return $out;
    }

    /**
     * @param  list<Upgrade>  $upgrades
     * @return array<string, mixed>
     */
    private static function present(Character $c, array $upgrades = []): array
    {
        return [
            'id' => $c->id,
            'name' => $c->display_name,
            // Beta or Spoiler cards are flagged in the picker
            'release_status' => $c->releaseStatus()->value,
            'faction' => $c->faction->label(),
            'faction_key' => (string) $c->getRawOriginal('faction'),
            'station' => $c->station?->value,
            'base_mm' => $c->base->value,
            'sz' => $c->size,
            'sp' => $c->speed,
            'health' => $c->health,
            // what the crew row shows for a model in the sandbox, as it does for a game's crew
            'df' => $c->defense,
            'wp' => $c->willpower,
            'front_image' => $c->miniatures->first()?->front_image,
            'back_image' => $c->miniatures->first()?->back_image,
            // terrain its abilities say it ignores (Unimpeded, Incorporeal), switched on when it is added
            'ignores' => TerrainDefaults::for($c, $upgrades),
            // what its card lets a move ignore for one action, and the terrain areas it creates (offered in its panel)
            'effects' => CardEffects::for($c, $upgrades),
            // the hand-size effects it carries (Arcane Reservoir), which the practice Fate deck adds up for each side
            'hand' => CardEffects::handSize($c, $upgrades),
        ];
    }
}
