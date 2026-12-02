<?php

namespace App\Support\Tabletop;

use App\Models\Character;

/**
 * The terrain traits a model starts out ignoring on the tabletop, read from its abilities when it is added (and still changeable from its
 * panel). Two sources, flags first:
 *
 * 1. An `ignores_terrain` effect with scope `always` on the ability (App\Support\Tabletop\Effects): what an editor decided.
 * 2. Until an ability has such a flag, the text of the abilities named in {@see ABILITIES}, which say in words which terrain they ignore
 *    ("unaffected by severe and hazardous terrain"). `php artisan effects:backfill-terrain` turns that reading into flags to review.
 *
 * Flight is not read here: it is a way of moving, picked per move. An effect scoped to an activation or a single action is not a default.
 */
class TerrainDefaults
{
    /** Abilities whose text names the terrain a model ignores. */
    public const ABILITIES = ['Unimpeded', 'Incorporeal'];

    /** The traits the board can ignore, as they are worded on a card. */
    public const TRAITS = ['blocking', 'concealing', 'dense', 'hazardous', 'severe', 'impassable'];

    /** Words that make an "unaffected by" sentence conditional, so it is not an always-on default. */
    private const CONDITIONAL = '/\b(while|during|when|whenever|if|once|after|before|until|may choose|friendly|allies|ally)\b/';

    /**
     * @param  iterable<\App\Models\Upgrade>  $upgrades  Upgrades on the model (abilities loaded): their abilities count like its own.
     * @return list<string>
     */
    public static function for(Character $character, iterable $upgrades = []): array
    {
        $found = [];
        $abilities = collect($character->abilities);
        foreach ($upgrades as $upgrade) {
            $abilities = $abilities->concat($upgrade->abilities);
        }
        foreach ($abilities as $ability) {
            $flagged = false;
            foreach ($ability->effects as $effect) {
                if (($effect['type'] ?? null) === Effects::IGNORES_TERRAIN && ($effect['scope'] ?? null) === 'always') {
                    $flagged = true;
                    foreach ($effect['traits'] ?? [] as $trait) {
                        $found[$trait] = true;
                    }
                }
            }
            if ($flagged || ! in_array($ability->name, self::ABILITIES, true)) {
                continue;
            }
            foreach (self::inText((string) $ability->description) as $trait) {
                $found[$trait] = true;
            }
        }

        return array_keys($found);
    }

    /**
     * The terrain traits a sentence of ability text names.
     *
     * @return list<string>
     */
    public static function inText(string $description): array
    {
        $text = strtolower(strip_tags($description));

        return array_values(array_filter(self::TRAITS, fn (string $trait) => preg_match('/\b'.$trait.'\b/', $text) === 1));
    }

    /**
     * The traits an ability says its model is always unaffected by, or none if it is not that plain a sentence: it must start "This model
     * is unaffected by ... terrain" and carry no condition (while, during, once, ...). What `effects:backfill-terrain` flags.
     *
     * @return list<string>
     */
    public static function alwaysIgnored(string $description): array
    {
        $text = strtolower(trim(strip_tags($description)));
        if (preg_match('/^this model is unaffected by ([^.]*?terrain)/', $text, $m) !== 1) {
            return [];
        }
        // The rest of the text is checked too: a second sentence that makes it conditional keeps it a human's decision.
        if (preg_match(self::CONDITIONAL, $text) === 1) {
            return [];
        }

        return self::inText($m[1]);
    }
}
