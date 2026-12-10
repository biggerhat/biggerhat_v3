<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A crew is as unreleased as the least released thing in it (its master, totem, hires and crew upgrade): Beta, Spoiler or Released.
 * Kept on the crew so lists can filter on it. CrewBuild recomputes it on save, and when a character or upgrade changes status.
 * Everything starts Released, which is right until content is moved in admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crew_builds', function (Blueprint $table) {
            $table->string('release_status', 16)->default('released');
            $table->index('release_status', 'crew_builds_release_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('crew_builds', function (Blueprint $table) {
            $table->dropIndex('crew_builds_release_status_idx');
            $table->dropColumn('release_status');
        });
    }
};
