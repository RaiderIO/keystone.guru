<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('team_lineup_slots', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('team_lineup_id');
            $table->unsignedTinyInteger('position');
            $table->integer('character_class_id');
            $table->integer('character_class_specialization_id');
            $table->integer('user_id')->nullable();

            $table->unique(['team_lineup_id', 'position'], 'team_lineup_slots_lineup_position_unique');
            $table->index('user_id', 'team_lineup_slots_user_id_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('team_lineup_slots');
    }
};
