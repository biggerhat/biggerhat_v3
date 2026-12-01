<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A list of typed effects the tabletop acts on (hand size, terrain a model ignores or creates), next to the card text. The text stays the
 * source of truth for people; see App\Support\Tabletop\Effects for the shape and docs/plans/vtt-terrain-and-rules.md for why.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['abilities', 'actions', 'triggers'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->json('effects')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['abilities', 'actions', 'triggers'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn('effects');
            });
        }
    }
};
