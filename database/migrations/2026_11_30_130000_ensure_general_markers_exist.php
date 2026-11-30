<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The tabletop offers every row of the markers table, and a table cannot be set up without the three markers every game uses (Comprehensive Rules
 * Guide, Markers: Scheme markers, Remains markers made when a model is killed, and Strategy markers). A player asked where they were: if the
 * table has no row for one of them it gets one now. Rows that already exist (under "Scheme", "Scheme marker", and so on) are left alone.
 */
return new class extends Migration
{
    /** name => [base in mm, is_strategy] */
    private const MARKERS = [
        'Scheme' => [30, false],
        'Remains' => [30, false],
        'Strategy' => [30, true], // a strategy's own markers say their size; the default is 30mm
    ];

    public function up(): void
    {
        // Only tops up a catalogue that exists. A fresh database starts empty and is filled by the data import or the admin, as every other table is.
        if (! DB::table('markers')->exists()) {
            return;
        }

        foreach (self::MARKERS as $name => [$base, $strategy]) {
            $exists = DB::table('markers')
                ->where(fn ($q) => $q->whereRaw('LOWER(name) = ?', [strtolower($name)])->orWhereRaw('LOWER(name) = ?', [strtolower($name).' marker']))
                ->exists();
            if ($exists) {
                continue;
            }
            DB::table('markers')->insert([
                'name' => $name,
                'slug' => Str::slug($name),
                'base' => (string) $base,
                'is_strategy' => $strategy,
                'is_general' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Nothing to undo: the rows may have been used on a table or renamed since.
    }
};
