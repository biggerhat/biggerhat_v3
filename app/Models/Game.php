<?php

namespace App\Models;

use App\Enums\DeploymentEnum;
use App\Enums\GameFormatEnum;
use App\Enums\GameOriginEnum;
use App\Enums\GamePlayModeEnum;
use App\Enums\GameStatusEnum;
use App\Enums\PoolSeasonEnum;
use App\Enums\ReleaseStatusEnum;
use App\Models\Campaign\CampaignGame;
use App\Observers\GameObserver;
use App\Support\ReleaseStatus\ReleaseAudience;
use App\Traits\LogsCreationActivity;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property GameStatusEnum $status
 * @property DeploymentEnum|null $deployment
 * @property PoolSeasonEnum $season
 * @property GameFormatEnum $format
 * @property GamePlayModeEnum|null $play_mode
 * @property int|null $tabletop_layout_id
 * @property-read TabletopLayout|null $tabletopLayout
 *
 * @mixin IdeHelperGame
 */
#[ObservedBy(GameObserver::class)]
class Game extends Model
{
    use HasFactory, LogsCreationActivity, SoftDeletes;

    protected $guarded = ['id'];

    protected $appends = ['season_label'];

    public function getSeasonLabelAttribute(): string
    {
        return $this->season?->label() ?? '';
    }

    public function casts(): array
    {
        return [
            'release_status' => ReleaseStatusEnum::class,
            'status' => GameStatusEnum::class,
            'deployment' => DeploymentEnum::class,
            'season' => PoolSeasonEnum::class,
            'format' => GameFormatEnum::class,
            'origin' => GameOriginEnum::class,
            'play_mode' => GamePlayModeEnum::class,
            'scheme_pool' => 'array',
            'loot_state' => 'array',
            'board_state' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'is_tie' => 'boolean',
            'is_solo' => 'boolean',
            'is_observable' => 'boolean',
            'is_public' => 'boolean',
            'settings' => 'array',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $game) {
            if (! $game->uuid) {
                $game->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /** @return BelongsTo<TabletopLayout, $this> */
    public function tabletopLayout(): BelongsTo
    {
        return $this->belongsTo(TabletopLayout::class);
    }

    /** @return HasMany<GamePlayer, $this> */
    public function players(): HasMany
    {
        return $this->hasMany(GamePlayer::class)->orderBy('slot');
    }

    public function strategy(): BelongsTo
    {
        return $this->belongsTo(Strategy::class);
    }

    public function crewMembers(): HasMany
    {
        return $this->hasMany(GameCrewMember::class);
    }

    public function turns(): HasMany
    {
        return $this->hasMany(GameTurn::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(GameLog::class);
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'winner_id');
    }

    /** TournamentGame this tracker game was created for, if any. */
    public function tournamentGame(): HasOne
    {
        return $this->hasOne(TournamentGame::class);
    }

    /** CampaignGame wrapper this tracker game was created for, if any. */
    public function campaignGame(): HasOne
    {
        return $this->hasOne(CampaignGame::class, 'base_game_id');
    }

    public function playerOne(): ?GamePlayer
    {
        return $this->players->firstWhere('slot', 1);
    }

    public function playerTwo(): ?GamePlayer
    {
        return $this->players->firstWhere('slot', 2);
    }

    public function playerForUser(int $userId): ?GamePlayer
    {
        return $this->players->firstWhere('user_id', $userId);
    }

    public function opponentForUser(int $userId): ?GamePlayer
    {
        return $this->players->first(fn (GamePlayer $p) => $p->user_id !== $userId);
    }

    public function isFull(): bool
    {
        return $this->players->count() >= 2;
    }

    public function schemes()
    {
        return Scheme::whereIn('id', $this->scheme_pool ?? [])->get();
    }

    /** Games the user participates in (slot 1 or 2) and hasn't hidden. */
    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->whereHas('players', fn ($q) => $q->where('user_id', $userId)->whereNull('hidden_at'));
    }

    /** Games still being played (setup through in_progress). */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotIn('status', [GameStatusEnum::Completed->value, GameStatusEnum::Abandoned->value]);
    }

    /** Games that have finished (completed or abandoned). */
    public function scopeCompleted(Builder $query): Builder
    {
        return $query->whereIn('status', [GameStatusEnum::Completed->value, GameStatusEnum::Abandoned->value]);
    }

    /** Games entered by hand after being played somewhere else. */
    public function scopeLogged(Builder $query): Builder
    {
        return $query->where('origin', GameOriginEnum::Logged->value);
    }

    /**
     * What the public API lists: games whose owner opted in. A tracked game is open to anyone with its link once it is finished, but a list
     * would let anyone walk every game and the names in it, so it only holds the ones the owner made observable; a logged game is private
     * unless its owner made it public.
     */
    public function releaseStatus(): ReleaseStatusEnum
    {
        return $this->getAttribute('release_status') ?? ReleaseStatusEnum::Released;
    }

    /**
     * Set the label from the cards in the game: the least released character on either side's crew. Read with no audience restriction, so it
     * is the same whoever triggers it. Call after a crew is copied into the game.
     */
    public function syncReleaseStatus(): void
    {
        $status = app(ReleaseAudience::class)->unrestricted(function () {
            $ids = GameCrewMember::query()->where('game_id', $this->id)->whereNotNull('character_id')->distinct()->pluck('character_id');

            return ReleaseStatusEnum::leastReleased(
                Character::query()->whereIn('id', $ids)->pluck('release_status')->map(fn ($s) => $s instanceof ReleaseStatusEnum ? $s : ReleaseStatusEnum::from($s))->all(),
            );
        });

        if ($status !== $this->releaseStatus()) {
            self::query()->whereKey($this->id)->toBase()->update(['release_status' => $status->value]);
            $this->setAttribute('release_status', $status);
            $this->syncOriginalAttribute('release_status');
        }
    }

    /**
     * Relabel every game after a character changed status: one pass over the few characters that are not Released and the games they appear in.
     *
     * @return int how many games changed
     */
    public static function relabelAll(): int
    {
        return app(ReleaseAudience::class)->unrestricted(function () {
            $unreleased = Character::query()->where('release_status', '!=', ReleaseStatusEnum::Released->value)->pluck('release_status', 'id');

            $byGame = [];
            if ($unreleased->isNotEmpty()) {
                GameCrewMember::query()->whereIn('character_id', $unreleased->keys())->select(['id', 'game_id', 'character_id'])
                    ->chunkById(1000, function ($rows) use ($unreleased, &$byGame) {
                        foreach ($rows as $row) {
                            $byGame[$row->game_id][] = $unreleased[$row->character_id];
                        }
                    });
            }

            $target = array_map(fn (array $statuses) => ReleaseStatusEnum::leastReleased(array_map(fn ($s) => $s instanceof ReleaseStatusEnum ? $s : ReleaseStatusEnum::from($s), $statuses)), $byGame);
            $changed = 0;

            foreach ([ReleaseStatusEnum::Beta, ReleaseStatusEnum::Spoiler] as $status) {
                $ids = array_keys(array_filter($target, fn (ReleaseStatusEnum $t) => $t === $status));
                foreach (array_chunk($ids, 500) as $chunk) {
                    $changed += self::query()->whereIn('id', $chunk)->where('release_status', '!=', $status->value)->toBase()->update(['release_status' => $status->value]);
                }
            }

            // Games that are labelled but no longer hold anything unreleased.
            $changed += self::query()->where('release_status', '!=', ReleaseStatusEnum::Released->value)
                ->when($target !== [], fn ($q) => $q->whereNotIn('id', array_keys($target)))
                ->toBase()->update(['release_status' => ReleaseStatusEnum::Released->value]);

            return $changed;
        });
    }

    /** Games this audience may see: no Beta game for anyone without beta access, and no Spoiler game for a public API caller who did not ask. */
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

    public function isHiddenFromAudience(): bool
    {
        $audience = app(ReleaseAudience::class);

        return ($this->releaseStatus() === ReleaseStatusEnum::Beta && ! $audience->canSeeBeta())
            || ($this->releaseStatus() === ReleaseStatusEnum::Spoiler && ! $audience->canSeeSpoiler());
    }

    public function scopePubliclyListed(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $t) => $t->where('origin', '!=', GameOriginEnum::Logged->value)->where('is_observable', true))
            ->orWhere(fn (Builder $l) => $l->where('origin', GameOriginEnum::Logged->value)->where('is_public', true)));
    }

    /** Whether one game may be read through the public API by its address: any finished tracked game (as on the site), a logged one only if public. */
    public function isReadableByApi(): bool
    {
        return ! $this->isLogged() || $this->is_public;
    }

    public function isLogged(): bool
    {
        return $this->origin === GameOriginEnum::Logged;
    }

    /** Recently-active games opted into public observation, excluding abandoned. */
    public function scopeObservable(Builder $query): Builder
    {
        return $query->where('is_observable', true)
            ->where('updated_at', '>=', now()->subDay())
            ->where('status', '!=', GameStatusEnum::Abandoned->value);
    }
}
