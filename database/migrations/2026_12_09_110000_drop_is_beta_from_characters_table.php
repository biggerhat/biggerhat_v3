<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `characters.is_beta` was a display-only badge that nothing used. Release status (`release_status` = beta) replaces it.
 * Nothing was marked beta, so there is nothing to carry over. See docs/plans/release-status.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->dropIndex(['is_beta']);
            $table->dropColumn('is_beta');
        });
    }

    public function down(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->boolean('is_beta')->default(false);
            $table->index('is_beta');
        });
    }
};
