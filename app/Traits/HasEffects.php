<?php

namespace App\Traits;

use App\Support\Tabletop\Effects;
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * The `effects` column of an ability, action or trigger: read as a list (empty when none), and cleaned to the stored shape on every write
 * (App\Support\Tabletop\Effects), so an admin edit and an import cannot disagree about it.
 */
trait HasEffects
{
    /** @return Attribute<list<array<string, mixed>>, mixed> */
    protected function effects(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? [] : (json_decode($value, true) ?: []),
            set: function (mixed $value) {
                $clean = Effects::clean($value);

                return $clean === null ? null : json_encode($clean);
            },
        );
    }
}
