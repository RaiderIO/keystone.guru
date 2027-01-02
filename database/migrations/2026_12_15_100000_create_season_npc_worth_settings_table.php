<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('season_npc_worth_settings', function (Blueprint $table) {
            $table->id();
            $table->integer('season_id');
            $table->json('key_level_brackets')->nullable();
            $table->timestamps();

            $table->unique('season_id', 'snws_season_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('season_npc_worth_settings');
    }
};
