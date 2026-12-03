<?php

namespace App\Models;

use App\Models\Concerns\HasReleaseStatus;
use App\Models\Contracts\ReleaseStatusContent;
use App\Observers\MiniatureObserver;
use App\Traits\UsesSelectOptionsScope;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * @mixin IdeHelperMiniature
 */
#[ObservedBy(MiniatureObserver::class)]
class Miniature extends Model implements ReleaseStatusContent
{
    /** @use HasFactory<\Database\Factories\MiniatureFactory> */
    use HasFactory;

    use HasReleaseStatus;
    use UsesSelectOptionsScope;

    protected $guarded = ['id'];

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class, 'character_id', 'id');
    }

    public function blueprints(): MorphToMany
    {
        return $this->morphedByMany(Blueprint::class, 'miniatureable');
    }

    public function packages(): MorphToMany
    {
        return $this->morphedByMany(Package::class, 'miniatureable');
    }

    public function podLinks(): MorphToMany
    {
        return $this->morphToMany(PodLink::class, 'taggable', 'pod_link_taggables');
    }
}
