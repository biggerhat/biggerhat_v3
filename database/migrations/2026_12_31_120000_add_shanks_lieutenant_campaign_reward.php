<?php

use App\Enums\CharacterStationEnum;
use App\Models\Token;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const NAME = 'Shanks\'s Lieutenant';

    /**
     * Adds Shanks's Lieutenant (Index of the Untold pg 102), the co-op encounter reward a player may add to
     * their arsenal. Campaign game mode keeps him out of every hiring list; only the Arsenal Sheet's Add Model
     * offers him. The book gives him no faction but the column requires one, so he is filed as Outcasts.
     * Card images are uploaded in admin afterwards.
     *
     * Does nothing if he already exists, or on a database with no characters (a fresh install or the tests).
     */
    public function up(): void
    {
        if (! DB::table('characters')->exists() || DB::table('characters')->where('name', self::NAME)->exists()) {
            return;
        }

        DB::transaction(function () {
            $now = now();
            $characterId = DB::table('characters')->insertGetId([
                'name' => self::NAME,
                'display_name' => self::NAME,
                'slug' => Str::slug(self::NAME),
                'faction' => 'outcasts',
                'station' => null,
                'station_sort_order' => CharacterStationEnum::NON_STATION_SORT_ORDER,
                'game_mode_type' => 'campaign',
                'cost' => 7,
                'health' => 11,
                'size' => 2,
                'base' => 30,
                'defense' => 6,
                'willpower' => 4,
                'speed' => 5,
                'count' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach (['Henchman', 'Unique', 'Living', 'Fate-Bound'] as $name) {
                $slug = Str::slug($name);
                $id = DB::table('characteristics')->where('slug', $slug)->value('id')
                    ?? DB::table('characteristics')->insertGetId(['name' => strtolower($name), 'slug' => $slug, 'created_at' => $now, 'updated_at' => $now]);
                $this->link($characterId, 'App\\Models\\Characteristic', (int) $id);
            }

            $this->link($characterId, 'App\\Models\\Ability', $this->ability(
                'Come and Get Me!',
                'Brawler models prioritize targeting this model over all other targets.',
            ));
            $this->link($characterId, 'App\\Models\\Ability', $this->ability(
                'Hotheaded',
                'When this model ends its activation, if there are no enemy models within 6" it deals 3 irreducible damage to itself. This ability cannot reduce this model below 1 health.',
            ));

            $criticalStrike = $this->trigger('Critical Strike', 'Ram', 'When resolving, this action deals +1 damage to the target.');
            $unnaturalVigor = $this->trigger('Unnatural Vigor', 'Crow', 'This model heals 2.');
            $mockingJeers = $this->trigger('Mocking Jeers', 'Tome', 'A non-Boss enemy within 6" gains an Entranced token.');

            $actions = [
                [['name' => 'Brass Knuckles', 'type' => 'attack', 'range' => 1, 'range_type' => 'melee', 'stat' => 6, 'resisted_by' => 'Df', 'damage' => '3'], false, [$criticalStrike, $unnaturalVigor]],
                [['name' => 'W&S Pistol', 'type' => 'attack', 'range' => 12, 'range_type' => 'missile', 'stat' => 6, 'resisted_by' => 'Df', 'damage' => '2'], false, [$unnaturalVigor]],
                [['name' => 'Intimidating Command', 'type' => 'attack', 'range' => 8, 'range_type' => 'magic', 'stat' => 5, 'resisted_by' => 'Wp', 'target_number' => 12, 'damage' => '1',
                    'description' => 'This action may target friendly models. Target declares an action, chosen and controlled by this model.'], true, []],
                [['name' => 'Read their Playbook', 'type' => 'tactical', 'stat' => 0, 'target_number' => 6,
                    'description' => 'Choose an opponent. Reveal the top card of the chosen opponent\'s deck. This model may discard it.'], true, [$mockingJeers]],
            ];
            foreach ($actions as [$attributes, $signature, $triggerIds]) {
                $this->link($characterId, 'App\\Models\\Action', $this->action($attributes + ['is_signature' => $signature], $triggerIds), $signature);
            }

            if ($tokenId = DB::table('tokens')->where('name', 'Entranced')->value('id')) {
                $this->link($characterId, Token::class, (int) $tokenId);
            }
        });
    }

    public function down(): void
    {
        // Left in place: he may already be in players' arsenals.
    }

    private function link(int $characterId, string $type, int $id, bool $signature = false): void
    {
        DB::table('characterables')->insert([
            'character_id' => $characterId,
            'characterable_type' => $type,
            'characterable_id' => $id,
            'is_signature_action' => $signature,
        ]);
    }

    private function ability(string $name, string $description): int
    {
        return (int) (DB::table('abilities')->whereNull('deleted_at')->where('name', $name)->where('description', $description)->value('id')
            ?? $this->insertNamed('abilities', ['name' => $name, 'description' => $description]));
    }

    private function trigger(string $name, string $suits, string $description): int
    {
        return (int) (DB::table('triggers')->whereNull('deleted_at')->where('name', $name)->where('suits', $suits)->where('description', $description)->value('id')
            ?? $this->insertNamed('triggers', ['name' => $name, 'suits' => $suits, 'description' => $description]));
    }

    /**
     * Actions are shared between characters, so an identical one (same stats, text and triggers) is reused.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, int>  $triggerIds
     */
    private function action(array $attributes, array $triggerIds): int
    {
        sort($triggerIds);
        $matches = DB::table('actions')->whereNull('deleted_at')->where($attributes)->pluck('id');
        foreach ($matches as $id) {
            if (DB::table('action_trigger')->where('action_id', $id)->orderBy('trigger_id')->pluck('trigger_id')->map(fn ($t) => (int) $t)->all() === $triggerIds) {
                return (int) $id;
            }
        }

        $id = $this->insertNamed('actions', $attributes);
        foreach ($triggerIds as $triggerId) {
            DB::table('action_trigger')->insert(['action_id' => $id, 'trigger_id' => $triggerId]);
        }

        return $id;
    }

    /**
     * New rows are Campaign mode. The slug carries the id, as repeated names do elsewhere (action slugs are unique).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function insertNamed(string $table, array $attributes): int
    {
        $slug = Str::slug($attributes['name']);
        $id = DB::table($table)->insertGetId($attributes + [
            'slug' => $slug.'-'.Str::random(8),
            'game_mode_type' => 'campaign',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table($table)->where('id', $id)->update(['slug' => "{$id}-{$slug}"]);

        return $id;
    }
};
