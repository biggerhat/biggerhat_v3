<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An ability a model other than the Leader gained from the leader ability advancement table: the Mutagen Injector's red joker (pg 27) says to
 * "flip on the leader ability advancement table and apply one ability to the model", and the book has the model keep it for good.
 * The row points at the advancement table's own entry (not at an Ability), because some entries are campaign-only text with no Ability behind them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_arsenal_model_advancements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_arsenal_model_id')->constrained('campaign_arsenal_models', 'id', 'fk_camm_adv_model')->cascadeOnDelete();
            $table->foreignId('advancement_ability_id')->constrained('advancement_abilities', 'id', 'fk_camm_adv_ability')->cascadeOnDelete();
            $table->string('source', 32)->default('mutagen_injector');
            $table->timestamps();

            $table->unique(['campaign_arsenal_model_id', 'advancement_ability_id'], 'camm_adv_model_ability_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_arsenal_model_advancements');
    }
};
