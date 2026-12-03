<?php

namespace App\Models;

use App\Enums\FactionEnum;
use App\Enums\ReleaseStatusEnum;
use App\Support\ReleaseStatus\ReleaseAudience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @mixin IdeHelperCrewBuild
 */
class CrewBuild extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Bump this when the references schema changes to invalidate cached references.
     */
    public const REFERENCES_VERSION = 4;

    protected $guarded = ['id'];

    public function casts(): array
    {
        return [
            'faction' => FactionEnum::class,
            'release_status' => ReleaseStatusEnum::class,
            'description' => 'array',
            'crew_data' => 'array',
            'miniature_selections' => 'array',
            'encounter_size' => 'integer',
            'is_archived' => 'boolean',
            'is_public' => 'boolean',
            'references' => 'array',
            'custom_references' => 'array',
            'custom_crew_data' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // The label follows the crew's contents, so every write path (builder, copies, tournaments) keeps it right without asking.
        static::saving(function (CrewBuild $build) {
            if (! $build->exists || $build->isDirty(['master_id', 'crew_data', 'crew_upgrade_id'])) {
                $build->setAttribute('release_status', self::releaseStatusOf($build));
            }
        });

        static::creating(function (CrewBuild $build) {
            if (! $build->share_code) {
                $build->share_code = Str::random(12);
            }
        });
    }

    /**
     * How released this crew is: the least released of its master, the master's totem, its hires and its crew upgrade. Read with no
     * audience restriction, so the stored label is the same whoever saves the crew.
     */
    public static function releaseStatusOf(CrewBuild $build): ReleaseStatusEnum
    {
        return app(ReleaseAudience::class)->unrestricted(function () use ($build) {
            $totemId = $build->master_id ? Character::query()->whereKey($build->master_id)->value('has_totem_id') : null;
            $ids = array_values(array_unique(array_map('intval', array_filter([$build->master_id, $totemId, ...($build->crew_data ?? [])], 'is_numeric'))));

            $statuses = $ids === [] ? [] : Character::query()->whereIn('id', $ids)->pluck('release_status')->all();
            if ($build->crew_upgrade_id) {
                $statuses = [...$statuses, ...Upgrade::query()->whereKey($build->crew_upgrade_id)->pluck('release_status')->all()];
            }

            return ReleaseStatusEnum::leastReleased(array_map(fn ($s) => $s instanceof ReleaseStatusEnum ? $s : ReleaseStatusEnum::from($s), $statuses));
        });
    }

    /**
     * Recompute every crew's label after a character or upgrade changed status. One pass: it reads the few characters and upgrades that are not
     * Released and matches each crew against them, instead of resolving every crew's cards one by one.
     *
     * @return int how many crews changed
     */
    public static function relabelAll(): int
    {
        return app(ReleaseAudience::class)->unrestricted(function () {
            $characters = Character::query()->where('release_status', '!=', ReleaseStatusEnum::Released->value)->pluck('release_status', 'id');
            $upgrades = Upgrade::query()->where('release_status', '!=', ReleaseStatusEnum::Released->value)->pluck('release_status', 'id');
            $totems = Character::query()->whereNotNull('has_totem_id')->pluck('has_totem_id', 'id');
            $changed = 0;

            self::withTrashed()->select(['id', 'master_id', 'crew_data', 'crew_upgrade_id', 'release_status'])
                ->chunkById(500, function ($builds) use ($characters, $upgrades, $totems, &$changed) {
                    foreach ($builds as $build) {
                        $ids = array_filter([$build->master_id, $totems[$build->master_id] ?? null, ...($build->crew_data ?? [])], 'is_numeric');
                        $statuses = collect($ids)->map(fn ($id) => $characters[(int) $id] ?? null)->filter()->all();
                        if ($build->crew_upgrade_id && isset($upgrades[$build->crew_upgrade_id])) {
                            $statuses[] = $upgrades[$build->crew_upgrade_id];
                        }
                        $status = ReleaseStatusEnum::leastReleased($statuses);

                        if ($status !== $build->release_status) {
                            self::withTrashed()->whereKey($build->id)->toBase()->update(['release_status' => $status->value]);
                            $changed++;
                        }
                    }
                });

            return $changed;
        });
    }

    /**
     * The cards that make this crew Beta or Spoiler (a master, totem, hire or crew upgrade that is not Released), as a list of "Name (Beta)".
     * Read with no audience restriction, so an organizer or a message can name them.
     *
     * @return list<string>
     */
    public function unreleasedCardNames(): array
    {
        return app(ReleaseAudience::class)->unrestricted(function () {
            $totemId = $this->master_id ? Character::query()->whereKey($this->master_id)->value('has_totem_id') : null;
            $ids = array_values(array_unique(array_map('intval', array_filter([$this->master_id, $totemId, ...($this->crew_data ?? [])], 'is_numeric'))));

            $names = Character::query()->whereIn('id', $ids)->where('release_status', '!=', ReleaseStatusEnum::Released->value)->get(['display_name', 'release_status'])
                ->map(fn (Character $c) => $c->display_name.' ('.$c->releaseStatus()->label().')')->all();

            if ($this->crew_upgrade_id) {
                $upgrade = Upgrade::query()->whereKey($this->crew_upgrade_id)->where('release_status', '!=', ReleaseStatusEnum::Released->value)->first(['name', 'release_status']);
                if ($upgrade) {
                    $names[] = $upgrade->name.' ('.$upgrade->releaseStatus()->label().')';
                }
            }

            return array_values($names);
        });
    }

    /** Crews this audience may see: no Beta crew for anyone without beta access, and no Spoiler crew for a public API caller who did not ask. */
    public function scopeVisibleToAudience(Builder $query): Builder
    {
        $audience = app(ReleaseAudience::class);
        $hidden = [];
        if (! $audience->canSeeBeta()) {
            $hidden[] = ReleaseStatusEnum::Beta->value;
        }
        if (! $audience->canSeeSpoiler()) {
            $hidden[] = ReleaseStatusEnum::Spoiler->value;
        }

        return $hidden === [] ? $query : $query->whereNotIn($this->qualifyColumn('release_status'), $hidden);
    }

    public function releaseStatus(): ReleaseStatusEnum
    {
        return $this->getAttribute('release_status') ?? ReleaseStatusEnum::Released;
    }

    /** True when the current audience may not open this crew (it holds Beta content they cannot see, or a Spoiler they did not ask for). */
    public function isHiddenFromAudience(): bool
    {
        $status = $this->releaseStatus();
        $audience = app(ReleaseAudience::class);

        return ($status === ReleaseStatusEnum::Beta && ! $audience->canSeeBeta())
            || ($status === ReleaseStatusEnum::Spoiler && ! $audience->canSeeSpoiler());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function master(): BelongsTo
    {
        return $this->belongsTo(Character::class, 'master_id');
    }

    /** Every model in the crew: the master (some have more than one), its totem(s), the hires and any custom models. Needs `master.totem` loaded. */
    public function modelCount(): int
    {
        $totem = $this->master?->totem;

        return ($this->master?->count ?: 1) + ($totem ? ($totem->count ?: 1) : 0) + count($this->crew_data ?? []) + count($this->custom_crew_data ?? []);
    }

    public function copiedFrom(): BelongsTo
    {
        return $this->belongsTo(CrewBuild::class, 'copied_from_id');
    }

    public function crewUpgrade(): BelongsTo
    {
        return $this->belongsTo(Upgrade::class, 'crew_upgrade_id');
    }

    /**
     * Compute reference data (markers, tokens, upgrades, linked characters) for a set of character IDs.
     */
    public static function computeReferences(array $characterIds): array
    {
        // Stored and shared, so never shaped by who is asking.
        return app(ReleaseAudience::class)->unrestricted(fn () => self::buildReferences($characterIds));
    }

    /** @param  array<int, int|string>  $characterIds */
    private static function buildReferences(array $characterIds): array
    {
        if (empty($characterIds)) {
            return ['version' => self::REFERENCES_VERSION, 'markers' => [], 'tokens' => [], 'upgrades' => [], 'characters' => []];
        }

        $characters = Character::with([
            'markers', 'tokens', 'characterUpgrades',
            'summons.miniatures', 'replacesInto.miniatures',
        ])->whereIn('id', $characterIds)->get();

        // Include totems from loaded characters (avoids extra query in refreshReferences)
        $totemIds = $characters->pluck('has_totem_id')->filter()->diff($characterIds)->unique()->values();
        if ($totemIds->isNotEmpty()) {
            $totems = Character::with([
                'markers', 'tokens', 'characterUpgrades',
                'summons.miniatures', 'replacesInto.miniatures',
            ])->whereIn('id', $totemIds)->get();
            $characters = $characters->merge($totems);
        }

        // Also gather references from summoned/replaced characters
        $linkedCharacterIds = $characters->flatMap(fn ($c) => $c->summons->pluck('id')
            ->merge($c->replacesInto->pluck('id'))
        )->unique()->diff($characters->pluck('id'))->values();

        $linkedCharacters = $linkedCharacterIds->isNotEmpty()
            ? Character::with(['markers', 'tokens', 'characterUpgrades'])
                ->whereIn('id', $linkedCharacterIds)->get()
            : collect();

        $allCharacters = $characters->merge($linkedCharacters);

        $markers = $allCharacters->flatMap->markers->unique('id')->sortBy('name')->values()
            ->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'slug' => $m->slug, 'description' => $m->description, 'base' => $m->base])
            ->toArray();

        $tokens = $allCharacters->flatMap->tokens->unique('id')->sortBy('name')->values()
            ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'slug' => $t->slug, 'description' => $t->description])
            ->toArray();

        $upgrades = $allCharacters->flatMap->characterUpgrades->unique('id')->sortBy('name')->values()
            ->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'slug' => $u->slug,
                'front_image' => $u->front_image,
                'back_image' => $u->back_image,
                'type' => $u->type?->label(),
            ])
            ->toArray();

        $linkedChars = collect();
        $mapLinked = function (Character $s, string $type) use ($linkedChars): void {
            $linkedChars->push([
                ...$s->only('id', 'display_name', 'slug', 'faction'),
                'type' => $type,
                // Station + STN surface in the Summon dialog so players can eyeball
                // what kind of model they're bringing in before committing.
                'station' => $s->station?->value,
                'summon_target_number' => $s->summon_target_number,
                'count' => $s->count ?? 1,
                'front_image' => $s->miniatures->first()?->front_image,
                'back_image' => $s->miniatures->first()?->back_image,
                'miniatures' => $s->miniatures->map(fn ($m) => [
                    'id' => $m->id,
                    'display_name' => $m->display_name,
                    'front_image' => $m->front_image,
                    'back_image' => $m->back_image,
                ])->values()->toArray(),
            ]);
        };
        foreach ($characters as $c) {
            $c->summons->each(fn (Character $s) => $mapLinked($s, 'Summons'));
            $c->replacesInto->each(fn (Character $s) => $mapLinked($s, 'Replaces into'));
        }

        return [
            'version' => self::REFERENCES_VERSION,
            'markers' => $markers,
            'tokens' => $tokens,
            'upgrades' => $upgrades,
            'characters' => $linkedChars->unique('id')->sortBy('display_name')->values()->toArray(),
        ];
    }

    /**
     * Check if stored references are present and up-to-date.
     */
    public function hasValidReferences(): bool
    {
        return is_array($this->references)
            && ($this->references['version'] ?? 0) === self::REFERENCES_VERSION;
    }

    /**
     * Ensure references are computed and up-to-date. Rebuilds if missing or stale.
     */
    public function ensureReferences(): void
    {
        if (! $this->hasValidReferences()) {
            $this->refreshReferences();
        }
    }

    /**
     * Recompute and save references based on current crew composition, merged with custom references.
     */
    public function refreshReferences(): void
    {
        $allIds = array_filter(array_merge([$this->master_id], $this->crew_data ?? []));
        $computed = self::computeReferences($allIds);

        // Merge custom references (user-added items not derivable from crew composition)
        /** @var array $custom */
        $custom = $this->custom_references ?? [];
        if (! empty($custom)) {
            $computed = self::mergeCustomReferences($computed, $custom);
        }

        $this->update(['references' => $computed]);
    }

    /**
     * Merge custom reference items into computed references, avoiding duplicates.
     */
    private static function mergeCustomReferences(array $computed, array $custom): array
    {
        foreach (['characters', 'upgrades', 'markers', 'tokens'] as $type) {
            $customItems = $custom[$type] ?? [];
            if (empty($customItems)) {
                continue;
            }
            $existingIds = collect($computed[$type])->pluck('id')->toArray();
            foreach ($customItems as $item) {
                if (! in_array($item['id'], $existingIds)) {
                    $computed[$type][] = $item;
                }
            }
        }

        return $computed;
    }
}
