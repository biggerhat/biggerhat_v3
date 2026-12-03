<?php

namespace App\Support\Wishlist;

use App\Models\Character;
use App\Models\Miniature;
use App\Models\Package;
use App\Models\TOS\Unit;
use App\Models\TOS\UnitSculpt;
use App\Models\User;
use App\Support\Collection\CollectionModels;
use Illuminate\Database\Eloquent\Model;

/**
 * "Got it": what putting a wishlist item into the collection means for each kind of item. Mirrors the collection's own add buttons
 * (a character adds its standard miniatures, a package is recorded and adds what it holds, a TOS unit adds its first sculpt), so a
 * wishlist and the collection page agree.
 */
class MoveToCollection
{
    public static function move(User $user, Model $item): void
    {
        if ($item instanceof Character) {
            CollectionModels::addMissing($user, $item->standardMiniatures()->pluck('id'));
        } elseif ($item instanceof Miniature) {
            CollectionModels::addMissing($user, [$item->id]);
        } elseif ($item instanceof Package) {
            if (! $user->collectionPackages()->where('package_id', $item->id)->exists()) {
                $user->collectionPackages()->attach($item->id);
            }
            $item->loadMissing('characters.standardMiniatures', 'tosUnits.sculpts');
            CollectionModels::addMissing($user, $item->characters->flatMap(fn (Character $c) => $c->standardMiniatures->pluck('id')));
            foreach ($item->tosUnits as $unit) {
                /** @var UnitSculpt|null $first */
                $first = $unit->sculpts->sortBy('id')->first();
                self::addSculpt($user, $first);
            }
        } elseif ($item instanceof Unit) {
            /** @var UnitSculpt|null $first */
            $first = $item->sculpts()->orderBy('id')->first();
            self::addSculpt($user, $first);
        } elseif ($item instanceof UnitSculpt) {
            self::addSculpt($user, $item);
        }
    }

    private static function addSculpt(User $user, ?UnitSculpt $sculpt): void
    {
        if ($sculpt && ! $user->collectionUnitSculpts()->where('unit_sculpt_id', $sculpt->id)->exists()) {
            $user->collectionUnitSculpts()->attach($sculpt->id, ['quantity' => 1]);
        }
    }
}
