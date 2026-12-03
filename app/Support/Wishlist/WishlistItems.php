<?php

namespace App\Support\Wishlist;

use App\Enums\FactionEnum;
use App\Enums\GameSystemEnum;
use App\Models\Character;
use App\Models\Miniature;
use App\Models\Package;
use App\Models\TOS\Unit;
use App\Models\TOS\UnitSculpt;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;

/**
 * A wishlist's items as the page shows them: one flat list, one shape for every kind, with where each one links and (for its owner)
 * whether it is already in the collection.
 */
class WishlistItems
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function for(Wishlist $wishlist, ?User $owner): array
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, WishlistItem> $items */
        $items = $wishlist->items()->with(['wishlistable' => function ($morphTo) {
            $morphTo->morphWith([ // @phpstan-ignore method.notFound
                Character::class => ['standardMiniatures'],
                Miniature::class => ['character'],
                Unit::class => ['sculpts', 'allegiances'],
                UnitSculpt::class => ['unit.allegiances'],
            ]);
        }])->get();

        $owned = $owner ? self::owned($owner) : null;
        $out = [];

        foreach ($items as $item) {
            $model = $item->wishlistable;
            $row = match (true) {
                $model instanceof Character => self::character($model, $owned),
                $model instanceof Miniature => self::miniature($model, $owned),
                $model instanceof Package => self::package($model, $owned),
                $model instanceof Unit => self::unit($model, $owned),
                $model instanceof UnitSculpt => self::sculpt($model, $owned),
                default => null,
            };
            if ($row === null) {
                continue;
            }
            $out[] = [
                'item_id' => $item->id,
                'notes' => $item->notes,
                'priority' => (int) $item->priority,
                'added_at' => $item->created_at?->toDateString(),
                ...$row,
            ];
        }

        // most wanted first, then by name, so the list reads as a shopping order
        usort($out, fn (array $a, array $b) => [$b['priority'], mb_strtolower($a['name'])] <=> [$a['priority'], mb_strtolower($b['name'])]);

        return $out;
    }

    /**
     * @return array{miniatures: array<int, true>, packages: array<int, true>, sculpts: array<int, true>}
     */
    private static function owned(User $user): array
    {
        return [
            'miniatures' => array_fill_keys($user->collectionMiniatures()->allRelatedIds()->all(), true),
            'packages' => array_fill_keys($user->collectionPackages()->allRelatedIds()->all(), true),
            'sculpts' => array_fill_keys($user->collectionUnitSculpts()->allRelatedIds()->all(), true),
        ];
    }

    /**
     * @param  array{miniatures: array<int, true>, packages: array<int, true>, sculpts: array<int, true>}|null  $owned
     * @return array<string, mixed>
     */
    private static function character(Character $c, ?array $owned): array
    {
        /** @var Miniature|null $mini */
        $mini = $c->standardMiniatures->first();

        return [
            'type' => 'character',
            'id' => $c->id,
            'name' => $c->display_name,
            'subtitle' => collect([$c->station?->label(), $c->faction->label()])->filter()->implode(' · '),
            'image' => $mini?->front_image,
            'href' => $mini ? route('characters.view', ['character' => $c->slug, 'miniature' => $mini->id, 'slug' => $c->slug]) : null,
            'faction' => $c->faction->value,
            'allegiance' => null,
            'factions' => [],
            'owned' => $owned ? $c->standardMiniatures->contains(fn (Miniature $m) => isset($owned['miniatures'][$m->id])) : false,
        ];
    }

    /**
     * @param  array{miniatures: array<int, true>, packages: array<int, true>, sculpts: array<int, true>}|null  $owned
     * @return array<string, mixed>
     */
    private static function miniature(Miniature $m, ?array $owned): array
    {
        return [
            'type' => 'miniature',
            'id' => $m->id,
            'name' => $m->display_name,
            'subtitle' => $m->character->display_name,
            'image' => $m->front_image,
            'href' => route('characters.view', ['character' => $m->character->slug, 'miniature' => $m->id, 'slug' => $m->slug]),
            'faction' => $m->character->faction->value,
            'allegiance' => null,
            'factions' => [],
            'owned' => $owned ? isset($owned['miniatures'][$m->id]) : false,
        ];
    }

    /**
     * @param  array{miniatures: array<int, true>, packages: array<int, true>, sculpts: array<int, true>}|null  $owned
     * @return array<string, mixed>
     */
    private static function package(Package $p, ?array $owned): array
    {
        return [
            'type' => 'package',
            'id' => $p->id,
            'name' => $p->name,
            'subtitle' => null,
            'image' => $p->front_image,
            'href' => route($p->game_system === GameSystemEnum::Tos ? 'tos.packages.view' : 'packages.view', $p->slug),
            'faction' => null,
            'allegiance' => null,
            'factions' => collect($p->factions ?? [])->map(fn (string $f) => [
                'value' => $f,
                'label' => FactionEnum::from($f)->label(),
                'logo' => FactionEnum::from($f)->logo(),
            ])->values()->all(),
            'owned' => $owned ? isset($owned['packages'][$p->id]) : false,
        ];
    }

    /**
     * @param  array{miniatures: array<int, true>, packages: array<int, true>, sculpts: array<int, true>}|null  $owned
     * @return array<string, mixed>
     */
    private static function unit(Unit $u, ?array $owned): array
    {
        /** @var UnitSculpt|null $first */
        $first = $u->sculpts->first();
        $allegiance = $u->allegiances->first();

        return [
            'type' => 'unit',
            'id' => $u->id,
            'name' => $u->name,
            'subtitle' => $allegiance?->name,
            'image' => $first?->front_image,
            'href' => $first ? route('tos.units.view', $first->slug) : null,
            'faction' => null,
            'allegiance' => $allegiance?->slug,
            'factions' => [],
            'owned' => $owned ? $u->sculpts->contains(fn (UnitSculpt $s) => isset($owned['sculpts'][$s->id])) : false,
        ];
    }

    /**
     * @param  array{miniatures: array<int, true>, packages: array<int, true>, sculpts: array<int, true>}|null  $owned
     * @return array<string, mixed>
     */
    private static function sculpt(UnitSculpt $s, ?array $owned): array
    {
        return [
            'type' => 'unit_sculpt',
            'id' => $s->id,
            'name' => $s->name ?? $s->unit->name,
            'subtitle' => $s->unit->name,
            'image' => $s->front_image,
            'href' => route('tos.units.view', $s->slug),
            'faction' => null,
            'allegiance' => $s->unit->allegiances->first()?->slug,
            'factions' => [],
            'owned' => $owned ? isset($owned['sculpts'][$s->id]) : false,
        ];
    }
}
