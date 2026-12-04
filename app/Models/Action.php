<?php

namespace App\Models;

use App\Enums\GameModeTypeEnum;
use App\Models\Concerns\HasReleaseStatus;
use App\Models\Contracts\ReleaseStatusContent;
use App\Traits\HasEffects;
use App\Traits\HasGameModeType;
use App\Traits\UsesSelectOptionsScope;
use App\Traits\UsesUpgrades;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Str;

/**
 * @mixin IdeHelperAction
 */
class Action extends Model implements ReleaseStatusContent
{
    use HasEffects;

    /** @use HasFactory<\Database\Factories\ActionFactory> */
    use HasFactory;

    use HasGameModeType;
    use HasReleaseStatus;
    use UsesSelectOptionsScope;
    use UsesUpgrades;

    /**
     * @var array<string>
     */
    protected $guarded = ['id'];

    public function casts(): array
    {
        return [
            'game_mode_type' => GameModeTypeEnum::class,
            'is_signature' => 'boolean',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();
        self::bootSlugName();
    }

    protected static function bootSlugName(): void
    {
        static::creating(function (self $model) {
            $model->slug = Str::slug($model->name);
        });

        static::updating(function (self $model) {
            $model->slug = $model->id.'-'.Str::slug($model->name);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function triggers(): BelongsToMany
    {
        return $this->belongsToMany(Trigger::class, 'action_trigger');
    }

    public function characters(): MorphToMany
    {
        return $this->morphToMany(Character::class, 'characterable')->withPivot('is_signature_action');
    }
}
