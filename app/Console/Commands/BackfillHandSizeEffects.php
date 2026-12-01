<?php

namespace App\Console\Commands;

use App\Models\Ability;
use App\Support\Tabletop\Effects;
use Illuminate\Console\Command;

/**
 * Flags the abilities whose text changes a maximum hand size: "increase their maximum hand size by one" (to the owner) and "the opposing
 * player's maximum hand size is reduced by 1" (to the opponent). Only these two sentences are read, since a card that merely refers to the
 * maximum hand size ("draw up to its maximum hand size") changes nothing. Dry run unless `--write`; an ability with effects is left alone.
 */
class BackfillHandSizeEffects extends Command
{
    protected $signature = 'effects:backfill-hand-size {--write : Save the effects (without it, only list what would be saved)}';

    protected $description = 'Flag abilities that raise or lower a maximum hand size with a hand_size effect, for an editor to review';

    private const NUMBERS = ['one' => 1, 'two' => 2, 'three' => 3, '1' => 1, '2' => 2, '3' => 3];

    public function handle(): int
    {
        $found = [];
        Ability::query()->where('description', 'like', '%hand size%')->orderBy('name')->each(function (Ability $ability) use (&$found) {
            $effect = $ability->effects === [] ? self::read((string) $ability->description) : null;
            if ($effect !== null) {
                $found[] = [$ability, $effect];
            }
        });

        $this->info(($this->option('write') ? 'Flagging ' : 'Would flag ').count($found).' abilities:');
        $this->table(['id', 'name', 'effect'], array_map(
            fn ($row) => [$row[0]->id, $row[0]->name, sprintf('%+d to %s', $row[1]['delta'], $row[1]['applies_to'])],
            $found,
        ));
        if ($this->option('write')) {
            foreach ($found as [$ability, $effect]) {
                $ability->update(['effects' => [$effect]]);
            }
            $this->info('Saved. Check them in the admin (Abilities, Tabletop effects).');
        } else {
            $this->line('Dry run: nothing saved. Run with --write to save.');
        }

        return self::SUCCESS;
    }

    /**
     * The hand-size effect a sentence of ability text states, or null.
     *
     * @return array{type: string, delta: int, applies_to: string, stacks: bool}|null
     */
    public static function read(string $description): ?array
    {
        $text = strtolower(strip_tags($description));
        $number = '(one|two|three|[1-3])';
        if (preg_match('/increases? (?:their|its|the owner.s|your) maximum hand size by '.$number.'\b/u', $text, $m) === 1) {
            return ['type' => Effects::HAND_SIZE, 'delta' => self::NUMBERS[$m[1]], 'applies_to' => 'self', 'stacks' => false];
        }
        if (preg_match('/(?:opposing|enemy|opponent.s) (?:player.s )?maximum hand size is reduced by '.$number.'\b/u', $text, $m) === 1) {
            return ['type' => Effects::HAND_SIZE, 'delta' => -self::NUMBERS[$m[1]], 'applies_to' => 'opponent', 'stacks' => false];
        }

        return null;
    }
}
