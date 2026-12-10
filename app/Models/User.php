<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\PermissionEnum;
use App\Models\TOS\Asset;
use App\Models\TOS\UnitSculpt;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Traits\LogsAdminActivity;
use App\Traits\UsesSlugName;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Lab404\Impersonate\Models\Impersonate;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @mixin IdeHelperUser
 */
class User extends Authenticatable
{
    use HasApiTokens;

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    use HasRoles;
    use Impersonate;
    use LogsAdminActivity;
    use UsesSlugName;

    protected static function booted(): void
    {
        // The database cascades the user's custom cards away without firing model events, so their saved card image
        // folders have to be cleared here, while the ids can still be looked up.
        static::deleting(function (User $user) {
            $disk = Storage::disk('public');
            CustomCharacter::withTrashed()->where('user_id', $user->id)->pluck('id')->each(fn ($id) => $disk->deleteDirectory("custom-characters/{$id}"));
            CustomUpgrade::withTrashed()->where('user_id', $user->id)->pluck('id')->each(fn ($id) => $disk->deleteDirectory("custom-upgrades/{$id}"));
            CustomCardVersion::where('versionable_type', (new CustomCharacter)->getMorphClass())
                ->whereIn('versionable_id', CustomCharacter::withTrashed()->where('user_id', $user->id)->select('id'))->delete();
            CustomCardVersion::where('versionable_type', (new CustomUpgrade)->getMorphClass())
                ->whereIn('versionable_id', CustomUpgrade::withTrashed()->where('user_id', $user->id)->select('id'))->delete();
        });
    }

    /**
     * Only super_admin can impersonate. Anyone can be impersonated except
     * other super_admins (avoids accidental privilege confusion).
     */
    public function canImpersonate(): bool
    {
        return $this->hasRole('super_admin');
    }

    public function canBeImpersonated(): bool
    {
        return ! $this->hasRole('super_admin');
    }

    /** Whether this user holds the Ko-fi supporter recognition role. */
    /** May this person see and play Beta game content (the `use_beta_content` permission, which a super admin holds)? */
    public function canUseBetaContent(): bool
    {
        return $this->hasRole('super_admin') || $this->can(PermissionEnum::UseBetaContent->value);
    }

    public function isSupporter(): bool
    {
        return $this->hasRole('supporter');
    }

    /**
     * Not in $appends — only included in serialization when a call site
     * explicitly does ->append('is_supporter'), so hasRole() isn't run (and
     * roles() isn't lazy-loaded) on every User serialized anywhere in the app.
     */
    public function getIsSupporterAttribute(): bool
    {
        return $this->isSupporter();
    }

    /**
     * Send the password reset notification using the BiggerHat-branded email.
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $guarded = [
        'id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'supporter_since' => 'date',
            'show_on_supporters_page' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Miniature, $this>
     */
    public function collectionMiniatures(): BelongsToMany
    {
        return $this->belongsToMany(Miniature::class, 'user_miniatures')
            ->withPivot('quantity', 'is_built', 'is_painted')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<Package, $this>
     */
    public function collectionPackages(): BelongsToMany
    {
        return $this->belongsToMany(Package::class, 'user_packages')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<UnitSculpt, $this>
     */
    public function collectionUnitSculpts(): BelongsToMany
    {
        return $this->belongsToMany(UnitSculpt::class, 'user_unit_sculpts')
            ->withPivot('quantity', 'is_built', 'is_painted', 'built_count', 'painted_count')
            ->withTimestamps();
    }

    /**
     * Adjunct-limit Assets — physical swap-in models tracked in the
     * collection the same way a Unit sculpt is (see Asset::isAdjunct()).
     *
     * @return BelongsToMany<Asset, $this>
     */
    public function collectionAssets(): BelongsToMany
    {
        return $this->belongsToMany(Asset::class, 'user_tos_assets')
            ->withPivot('quantity', 'is_built', 'is_painted')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Wishlist, $this>
     */
    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    /**
     * @return BelongsToMany<Channel, $this>
     */
    public function channels(): BelongsToMany
    {
        return $this->belongsToMany(Channel::class);
    }

    /** @return HasMany<BlogPost, $this> */
    public function blogPosts(): HasMany
    {
        return $this->hasMany(BlogPost::class);
    }

    /** @return HasMany<CustomCharacter, $this> */
    public function customCharacters(): HasMany
    {
        return $this->hasMany(CustomCharacter::class);
    }

    /** @return HasMany<CrewBuild, $this> */
    public function crewBuilds(): HasMany
    {
        return $this->hasMany(CrewBuild::class);
    }

    /** @return HasMany<Game, $this> */
    public function games(): HasMany
    {
        return $this->hasMany(Game::class, 'creator_id');
    }

    /** @return HasMany<Tournament, $this> */
    public function tournaments(): HasMany
    {
        return $this->hasMany(Tournament::class, 'creator_id');
    }

    public function savedSearches(): HasMany
    {
        return $this->hasMany(SavedSearch::class);
    }

    public function meta(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Meta::class);
    }

    /** @return HasMany<Friendship, $this> */
    public function friendshipsSent(): HasMany
    {
        return $this->hasMany(Friendship::class, 'requester_id');
    }

    /** @return HasMany<Friendship, $this> */
    public function friendshipsReceived(): HasMany
    {
        return $this->hasMany(Friendship::class, 'addressee_id');
    }

    /**
     * Plain query-scoped helpers rather than one Eloquent relation — the
     * asymmetric requester/addressee-with-acceptance-state shape doesn't map
     * cleanly to a single relation.
     */
    public function isFriendsWith(User $other): bool
    {
        return Friendship::query()->between($this->id, $other->id)->accepted()->exists();
    }

    /** @return \Illuminate\Support\Collection<int, Friendship> */
    public function pendingFriendRequestsReceived(): \Illuminate\Support\Collection
    {
        return $this->friendshipsReceived()->pending()->with('requester:id,name')->get();
    }

    /** @return \Illuminate\Support\Collection<int, Friendship> */
    public function pendingFriendRequestsSent(): \Illuminate\Support\Collection
    {
        return $this->friendshipsSent()->pending()->with('addressee:id,name')->get();
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    public function acceptedFriends(): \Illuminate\Support\Collection
    {
        return $this->friendshipsSent()->accepted()->with('addressee:id,name')->get()->pluck('addressee')
            ->concat($this->friendshipsReceived()->accepted()->with('requester:id,name')->get()->pluck('requester'))
            ->sortBy('name')
            ->values();
    }
}
