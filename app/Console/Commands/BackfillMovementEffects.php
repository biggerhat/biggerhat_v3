<?php

namespace App\Console\Commands;

use App\Models\Ability;
use App\Support\Tabletop\Effects;
use App\Support\Tabletop\TerrainDefaults;
use Illuminate\Console\Command;

/**
 * Turns the plain movement sentences into `speed` and `ignores_movement` effects, for an editor to review:
 *
 * - "This model gains +1 Sp." / "This model has +2 Sp." (nothing else in the text): a `speed` effect, always.
 * - "During this model's activation, increase its Sp by +2, and it is unaffected by severe terrain.": `speed` for the activation, plus the
 *   terrain it names as `ignores_terrain` for the activation.
 * - Flight ("ignores terrain and other models while moving"): `ignores_movement` models and vertical, always.
 * - Expert Climber ("ignore vertical distance while resolving the Walk or Charge action"): `ignores_movement` vertical, per activation.
 *
 * Anything else that mentions a +/- Sp or moving through models is listed for a person to decide. Dry run unless `--write`; an ability that
 * already has effects is left alone.
 */
class BackfillMovementEffects extends Command
{
    protected $signature = 'effects:backfill-movement {--write : Save the effects (without it, only list what would be saved)}';

    protected $description = 'Flag abilities that change Sp or move through models or height with effects, for an editor to review';

    public function handle(): int
    {
        $flag = [];
        $review = [];
        Ability::query()->orderBy('name')->each(function (Ability $ability) use (&$flag, &$review) {
            if ($ability->effects !== []) {
                return;
            }
            $effects = self::effectsFor((string) $ability->name, (string) $ability->description);
            if ($effects !== []) {
                $flag[] = [$ability, $effects];
            } elseif (preg_match('/[+-]\d+ Sp\b|\b(?:ignore|through) (?:other |enemy )?models\b|vertical distance/i', strip_tags((string) $ability->description)) === 1) {
                $review[] = $ability;
            }
        });

        $this->info(($this->option('write') ? 'Flagging ' : 'Would flag ').count($flag).' abilities:');
        $this->table(['id', 'name', 'effects'], array_map(fn ($row) => [$row[0]->id, $row[0]->name, json_encode($row[1])], $flag));
        if ($review !== []) {
            $this->warn('Mention Sp or moving through models but are not a plain sentence; decide by hand: '.implode(', ', array_map(fn (Ability $a) => "{$a->name} (#{$a->id})", $review)));
        }

        if ($this->option('write')) {
            foreach ($flag as [$ability, $effects]) {
                $ability->update(['effects' => $effects]);
            }
            $this->info('Saved. Check them in the admin (Abilities, Tabletop effects).');
        } else {
            $this->line('Dry run: nothing saved. Run with --write to save.');
        }

        return self::SUCCESS;
    }

    /**
     * The effects a plain movement sentence stands for, or none.
     *
     * @return list<array<string, mixed>>
     */
    public static function effectsFor(string $name, string $description): array
    {
        $text = strtolower(trim(preg_replace('/\s+/', ' ', strip_tags($description)) ?? ''));
        $text = str_replace(['’', '‘'], "'", $text);

        if (preg_match('/^this model (?:gains|has) ([+-]\d) sp\.?$/', $text, $m) === 1) {
            return [['type' => Effects::SPEED, 'delta' => (int) $m[1], 'scope' => 'always', 'during' => 'both']];
        }

        if (preg_match('/^during this model\'s activation, increase its sp by ([+-]\d)(?:, and it is (unaffected by [^.]*terrain))?\.?$/', $text, $m) === 1) {
            $effects = [['type' => Effects::SPEED, 'delta' => (int) $m[1], 'scope' => 'activation', 'during' => 'both']];
            $traits = TerrainDefaults::inText($m[2] ?? '');
            if ($traits !== []) {
                $effects[] = ['type' => Effects::IGNORES_TERRAIN, 'traits' => $traits, 'scope' => 'activation'];
            }

            return $effects;
        }

        if (strtolower($name) === 'flight' && $text === 'this model ignores terrain and other models while moving.') {
            return [['type' => Effects::IGNORES_MOVEMENT, 'passes' => ['models', 'vertical'], 'scope' => 'always']];
        }

        if (strtolower($name) === 'expert climber' && preg_match('/^once per activation\. this model may ignore vertical distance while resolving the walk or charge action\.?$/', $text) === 1) {
            return [['type' => Effects::IGNORES_MOVEMENT, 'passes' => ['vertical'], 'scope' => 'activation']];
        }

        return [];
    }
}
