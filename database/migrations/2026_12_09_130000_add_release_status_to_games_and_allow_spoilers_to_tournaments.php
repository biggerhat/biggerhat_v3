<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * games.release_status: how released the cards in a game are (Beta, Spoiler or Released), taken from the crews players brought. Beta games are
 * kept out of public stats and listings. tournaments.allow_spoilers: the organizer lets crews with revealed-but-unreleased cards play.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->string('release_status', 16)->default('released');
            $table->index('release_status', 'games_release_status_idx');
        });

        Schema::table('tournaments', function (Blueprint $table) {
            $table->boolean('allow_spoilers')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropColumn('allow_spoilers');
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropIndex('games_release_status_idx');
            $table->dropColumn('release_status');
        });
    }
};
