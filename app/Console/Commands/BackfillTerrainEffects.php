<?php

namespace App\Console\Commands;

use App\Models\Ability;
use App\Support\Tabletop\Effects;
use App\Support\Tabletop\TerrainDefaults;
use Illuminate\Console\Command;

/**
 * Turns "This model is unaffected by severe and hazardous terrain" into an `ignores_terrain` effect (scope always) on the ability, so the
 * tabletop reads a flag an editor can see and change instead of the text. Only plain, unconditional sentences are flagged; the rest are
 * listed so a person decides. Dry run unless `--write`; an ability that already has effects is left alone.
 */
class BackfillTerrainEffects extends Command
{
    protected $signature = 'effects:backfill-terrain {--write : Save the effects (without it, only list what would be saved)}';

    protected $description = 'Flag abilities that always ignore terrain with an ignores_terrain effect, for an editor to review';

    public function handle(): int
    {
        $flag = [];
        $review = [];
        Ability::query()->orderBy('name')->each(function (Ability $ability) use (&$flag, &$review) {
            if ($ability->effects !== []) {
                return;
            }
            $traits = TerrainDefaults::alwaysIgnored((string) $ability->description);
            if ($traits !== []) {
                $flag[] = [$ability, $traits];
            } elseif (in_array($ability->name, TerrainDefaults::ABILITIES, true) && TerrainDefaults::inText((string) $ability->description) !== []) {
                $review[] = $ability;
            }
        });

        $this->info(($this->option('write') ? 'Flagging ' : 'Would flag ').count($flag).' abilities:');
        $this->table(['id', 'name', 'ignores'], array_map(fn ($row) => [$row[0]->id, $row[0]->name, implode(', ', $row[1])], $flag));
        if ($review !== []) {
            $this->warn('Named like a terrain ability but not a plain sentence; decide by hand: '.implode(', ', array_map(fn (Ability $a) => "{$a->name} (#{$a->id})", $review)));
        }

        if ($this->option('write')) {
            foreach ($flag as [$ability, $traits]) {
                $ability->update(['effects' => [['type' => Effects::IGNORES_TERRAIN, 'traits' => $traits, 'scope' => 'always']]]);
            }
            $this->info('Saved. Check them in the admin (Abilities, Tabletop effects).');
        } else {
            $this->line('Dry run: nothing saved. Run with --write to save.');
        }

        return self::SUCCESS;
    }
}
