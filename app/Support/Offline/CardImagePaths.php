<?php

namespace App\Support\Offline;

use App\Models\Character;
use App\Models\CrewBuild;
use App\Models\Game;
use App\Models\GameCrewMember;
use App\Models\Upgrade;

/**
 * Every card image a crew or a game can show, as the paths the cards ask for them under `/storage/`, for "Save for offline". It reads the
 * same sources the screens do: the models (with the sculpt the crew chose), the master's crew upgrades, and the references (what the crew
 * summons, replaces into or can take). A generated card carries its `?v=<generated at>` version, so the address is the one the card asks for.
 */
class CardImagePaths
{
    /** @return list<string> */
    public static function forCrew(CrewBuild $build): array
    {
        $ids = array_values(array_filter(array_merge([$build->master_id], $build->crew_data ?? [])));
        $characters = Character::query()->with(['miniatures:id,character_id,front_image,back_image', 'crewUpgrades:id,front_image,back_image'])
            ->whereIn('id', $ids)->get()->keyBy('id');

        $paths = [];
        $used = [];
        $selections = $build->miniature_selections ?? [];
        foreach ($ids as $id) {
            $character = $characters->get($id);
            if (! $character) {
                continue;
            }
            // a selection is one miniature id, or a list of them (one for each copy of the character in the crew)
            $selected = $selections[(string) $id] ?? null;
            $wanted = is_array($selected) ? ($selected[$used[$id] ?? 0] ?? null) : $selected;
            $used[$id] = ($used[$id] ?? 0) + 1;
            $mini = ($wanted ? $character->miniatures->firstWhere('id', $wanted) : null) ?? $character->miniatures->first();
            array_push($paths, $mini?->front_image, $mini?->back_image);
            foreach ($character->crewUpgrades as $upgrade) {
                array_push($paths, $upgrade->front_image, $upgrade->back_image);
            }
        }

        $upgrade = $build->crew_upgrade_id ? Upgrade::query()->find($build->crew_upgrade_id, ['id', 'front_image', 'back_image']) : null;
        array_push($paths, $upgrade?->front_image, $upgrade?->back_image);

        return self::clean([...$paths, ...self::referencePaths(is_array($build->references) ? $build->references : CrewBuild::computeReferences($ids))]);
    }

    /** @return list<string> */
    public static function forGame(Game $game): array
    {
        $game->loadMissing(['players.crewMembers.customCharacter', 'players.crewBuild:id,references']);
        $crewUpgrades = Upgrade::query()->whereIn('id', $game->players->pluck('active_crew_upgrade_id')->filter())->get(['id', 'front_image', 'back_image'])->keyBy('id');

        $paths = [];
        foreach ($game->players as $player) {
            foreach ($player->crewMembers as $member) {
                /** @var GameCrewMember $member */
                array_push($paths, $member->front_image, $member->back_image);
                $custom = $member->customCharacter;
                if ($custom) {
                    // the version as the card is sent to the page (the same text the card puts after `?v=`)
                    $version = $custom->toArray()['card_image_generated_at'] ?? null;
                    foreach ([$custom->front_image, $custom->back_image] as $image) {
                        $paths[] = $image && $version ? $image.'?v='.rawurlencode((string) $version) : $image;
                    }
                }
            }
            $upgrade = $crewUpgrades->get($player->active_crew_upgrade_id);
            array_push($paths, $upgrade?->front_image, $upgrade?->back_image);

            $characterIds = $player->crewMembers->pluck('character_id')->filter()->unique()->values()->all();
            $paths = [...$paths, ...self::referencePaths(is_array($player->crewBuild?->references)
                ? $player->crewBuild->references
                : CrewBuild::computeReferences($characterIds))];
        }

        return self::clean($paths);
    }

    /**
     * @param  array<string, mixed>  $references  the shape CrewBuild::computeReferences() returns
     * @return list<string|null>
     */
    private static function referencePaths(array $references): array
    {
        $paths = [];
        foreach ($references['upgrades'] ?? [] as $upgrade) {
            array_push($paths, $upgrade['front_image'] ?? null, $upgrade['back_image'] ?? null);
        }
        foreach ($references['characters'] ?? [] as $character) {
            array_push($paths, $character['front_image'] ?? null, $character['back_image'] ?? null);
            foreach ($character['miniatures'] ?? [] as $mini) {
                array_push($paths, $mini['front_image'] ?? null, $mini['back_image'] ?? null);
            }
        }

        return $paths;
    }

    /**
     * @param  array<int, mixed>  $paths
     * @return list<string>
     */
    private static function clean(array $paths): array
    {
        return array_values(array_unique(array_filter($paths, fn ($p) => is_string($p) && $p !== '')));
    }
}
