<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release status (released / spoiler / beta) for game content. Everything starts as released, so nothing changes until an admin
 * moves something. `characters.is_beta` is left alone for now: it is a display-only flag today, and turning it into a real
 * restriction would hide cards that are public. See docs/plans/release-status.md.
 */
return new class extends Migration
{
    /** @var array<string, string> table => short index name (MySQL 64-char limit) */
    private const TABLES = [
        'characters' => 'characters_release_status_idx',
        'miniatures' => 'miniatures_release_status_idx',
        'keywords' => 'keywords_release_status_idx',
        'abilities' => 'abilities_release_status_idx',
        'actions' => 'actions_release_status_idx',
        'triggers' => 'triggers_release_status_idx',
        'upgrades' => 'upgrades_release_status_idx',
        'tokens' => 'tokens_release_status_idx',
        'markers' => 'markers_release_status_idx',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $index) {
            Schema::table($table, function (Blueprint $blueprint) use ($index) {
                $blueprint->string('release_status', 16)->default('released');
                $blueprint->timestamp('released_at')->nullable();
                $blueprint->index('release_status', $index);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table => $index) {
            Schema::table($table, function (Blueprint $blueprint) use ($index) {
                $blueprint->dropIndex($index);
                $blueprint->dropColumn(['release_status', 'released_at']);
            });
        }
    }
};
