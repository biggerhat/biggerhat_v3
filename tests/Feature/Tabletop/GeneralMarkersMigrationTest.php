<?php

use App\Models\Marker;
use App\Support\Tabletop\MarkerCatalogue;
use Illuminate\Support\Facades\DB;

function runGeneralMarkersMigration(): void
{
    (require database_path('migrations/2026_11_30_130000_ensure_general_markers_exist.php'))->up();
}

it('gives the tabletop the Scheme, Remains and Strategy markers when the table has none of them', function () {
    DB::table('markers')->delete();
    Marker::factory()->create(['name' => 'Pyre', 'base' => 30]);
    runGeneralMarkersMigration();

    $options = collect(MarkerCatalogue::options())->keyBy('name');
    expect($options->keys()->all())->toEqualCanonicalizing(['Pyre', 'Remains', 'Scheme', 'Strategy'])
        ->and($options['Strategy']['strategy'])->toBeTrue()
        ->and($options['Scheme']['strategy'])->toBeFalse()
        ->and($options['Scheme']['base_mm'])->toBe(30)
        ->and($options['Strategy']['base_mm'])->toBe(50);
});

it('leaves a marker that already exists alone, under either name, and does nothing twice', function () {
    DB::table('markers')->delete();
    Marker::factory()->create(['name' => 'Scheme Marker', 'base' => 40]);
    Marker::factory()->create(['name' => 'strategy', 'base' => 30, 'is_strategy' => true]);

    runGeneralMarkersMigration();
    runGeneralMarkersMigration();

    expect(Marker::count())->toBe(3)
        ->and(Marker::where('name', 'Scheme Marker')->value('base'))->toBe('40')
        ->and(Marker::where('name', 'Remains')->count())->toBe(1);
});

it('adds nothing to a database with no markers at all', function () {
    DB::table('markers')->delete();
    runGeneralMarkersMigration();

    expect(Marker::count())->toBe(0);
});
