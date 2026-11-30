<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two campaign rules that were identified by an upgrade's name now have a flag an admin can see and set, so renaming a row cannot switch the rule off:
 * - `campaign_adds_soulstone_cost` (injuries): the injury raises the model's soulstone cost by 1 (Headstrong, pg 34).
 * - `campaign_grants_advancement_ability` (equipment): its red joker gives a model an ability from the leader ability advancement table (Mutagen Injector, pg 27).
 * The rows that carry the book's names get the flags once, here; the seeder sets them from then on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('upgrades', function (Blueprint $table) {
            if (! Schema::hasColumn('upgrades', 'campaign_adds_soulstone_cost')) {
                $table->boolean('campaign_adds_soulstone_cost')->default(false);
            }
            if (! Schema::hasColumn('upgrades', 'campaign_grants_advancement_ability')) {
                $table->boolean('campaign_grants_advancement_ability')->default(false);
            }
        });

        DB::table('upgrades')->where('campaign_upgrade_kind', 'injury')->where('name', 'Headstrong')->update(['campaign_adds_soulstone_cost' => true]);
        DB::table('upgrades')->where('campaign_upgrade_kind', 'equipment')->where('name', 'Mutagen Injector')->update(['campaign_grants_advancement_ability' => true]);
    }

    public function down(): void
    {
        Schema::table('upgrades', function (Blueprint $table) {
            foreach (['campaign_adds_soulstone_cost', 'campaign_grants_advancement_ability'] as $column) {
                if (Schema::hasColumn('upgrades', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
