<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Based (table ready)" used to be the last stage and counted as painted; it now comes before "Painted", which is the finished state. A model
 * that was marked based under the old order was painted and based, so it becomes painted: the painted counts people already have stay as they were.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('collection_models')->where('stage', 'based')->update(['stage' => 'painted']);
    }

    public function down(): void
    {
        // Painted models cannot be told apart from the ones that were painted and based; they stay painted.
    }
};
