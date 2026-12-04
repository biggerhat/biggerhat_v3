<?php

namespace App\Support\ReleaseStatus;

use App\Enums\UpgradeDomainTypeEnum;
use App\Models\Ability;
use App\Models\Action;
use App\Models\Character;
use App\Models\Contracts\ReleaseStatusContent;
use App\Models\Keyword;
use App\Models\Marker;
use App\Models\Miniature;
use App\Models\Scopes\ReleaseStatusScope;
use App\Models\Token;
use App\Models\Trigger;
use App\Models\Upgrade;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/** The kinds of content that carry a release status, keyed by the short name used in admin URLs and payloads. */
final class ReleaseContent
{
    /** @var array<string, array{model: class-string<Model>, label: string}> */
    private const TYPES = [
        'character' => ['model' => Character::class, 'label' => 'Character'],
        'miniature' => ['model' => Miniature::class, 'label' => 'Miniature'],
        'keyword' => ['model' => Keyword::class, 'label' => 'Keyword'],
        'ability' => ['model' => Ability::class, 'label' => 'Ability'],
        'action' => ['model' => Action::class, 'label' => 'Action'],
        'trigger' => ['model' => Trigger::class, 'label' => 'Trigger'],
        'upgrade' => ['model' => Upgrade::class, 'label' => 'Upgrade'],
        'token' => ['model' => Token::class, 'label' => 'Token'],
        'marker' => ['model' => Marker::class, 'label' => 'Marker'],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::TYPES);
    }

    /** @return array<string, string> key => label */
    public static function labels(): array
    {
        return array_map(fn (array $t) => $t['label'], self::TYPES);
    }

    /** @return class-string<Model> */
    public static function modelFor(string $type): string
    {
        return self::TYPES[$type]['model'] ?? throw new InvalidArgumentException("Unknown release content type [{$type}].");
    }

    /**
     * A query on this kind of content that sees every release status (admin screens and the transitioner reach Beta rows whoever asks).
     *
     * @return Builder<Model>
     */
    public static function query(string $type): Builder
    {
        return self::modelFor($type)::query()->withoutGlobalScope(ReleaseStatusScope::class);
    }

    public static function typeOf(Model $model): string
    {
        foreach (self::TYPES as $key => $type) {
            if ($model instanceof $type['model']) {
                return $key;
            }
        }

        throw new InvalidArgumentException('Not release-status content: '.$model::class);
    }

    public static function label(Model $model): string
    {
        return self::TYPES[self::typeOf($model)]['label'];
    }

    public static function name(Model $model): string
    {
        return (string) $model->getAttribute($model instanceof Character || $model instanceof Miniature ? 'display_name' : 'name');
    }

    /**
     * One row (the shape the admin pages read) for a model.
     *
     * @return array<string, mixed>
     */
    public static function describe(Model $model, ?User $viewer = null): array
    {
        if (! $model instanceof ReleaseStatusContent) {
            throw new InvalidArgumentException('Not release-status content: '.$model::class);
        }

        return [
            'type' => self::typeOf($model),
            'type_label' => self::label($model),
            'id' => $model->getKey(),
            'name' => self::name($model),
            'release_status' => $model->releaseStatus()->value,
            'released_at' => $model->releasedAt()?->toIso8601String(),
            // Only for someone who may open the edit page, so a release manager without the matching view_* permission gets a plain name, not a 403.
            'edit_url' => $viewer?->can(self::viewPermission($model)) ? self::editUrl($model) : null,
        ];
    }

    /** The permission that opens this item's admin edit page. */
    public static function viewPermission(Model $model): string
    {
        return match (true) {
            $model instanceof Character => 'view_character',
            $model instanceof Miniature => 'view_miniature',
            $model instanceof Keyword => 'view_keyword',
            $model instanceof Ability => 'view_ability',
            $model instanceof Action => 'view_action',
            $model instanceof Trigger => 'view_trigger',
            $model instanceof Token => 'view_token',
            $model instanceof Marker => 'view_marker',
            $model instanceof Upgrade => $model->domain === UpgradeDomainTypeEnum::Crew ? 'view_crew' : 'view_upgrade',
            default => throw new InvalidArgumentException('Not release-status content: '.$model::class),
        };
    }

    public static function editUrl(Model $model): string
    {
        return match (true) {
            $model instanceof Character => route('admin.characters.edit', $model->slug),
            $model instanceof Miniature => route('admin.miniatures.edit', $model->id),
            $model instanceof Keyword => route('admin.keywords.edit', $model->slug),
            $model instanceof Ability => route('admin.abilities.edit', $model->slug),
            $model instanceof Action => route('admin.actions.edit', $model->slug),
            $model instanceof Trigger => route('admin.triggers.edit', $model->slug),
            $model instanceof Token => route('admin.tokens.edit', $model->slug),
            $model instanceof Marker => route('admin.markers.edit', $model->slug),
            $model instanceof Upgrade => $model->domain === UpgradeDomainTypeEnum::Crew
                ? route('admin.crews.edit', $model->slug)
                : route('admin.upgrades.edit', $model->slug),
            default => throw new InvalidArgumentException('Not release-status content: '.$model::class),
        };
    }
}
