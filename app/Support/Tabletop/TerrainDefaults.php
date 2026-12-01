<?php

namespace App\Support\Tabletop;

use App\Models\Character;

/**
 * The terrain traits a model starts out ignoring on the tabletop, read from the card's own abilities: Unimpeded and Incorporeal say in
 * their text which terrain they ignore, so the traits named there are switched on when the model is added (and can still be changed
 * from its panel). Flight is not read here: it is a way of moving, picked per move.
 */
class TerrainDefaults
{
    /** Abilities whose text names the terrain a model ignores. */
    public const ABILITIES = ['Unimpeded', 'Incorporeal'];

    /** The traits the board can ignore, as they are worded on a card. */
    public const TRAITS = ['blocking', 'concealing', 'dense', 'hazardous', 'severe', 'impassable'];

    /** @return list<string> */
    public static function for(Character $character): array
    {
        $found = [];
        foreach ($character->abilities as $ability) {
            if (! in_array($ability->name, self::ABILITIES, true)) {
                continue;
            }
            $text = strtolower(strip_tags((string) $ability->description));
            foreach (self::TRAITS as $trait) {
                if (preg_match('/\b'.$trait.'\b/', $text) === 1) {
                    $found[$trait] = true;
                }
            }
        }

        return array_keys($found);
    }
}
